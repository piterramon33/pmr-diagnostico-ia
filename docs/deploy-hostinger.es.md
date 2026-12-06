# Deploy en Hostinger (hosting compartido, hPanel)

[English](deploy-hostinger.en.md) · **Español**

Esta guía supone un hosting compartido **sin SSH**. Si tenés SSH, en el paso 2 podés correr `composer install --no-dev` directamente en el servidor.

## Estructura en el servidor

```
/home/uXXXXXXX/domains/tu-dominio.com/
├── public_html/              ← contenido de public/ (lo único accesible por web)
│   ├── index.html, assets/, api/, .htaccess
│   └── app-path.php          → return __DIR__ . '/../pmr-diagnostico/app';
└── pmr-diagnostico/          ← FUERA de public_html
    ├── app/
    ├── vendor/
    ├── config/config.php     ← claves reales
    ├── storage/              ← escribible (caché de Dompdf)
    └── database/schema.sql
```

### En un subdominio (recomendado si el dominio ya tiene un sitio)

En Hostinger la carpeta de un subdominio queda dentro de `public_html`, así que hay un nivel más:

```
/home/uXXXXXXX/domains/tu-dominio.com/
├── public_html/              ← tu sitio actual (no se toca)
│   └── diagnostico/          ← raíz del subdominio diagnostico.tu-dominio.com
└── pmr-diagnostico/          ← FUERA de public_html
```

Armá el paquete con `-Depth 2 -Zip` para que `app-path.php` apunte dos niveles arriba:

```powershell
powershell -ExecutionPolicy Bypass -File tools\build-deploy.ps1 -Depth 2 -Zip
```

## Pasos

1. **PHP.** En hPanel → *Avanzado → Configuración de PHP*, elegí **PHP 8.2 o superior** y verificá que estén activas `curl`, `mbstring`, `pdo_mysql`, `dom`, `gd` y `openssl`.

2. **Armar el paquete** (en tu PC):
   ```powershell
   powershell -ExecutionPolicy Bypass -File tools\build-deploy.ps1
   ```
   Genera `%LOCALAPPDATA%\pmr-diagnostico-dist\` con `public_html\` y `pmr-diagnostico\`, con `vendor/` sin dependencias de desarrollo y `app-path.php` ya ajustado.

3. **Subir** con el Administrador de archivos (o FTP):
   - el contenido de `public_html\` → `public_html/` del dominio;
   - la carpeta `pmr-diagnostico\` → al lado de `public_html/`, **no adentro**.
   Conviene comprimir cada carpeta en un .zip, subirla y extraerla desde el Administrador de archivos.

4. **Base de datos.** En hPanel → *Bases de datos → MySQL*, creá la base y su usuario. En phpMyAdmin, importá `pmr-diagnostico/database/schema.sql`.

5. **Turnstile.** En el panel de Cloudflare → *Turnstile*, creá un widget para tu dominio y copiá la *site key* y la *secret key*.

6. **Email.** En hPanel → *Correos*, creá una casilla para enviar (por ejemplo `diagnostico@tu-dominio.com`). Servidor SMTP: `smtp.hostinger.com`, puerto `465` (SSL).

7. **Configuración.** Copiá `pmr-diagnostico/config/config.example.php` como `config.php` y completá:
   - `app.env = 'production'`, `app.base_url`, `app.booking_url`, `app.ip_salt` (una cadena aleatoria larga);
   - `llm.api_key` (Claude), `llm.model` (por defecto `claude-haiku-5-5`);
   - `db.dsn`, `db.user`, `db.password`;
   - `turnstile.site_key`, `turnstile.secret_key`;
   - `mail.*` y `mail.notify_to` (la casilla que recibe los avisos de leads);
   - `brand.*` (contacto, sitio y, si querés, `logo_path` absoluto a un PNG dentro de `pmr-diagnostico/`).

   Para generar una sal aleatoria en PowerShell:
   ```powershell
   -join ((1..48) | ForEach-Object { '{0:x}' -f (Get-Random -Maximum 16) })
   ```

8. **Permisos.** `pmr-diagnostico/storage/` tiene que ser escribible por PHP (755 suele alcanzar en Hostinger).

9. **Probar.**
   - Abrí `https://tu-dominio.com/` y completá un diagnóstico.
   - Verificá que llegue el email de aviso y que aparezca la fila en la tabla `leads`.
   - Descargá el PDF.
   - Comprobá que `https://tu-dominio.com/app-path.php` devuelva 403 y que `pmr-diagnostico/` no sea accesible desde la web.

