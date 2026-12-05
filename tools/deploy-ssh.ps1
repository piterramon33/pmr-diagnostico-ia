<#
.SYNOPSIS
  Publica el código en Hostinger por SSH, sin pasar por hPanel.
  Deploys the code to Hostinger over SSH, without hPanel.

.DESCRIPTION
  Sube app/, database/ y public/ (salvo app-path.php, que en el servidor apunta distinto).
  NO toca config/config.php, storage/ (la base SQLite) ni vendor/, salvo con -WithVendor.

  Lee los datos del servidor de tools/deploy.config.psd1 (gitignored; copialo de
  tools/deploy.config.example.psd1). Usa una clave SSH sin contraseña.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File tools\deploy-ssh.ps1
.EXAMPLE
  powershell -ExecutionPolicy Bypass -File tools\deploy-ssh.ps1 -WithVendor
#>
param(
    [switch]$WithVendor
)
$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$cfgFile = Join-Path $root 'tools\deploy.config.psd1'
if (-not (Test-Path $cfgFile)) { throw "Falta $cfgFile (copiá tools\deploy.config.example.psd1)." }
$cfg = Import-PowerShellDataFile $cfgFile
$key = [Environment]::ExpandEnvironmentVariables($cfg.Key)
$target = "$($cfg.User)@$($cfg.Host)"
$sshArgs = @('-i', $key, '-p', "$($cfg.Port)", '-o', 'BatchMode=yes')
$scpArgs = @('-i', $key, '-P', "$($cfg.Port)", '-o', 'BatchMode=yes')
$priv = "domains/$($cfg.Domain)/pmr-diagnostico"
$pub = "domains/$($cfg.Domain)/public_html" + $(if ($cfg.PublicSubdir) { "/$($cfg.PublicSubdir)" } else { '' })

# 1. Armar el paquete
$stage = Join-Path $env:TEMP ('pmr-deploy-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Force $stage | Out-Null
try {
    Copy-Item -Recurse (Join-Path $root 'app') (Join-Path $stage 'app')
    Remove-Item -Recurse -Force (Join-Path $stage 'app\dev') -ErrorAction SilentlyContinue
    Copy-Item -Recurse (Join-Path $root 'database') (Join-Path $stage 'database')
    Copy-Item -Recurse (Join-Path $root 'public') (Join-Path $stage 'public')
    # app-path.php del repo apunta a ../app (desarrollo). En el servidor se usa uno propio:
    # se manda como app-path.new.php y solo se instala si todavía no existe.
    Remove-Item -Force (Join-Path $stage 'public\app-path.php')
    $up = if ($cfg.PublicSubdir) { '/../..' } else { '/..' }
    [System.IO.File]::WriteAllText((Join-Path $stage 'public\app-path.new.php'), "<?php`nreturn __DIR__ . '$up/pmr-diagnostico/app';`n")

    if ($WithVendor) {
        $dist = Join-Path $env:LOCALAPPDATA 'pmr-diagnostico-dist'
        & powershell -ExecutionPolicy Bypass -File (Join-Path $root 'tools\build-deploy.ps1') -Out $dist | Out-Null
        if ($LASTEXITCODE -ne 0) { throw 'build-deploy falló' }
        Copy-Item -Recurse (Join-Path $dist 'pmr-diagnostico\vendor') (Join-Path $stage 'vendor')
    }

    $tgz = Join-Path $env:TEMP 'pmr-deploy.tgz'
    if (Test-Path $tgz) { Remove-Item $tgz }
    & tar -czf $tgz -C $stage .
    if ($LASTEXITCODE -ne 0) { throw 'tar falló' }

    # 2. Subir y aplicar
    & scp @scpArgs $tgz "${target}:pmr-deploy.tgz"
    if ($LASTEXITCODE -ne 0) { throw 'scp falló' }

    $vendorStep = if ($WithVendor) {
        "rm -rf $priv/vendor.old && { [ ! -d $priv/vendor ] || mv $priv/vendor $priv/vendor.old; } && mv ~/.pmr-deploy/vendor $priv/vendor && rm -rf $priv/vendor.old &&"
    } else { '' }
    # app-path.php solo se instala si no existe (servidor nuevo); nunca se pisa.
    $appPathStep = "{ [ -f $pub/app-path.php ] || mv $pub/app-path.new.php $pub/app-path.php; } && rm -f $pub/app-path.new.php &&"
    $remote = "set -e; rm -rf ~/.pmr-deploy && mkdir -p ~/.pmr-deploy && tar -xzf ~/pmr-deploy.tgz -C ~/.pmr-deploy && " +
        "mkdir -p $priv/app $priv/database $priv/config $priv/storage $pub && cp -a ~/.pmr-deploy/app/. $priv/app/ && cp -a ~/.pmr-deploy/database/. $priv/database/ && " +
        "cp -a ~/.pmr-deploy/public/. $pub/ && $appPathStep $vendorStep " +
        "php -l $priv/app/src/App.php >/dev/null && rm -rf ~/.pmr-deploy ~/pmr-deploy.tgz && echo DEPLOY_OK"
    & ssh @sshArgs $target $remote
    if ($LASTEXITCODE -ne 0) { throw 'El deploy remoto falló' }
} finally {
    Remove-Item -Recurse -Force $stage -ErrorAction SilentlyContinue
}

# 3. Prueba rápida
$url = "https://$($cfg.Domain)" + $(if ($cfg.PublicSubdir) { "/$($cfg.PublicSubdir)" } else { '' }) + "/api/preguntas.php?n=$(Get-Random)"
$code = & curl.exe -s -o NUL -w '%{http_code}' --max-time 20 $url
Write-Host "preguntas.php -> HTTP $code"
if ($code -ne '200') { throw "El sitio no respondió 200 después del deploy ($url)" }
Write-Host 'Listo.'
