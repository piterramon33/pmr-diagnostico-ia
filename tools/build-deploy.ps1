<#
.SYNOPSIS
  Arma la carpeta lista para subir a Hostinger (sin dependencias de desarrollo).
  Builds the folder ready to upload to Hostinger (no dev dependencies).

.DESCRIPTION
  Genera:
    <Out>\public_html\        -> contenido de public_html del dominio
    <Out>\pmr-diagnostico\    -> app/, vendor/, config/ (solo el ejemplo), storage/, database/
  y ajusta public_html\app-path.php para apuntar a ..\pmr-diagnostico\app.

  Por defecto se arma fuera de OneDrive (OneDrive bloquea archivos de vendor/ mientras sincroniza).

.PARAMETER Depth
  Cuántas carpetas hay entre la raíz pública y la carpeta del dominio.
  1 = dominio entero (public_html/), 2 = subdominio o subcarpeta (public_html/diagnostico/).

.PARAMETER Zip
  Además genera public.zip y pmr-diagnostico.zip para subir con el Administrador de archivos.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File tools\build-deploy.ps1
.EXAMPLE
  powershell -ExecutionPolicy Bypass -File tools\build-deploy.ps1 -Depth 2 -Zip
#>
param(
    [string]$Out = (Join-Path $env:LOCALAPPDATA 'pmr-diagnostico-dist'),
    [ValidateRange(1, 5)][int]$Depth = 1,
    [switch]$Zip
)
$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$ini = Join-Path $root 'tools\php-dev.ini'
$composer = Join-Path $root 'tools\composer.phar'
foreach ($f in @($ini, $composer)) {
    if (-not (Test-Path $f)) { throw "Falta $f (ver README, sección Desarrollo local)." }
}

if (Test-Path $Out) { Remove-Item -Recurse -Force $Out }
$pub = Join-Path $Out 'public_html'
$priv = Join-Path $Out 'pmr-diagnostico'
New-Item -ItemType Directory -Force $pub, $priv, (Join-Path $priv 'config'), (Join-Path $priv 'storage') | Out-Null

Copy-Item -Recurse (Join-Path $root 'public\*') $pub
Copy-Item -Recurse (Join-Path $root 'app') $priv
Copy-Item -Recurse (Join-Path $root 'database') $priv
Copy-Item (Join-Path $root 'composer.json'), (Join-Path $root 'composer.lock') $priv
Copy-Item (Join-Path $root 'config\config.example.php') (Join-Path $priv 'config')

# El mock del LLM es solo para desarrollo.
Remove-Item -Recurse -Force (Join-Path $priv 'app\dev')

# En Hostinger, app/ queda en la carpeta hermana de public_html.
$up = '/..' * $Depth
$appPath = "<?php`n// Generado por tools/build-deploy.ps1 (-Depth $Depth)`nreturn __DIR__ . '$up/pmr-diagnostico/app';`n"
[System.IO.File]::WriteAllText((Join-Path $pub 'app-path.php'), $appPath)

& php -c $ini $composer install --no-dev --optimize-autoloader --no-interaction --no-progress --working-dir $priv
if ($LASTEXITCODE -ne 0) { throw 'composer install falló' }
Remove-Item (Join-Path $priv 'composer.json'), (Join-Path $priv 'composer.lock')

if ($Zip) {
    # Compress-Archive de PowerShell 5.1 guarda las rutas con "\", que en Linux (Hostinger)
    # se descomprimen como nombres de archivo y no como carpetas. Se arma el zip a mano con "/".
    Add-Type -AssemblyName System.IO.Compression
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    function New-LinuxZip([string]$SourceDir, [string]$ZipPath, [string]$Prefix) {
        if (Test-Path $ZipPath) { Remove-Item $ZipPath }
        $zip = [System.IO.Compression.ZipFile]::Open($ZipPath, 'Create')
        try {
            $base = (Resolve-Path $SourceDir).Path.TrimEnd('\') + '\'
            Get-ChildItem $SourceDir -Recurse -Force -File | ForEach-Object {
                $rel = $Prefix + $_.FullName.Substring($base.Length).Replace('\', '/')
                [void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $_.FullName, $rel, 'Optimal')
            }
        } finally { $zip.Dispose() }
    }
    New-LinuxZip $pub (Join-Path $Out 'public.zip') ''
    New-LinuxZip $priv (Join-Path $Out 'pmr-diagnostico.zip') 'pmr-diagnostico/'
    Write-Host "Zips: $Out\public.zip y $Out\pmr-diagnostico.zip"
}

Write-Host ""
Write-Host "Listo: $Out"
Write-Host "  1. Subí el contenido de public_html\ a public_html del dominio."
Write-Host "  2. Subí la carpeta pmr-diagnostico\ al lado de public_html (no adentro)."
Write-Host "  3. Creá pmr-diagnostico/config/config.php a partir de config.example.php."
