# AI Assessment for SMBs · PMR-Studio

**English** · [Español](README.es.md)

A web tool that produces a **preliminary AI-adoption assessment** for small and medium businesses from 8 questions. It shows the result on screen, generates a branded PDF and stores the contact as a lead, with explicit consent under Argentina's Personal Data Protection Law 25.326.

It works both as a lead magnet for PMR-Studio and as a showcase of how we build software. The user interface is in Spanish.

> This repository is public and **contains no client data**. All test data is fictitious (`example.com`, 555 phone numbers).

---

## How it works

```
Browser (HTML + JS)                   Server (PHP 8.2+)                      External
───────────────────                   ─────────────────                      ────────
GET  api/preguntas.php  ───────────▶  question catalog + Turnstile site key
POST api/diagnostico.php ──────────▶  1. method, size, JSON
                                      2. per-IP rate limit          (MySQL)
                                      3. captcha  ─────────────────────────▶ Cloudflare Turnstile
                                      4. validation + consent
                                      5. 4D prompt ────────────────────────▶ Claude (official SDK, timeout)
                                         strict JSON schema validation
                                         (1 retry if it fails)
                                      6. store lead                 (MySQL)
                                      7. email notification ───────────────▶ SMTP (PHPMailer)
◀──────────────── result + PDF link
GET  api/pdf.php?t=…    ───────────▶  PDF (Dompdf) from the stored assessment
```

- **8 questions:** industry, headcount (ranges), current tools, most repetitive process, hours lost per week (ranges), main goal, approximate budget (ranges), preferred contact channel. No sensitive or financial company data is collected.
- **4D framework** (Delegation, Description, Discernment, Diligence), taken from the `diagnostico-ia-pyme` skill. Each dimension maps to a field of the output.
- **Fixed output schema:** summary, maturity level (1–4), **exactly 3** opportunities with impact and effort, risks, what stays with a human, next step and disclaimer. The validation (`app/src/DiagnosisSchema.php`) is strict. It allows no extra keys, enums are closed and lengths are capped. Every estimate must state its assumption, and promises such as "guaranteed" or "100%" are rejected. Invalid output triggers one retry. After that the user gets a "please retry" message, **never a broken answer**.
- **Abuse protection:**
  - Server-side validation.
  - Per-IP rate limit, counted before the captcha and the model call. IPs are stored as HMAC hashes only.
  - Server-side Turnstile verification; invalid or unconfirmed tokens are rejected.
  - If Turnstile fails to load in the browser, visitors can submit without it, subject to a honeypot field, a signed minimum fill time and daily caps (2 per IP, 20 site-wide). Those leads are flagged `[SIN VERIFICAR]` in the email. Set `rate_limit.unverified_per_day = 0` to always require the captcha.
  - The page reports where visitors get stuck to `storage/eventos.log` (step, missing field names, captcha state). No answers, contact details, IP or browser data; the file is rotated at 500 KB.
  - A model timeout, with no automatic SDK retries.
  - Free text is passed to the model as data, and all output is escaped.
  - Contact details are never sent to the model.

## Layout

```
public/      → the only folder that goes to public_html (index.html, assets/, api/, .htaccess)
app/         → OUTSIDE public_html (bootstrap, src/, templates/)
config/      → config.example.php (committed) · config.php (secrets, git-ignored, outside public_html)
database/    → schema.sql (MySQL/MariaDB)
tests/       → PHPUnit with mocks (no tokens spent)
tools/       → build-deploy.ps1, php-dev.ini.example
docs/        → Hostinger deployment guide
```

## Local development (Windows + PowerShell)

1. Copy `tools/php-dev.ini.example` to `tools/php-dev.ini` and set `extension_dir` and the `cacert.pem` paths.
2. Download `composer.phar` into `tools/` from getcomposer.org and check its published SHA-256. Then extract the CA bundle from it (Windows PHP ships without one; see the comment in `php-dev.ini.example`).
3. `php -c tools/php-dev.ini tools/composer.phar install`. If the project lives in OneDrive, make `vendor/` a junction to a folder outside OneDrive.
4. Copy `config/config.example.php` to `config/config.php` and set `app.env = 'development'`, `llm.provider = 'mock'`, a `sqlite:` DSN and Cloudflare's Turnstile **test keys**.
5. Run the site with `php -c tools/php-dev.ini -S 127.0.0.1:8765 -t public`.

### Tests

```powershell
php -c tools/php-dev.ini vendor/bin/phpunit
```

The suite covers the 3 required cases (small business, mid-size business, no digital tools) end to end, plus broken model output, timeouts, missing consent, SMTP failure, the Claude client over mocked HTTP, PDF rendering and config guards. **No test calls the real API.**

## Deployment

See [docs/deploy-hostinger.en.md](docs/deploy-hostinger.en.md).

## Privacy (Law 25.326)

- Consent for data processing and for being contacted is separate and explicit. Checkboxes start unchecked and the server enforces both.
- The consent text version and timestamp are stored with each lead.
- **Owner's to-do:** legal review of the texts, registration of the database with Argentina's data protection authority (AAIP) if applicable, and a retention policy.

## License

MIT. See [LICENSE](LICENSE).
