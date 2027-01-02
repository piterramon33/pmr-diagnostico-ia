# Diagnóstico IA para pymes · PMR-Studio

[English](README.md) · **Español**

Herramienta web que hace un **diagnóstico preliminar de adopción de IA** para pymes a partir de 8 preguntas. Genera un resultado en pantalla y un PDF con branding, y guarda el contacto como lead (con consentimiento explícito, Ley 25.326).

Sirve a la vez como captador de leads de PMR-Studio y como demo de cómo trabajamos.

> Este repositorio es público y **no contiene datos de clientes**. Todos los datos de los tests son ficticios (`example.com`, teléfonos 555).

---

## Cómo funciona

```
Navegador (HTML + JS)                 Servidor (PHP 8.2+)                    Externos
─────────────────────                 ───────────────────                    ────────
GET  api/preguntas.php  ───────────▶  catálogo de preguntas
                                      + site key de Turnstile
POST api/diagnostico.php ──────────▶  1. método, tamaño, JSON
                                      2. límite de intentos por IP  (MySQL)
                                      3. captcha  ─────────────────────────▶ Cloudflare Turnstile
                                      4. validación + consentimiento
                                      5. prompt 4D ────────────────────────▶ Claude (SDK oficial, timeout)
                                         validación estricta del JSON
                                         (1 reintento si no cumple)
                                      6. guarda el lead          (MySQL)
                                      7. aviso por email ──────────────────▶ SMTP (PHPMailer)
◀──────────────── resultado + enlace al PDF
GET  api/pdf.php?t=…    ───────────▶  PDF (Dompdf) desde el diagnóstico guardado
```

### Las 8 preguntas
Rubro · cantidad de personas (rangos) · herramientas que usa hoy · proceso más repetitivo · horas perdidas por semana (rangos) · objetivo principal · presupuesto aproximado (rangos) · canal de contacto.
No se piden datos sensibles ni financieros de la empresa. Al final se piden nombre, email, teléfono (si el canal lo necesita) y empresa (opcional), más los dos consentimientos.

### Marco 4D
El prompt aplica el marco 4D de la skill `diagnostico-ia-pyme`:

| Dimensión | Dónde aparece en el resultado |
|---|---|
| **Delegación**: IA sola, IA con revisión o persona | `oportunidades[].delegacion` |
| **Descripción**: qué necesita la IA para hacerlo bien | `oportunidades[].que_necesita` |
| **Discernimiento**: cómo se revisa cada salida | `oportunidades[].como_se_revisa` |
| **Diligencia**: qué queda siempre con una persona y riesgos | `queda_en_manos_humanas`, `riesgos` |

### Esquema fijo de la respuesta
`resumen`, `nivel_madurez` (1–4 con etiqueta), **exactamente 3** `oportunidades` (con impacto y esfuerzo), `riesgos`, `queda_en_manos_humanas`, `proximo_paso` y `aviso`.
`app/src/DiagnosisSchema.php` valida todo de forma estricta: no admite claves extra, los enums son cerrados y los largos tienen límites. También exige que cada estimación declare su **supuesto**, que el aviso hable de **estimaciones** y que no haya promesas ("garantizado", "100 %"). Si la respuesta no cumple, se reintenta una vez. Si vuelve a fallar, el usuario ve un mensaje para reintentar, **nunca una respuesta rota**.

### Protección contra abuso
- Validación completa del lado del servidor (`InputValidator`).
- Límite de intentos por IP, que se cuenta **antes** del captcha y del modelo. La IP se guarda solo como hash HMAC.
- Cloudflare Turnstile verificado en el servidor. Un token inválido, o que Cloudflare no confirma, se rechaza.
- Si Turnstile no carga en el navegador, se puede enviar sin captcha con otros controles: campo trampa, tiempo mínimo con marca firmada y topes diarios (2 por IP y 20 en todo el sitio). El aviso por email llega marcado `[SIN VERIFICAR]`. Con `rate_limit.unverified_per_day = 0` el captcha vuelve a ser obligatorio.
- La página registra en `storage/eventos.log` dónde se frena cada visita (paso, campos que faltan y estado del captcha). No guarda respuestas, datos de contacto, IP ni navegador, y el archivo se rota a los 500 KB.
- Timeout en la llamada al modelo y sin reintentos automáticos del SDK.
- El texto libre llega al modelo como **dato** (entre etiquetas). La salida se escapa siempre: `textContent` en el navegador y `htmlspecialchars` en el PDF.
- Al modelo **no** se le envían nombre, email, teléfono ni empresa.

---

## Estructura

