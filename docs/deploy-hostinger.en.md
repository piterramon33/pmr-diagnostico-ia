# Deploying to Hostinger (shared hosting, hPanel)

**English** · [Español](deploy-hostinger.es.md)

This guide assumes shared hosting **without SSH**. With SSH you can run `composer install --no-dev` on the server instead of step 2.

## Server layout

```
/home/uXXXXXXX/domains/your-domain.com/
├── public_html/              ← contents of public/ (the only web-accessible part)
│   └── app-path.php          → return __DIR__ . '/../pmr-diagnostico/app';
└── pmr-diagnostico/          ← OUTSIDE public_html
    ├── app/  vendor/  database/
    ├── config/config.php     ← real secrets
    └── storage/              ← writable (Dompdf cache)
```

**Subdomain** (recommended when the domain already hosts a site): Hostinger puts a subdomain's folder inside `public_html` (e.g. `public_html/diagnostico/`). Keep `pmr-diagnostico/` next to `public_html/` and build with `tools\build-deploy.ps1 -Depth 2 -Zip` so `app-path.php` points two levels up.

## Steps

1. **PHP:** in hPanel → *Advanced → PHP Configuration*, select **PHP 8.2+** with `curl`, `mbstring`, `pdo_mysql`, `dom`, `gd` and `openssl` enabled.
2. **Build the bundle** on your PC:
   `powershell -ExecutionPolicy Bypass -File tools\build-deploy.ps1`.
   It writes `%LOCALAPPDATA%\pmr-diagnostico-dist\` with production-only `vendor/` and `app-path.php` already adjusted.
3. **Upload:** put the contents of `public_html\` into the domain's `public_html/`, and put `pmr-diagnostico\` next to it, **not inside**. Uploading zips and extracting them in the File Manager is fastest.
4. **Database:** create a MySQL database and user in hPanel, then import `database/schema.sql` in phpMyAdmin.
5. **Turnstile:** create a widget for your domain in Cloudflare and copy its site key and secret key.
6. **Email:** create a sending mailbox. The SMTP server is `smtp.hostinger.com`, port 465 (SSL).
7. **Config:** copy `config/config.example.php` to `config.php` and fill in:
   - `app.env = 'production'`, `base_url`, `booking_url` and a long random `ip_salt`;
   - `llm.api_key` and `llm.model` (default `claude-haiku-5-5`);
   - the `db.*` values;
   - the `turnstile.*` keys;
   - `mail.*`, including `mail.notify_to`;
   - `brand.*`.
8. **Permissions:** `pmr-diagnostico/storage/` must be writable by PHP.
9. **Test:**
   - Submit an assessment.
   - Check that the notification email arrives, that a row appears in `leads` and that the PDF downloads.
   - Check that `/app-path.php` returns 403.

**Updating over SSH:** with SSH enabled (Business/Cloud plans), add an SSH key in hPanel → *Advanced → SSH Access*, copy `tools/deploy.config.example.psd1` to the git-ignored `tools/deploy.config.psd1`, and run `tools\deploy-ssh.ps1` (`-WithVendor` when Composer dependencies change). It never touches `config.php`, `storage/` or `app-path.php`.

**Automatic deploy from GitHub:** this also works from networks that block the SSH port, because your PC only needs `git push`. [`.github/workflows/deploy.yml`](../.github/workflows/deploy.yml) runs the tests on every push and pull request. When `main` passes, it deploys with [`tools/deploy-ci.sh`](../tools/deploy-ci.sh), which does the same as `deploy-ssh.ps1`.
- **SSH key:** create a GitHub-only key (`ssh-keygen -t ed25519 -f $env:USERPROFILE\.ssh\pmr_deploy_github -N '""'`) and add its `.pub` in hPanel.
- **GitHub settings:** in *Settings → Secrets and variables → Actions*, set:
  - the secrets `DEPLOY_SSH_KEY` (private key contents), `DEPLOY_HOST`, `DEPLOY_PORT`, `DEPLOY_USER` and `DEPLOY_KNOWN_HOSTS` (the output of `ssh-keygen -F "[IP]:PORT"` from a machine that has already connected);
  - the variables `DEPLOY_DOMAIN` and, if needed, `DEPLOY_SUBDIR`.
- **Manual deploy:** use *Actions → Tests y deploy → Run workflow*. Tick the vendor option when dependencies change; on a push, a change to `composer.lock` is detected automatically.
- **Forks:** without `DEPLOY_SSH_KEY` the deploy step is skipped, so forks only run the tests.

**Database:** tables are created automatically. If no MySQL database is available, set `'dsn' => 'sqlite'` in `config.php`; the file lives in `pmr-diagnostico/storage/`, outside `public_html`.

**Behind Cloudflare's proxy?** Set `app.trust_cf_connecting_ip` to `true` so rate limiting uses the visitor's real IP. Only enable it when the site is actually behind Cloudflare.

**Execution time:** the model call times out after 20 s (`llm.timeout_seconds`) and may be retried once if the output fails the schema. On plans with a 30 s `max_execution_time`, lower the timeout to 12–15 s or set `llm.schema_retries` to 0.