## Actualizar por SSH (recomendado después del primer deploy)

Si el plan tiene SSH (Business o Cloud), los cambios se publican con un comando, sin hPanel:

1. Generá una clave: `ssh-keygen -t ed25519 -f $env:USERPROFILE\.ssh\pmr_hostinger -N '""'`.
2. En hPanel → *Avanzado → Acceso SSH*, activá SSH y agregá el contenido de `pmr_hostinger.pub`.
3. Copiá `tools/deploy.config.example.psd1` como `tools/deploy.config.psd1` (está en `.gitignore`) con la IP, el puerto y el usuario que muestra esa página.
4. Publicá:
   ```powershell
   powershell -ExecutionPolicy Bypass -File tools\deploy-ssh.ps1
   ```
   Agregá `-WithVendor` si cambiaron las dependencias de Composer. El script nunca toca `config.php`, `storage/` (la base) ni `app-path.php`.

## Deploy automático desde GitHub

Sirve también desde redes que bloquean el puerto SSH: la PC solo necesita poder hacer `git push`. El workflow [`.github/workflows/deploy.yml`](../.github/workflows/deploy.yml) corre los tests en cada push y pull request y, cuando `main` los pasa, publica con [`tools/deploy-ci.sh`](../tools/deploy-ci.sh), que hace lo mismo que `deploy-ssh.ps1`.

1. Generá una clave solo para GitHub y agregá el `.pub` en hPanel → *Avanzado → Acceso SSH*:
   ```powershell
   ssh-keygen -t ed25519 -f $env:USERPROFILE\.ssh\pmr_deploy_github -N '""'
   ```
2. En GitHub → *Settings → Secrets and variables → Actions*, cargá:
   - **Secrets:** `DEPLOY_SSH_KEY` (el contenido de la clave privada), `DEPLOY_HOST`, `DEPLOY_PORT`, `DEPLOY_USER` y `DEPLOY_KNOWN_HOSTS` (la salida de `ssh-keygen -F "[IP]:PUERTO"` en una PC que ya se conectó, para que GitHub verifique que habla con tu servidor).
   - **Variables:** `DEPLOY_DOMAIN` y, si va en una carpeta, `DEPLOY_SUBDIR`.
3. Cada push a `main` publica solo. Para publicar sin push: *Actions → Tests y deploy → Run workflow* (tildá "Subir también vendor/" si cambiaron las dependencias; en un push se detecta solo cuando cambia `composer.lock`).

Sin `DEPLOY_SSH_KEY` el deploy se saltea y solo corren los tests, así que los forks no intentan publicar.

## Base de datos

Las tablas se crean solas la primera vez que la app se conecta. Si hPanel no deja crear una base MySQL, se puede usar SQLite poniendo `'dsn' => 'sqlite'` en `config.php`: el archivo queda en `pmr-diagnostico/storage/`, fuera de `public_html`.

## Si estás detrás de Cloudflare (proxy naranja)

`REMOTE_ADDR` va a ser una IP de Cloudflare. En ese caso poné `app.trust_cf_connecting_ip` en `true` para que el límite por IP use la IP real del visitante. **Activalo solo si el sitio está detrás de Cloudflare**: si no, cualquiera puede falsificar esa cabecera.

## Tiempo de ejecución

La llamada al modelo tiene un timeout de 20 s (`llm.timeout_seconds`) y puede reintentarse una vez si el JSON no cumple el esquema. Si en tu plan `max_execution_time` es 30 s y ves cortes, bajá `llm.timeout_seconds` a 12–15 o poné `llm.schema_retries` en 0.