```
public/                  → lo único que va a public_html
  index.html, assets/    formulario y resultado (HTML + JS sin dependencias)
  api/                   diagnostico.php, preguntas.php, pdf.php (entradas finas)
  app-path.php           ruta a app/ (se ajusta al subir)
  .htaccess              cabeceras de seguridad, bloquea archivos ocultos
app/                     → FUERA de public_html
  bootstrap.php          arranque común
  src/                   lógica (validación, esquema, prompt 4D, cliente Claude, leads, PDF…)
  templates/pdf.php      plantilla del PDF
  dev/                   respuesta mock para desarrollo local
config/
  config.example.php     plantilla (en el repo)
  config.php             claves reales (gitignored, fuera de public_html)
database/schema.sql      tablas leads y rate_limits (MySQL/MariaDB)
tests/                   PHPUnit con mocks (no gasta tokens)
tools/                   build-deploy.ps1, php-dev.ini.example
docs/                    guía de deploy en Hostinger
```

---

## Desarrollo local (Windows + PowerShell)

Requisitos: PHP 8.2 o superior (probado con 8.4). Los tests necesitan PHP 8.4 por PHPUnit 13; el sitio en producción funciona desde 8.2.

1. **php.ini local.** Copiá `tools/php-dev.ini.example` como `tools/php-dev.ini` y ajustá `extension_dir` y las rutas de `cacert.pem`. Activa curl, openssl, mbstring, pdo_mysql, pdo_sqlite, gd y zip sin tocar tu instalación de PHP.
2. **Composer.** Descargá `composer.phar` en `tools/` y compará su SHA-256 con el publicado:
   ```powershell
   curl.exe -sSL -o tools/composer.phar https://getcomposer.org/download/latest-stable/composer.phar
   ```
   ```powershell
   (Get-FileHash tools/composer.phar -Algorithm SHA256).Hash.ToLower(); curl.exe -sSL https://getcomposer.org/download/latest-stable/composer.phar.sha256sum
   ```
3. **Certificados CA.** PHP en Windows no los trae: sin ellos fallan Turnstile y la API de Claude en local. Extraelos de `composer.phar`:
   ```powershell
   php -r "copy('phar://'.realpath('tools/composer.phar').'/vendor/composer/ca-bundle/res/cacert.pem', 'tools/cacert.pem');"
   ```
   Después instalá las dependencias:
   ```powershell
   php -c tools/php-dev.ini tools/composer.phar install
   ```
   > Si el proyecto está dentro de OneDrive, OneDrive puede bloquear archivos de `vendor/` mientras sincroniza. La solución es que `vendor/` sea un *junction* a una carpeta fuera de OneDrive:
   > `New-Item -ItemType Junction -Path vendor -Target "$env:LOCALAPPDATA\pmr-diagnostico-vendor"`
4. **Configuración de desarrollo.** Copiá `config/config.example.php` como `config/config.php` y usá:
   `app.env = 'development'`, `llm.provider = 'mock'` (sin gastar tokens), un DSN `sqlite:` y las **claves de prueba de Turnstile** (`1x00000000000000000000AA` / `1x0000000000000000000000000000000AA`). Las tablas se crean solas la primera vez que la app se conecta a la base.
5. **Levantar el sitio:**
   ```powershell
   php -c tools/php-dev.ini -S 127.0.0.1:8765 -t public
   ```

### Tests

```powershell
php -c tools/php-dev.ini vendor/bin/phpunit
```

Cubren los 3 casos pedidos (pyme chica, pyme mediana y sin herramientas digitales) a través del pipeline completo: validación, límite por IP, captcha falso, LLM mock, esquema, guardado en SQLite y aviso. También cubren las respuestas rotas del modelo, el timeout, la falta de consentimiento, el email caído, el cliente de Claude con HTTP simulado, el PDF y los guardas de configuración. **Ningún test llama a la API real.**

---

## Deploy en Hostinger

Ver [docs/deploy-hostinger.es.md](docs/deploy-hostinger.es.md).

## Privacidad y Ley 25.326

- Se pide consentimiento **explícito y separado** para el tratamiento de datos y para el contacto. Las casillas arrancan desmarcadas y el servidor rechaza el envío sin ambas.
- Con cada lead se guardan la versión del texto de consentimiento (`app.consent_version`) y la fecha.
- El formulario muestra la leyenda del art. 14 inc. 3 y la mención a la Agencia de Acceso a la Información Pública.
- **Pendiente del responsable:** revisar los textos con un asesor legal, evaluar la inscripción de la base de datos ante la AAIP y definir el plazo de conservación de los leads.

## Licencia

MIT. Ver [LICENSE](LICENSE).
