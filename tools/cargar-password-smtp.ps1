<#
.SYNOPSIS
  Pide la contrasena SMTP sin mostrarla y la escribe en config/config.php del servidor, por SSH.
  Asks for the SMTP password (hidden) and writes it to the server's config/config.php over SSH.

.DESCRIPTION
  Alternativa al workflow "Cargar contrasena SMTP" para cuando la red deja salir SSH.
  La contrasena viaja por stdin: no queda en el historial, en argumentos ni en archivos locales.
  Lee los datos del servidor de tools/deploy.config.psd1 (gitignored).
  (Archivo en ASCII a proposito: Windows PowerShell 5.1 lee mal los acentos sin BOM.)

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File tools\cargar-password-smtp.ps1
#>
param(
    [string]$RemoteConfig,
    [System.Security.SecureString]$Password
)
$ErrorActionPreference = 'Stop'

$cfgFile = Join-Path $PSScriptRoot 'deploy.config.psd1'
if (-not (Test-Path $cfgFile)) { throw "Falta $cfgFile" }
$cfg = Import-PowerShellDataFile $cfgFile
$key = [Environment]::ExpandEnvironmentVariables($cfg.Key)
$target = "$($cfg.User)@$($cfg.Host)"
if (-not $RemoteConfig) { $RemoteConfig = "domains/$($cfg.Domain)/pmr-diagnostico/config/config.php" }

function Invoke-Native([string]$Exe, [string]$Arguments, [byte[]]$InputBytes) {
    $psi = New-Object System.Diagnostics.ProcessStartInfo
    $psi.FileName = (Get-Command $Exe).Source
    $psi.Arguments = $Arguments
    $psi.UseShellExecute = $false
    $psi.RedirectStandardInput = $true
    $p = [System.Diagnostics.Process]::Start($psi)
    try {
        if ($InputBytes) { $p.StandardInput.BaseStream.Write($InputBytes, 0, $InputBytes.Length) }
        $p.StandardInput.Close()
    } catch [System.IO.IOException] { }   # la conexion se corto; lo dice el codigo de salida
    $p.WaitForExit()
    return $p.ExitCode
}

$common = "-i `"$key`" -o BatchMode=yes -o ConnectTimeout=15 -o ServerAliveInterval=5 -o ServerAliveCountMax=3 -o LogLevel=ERROR"
$b64 = [Convert]::ToBase64String([IO.File]::ReadAllBytes((Join-Path $PSScriptRoot 'set-smtp-password.php')))
# Todo en una sola conexion. Sale con 3 si falla el script, para no confundirlo con 255 (conexion).
$remote = "umask 077; echo $b64 | base64 -d > pmr-set-smtp.php; php pmr-set-smtp.php $RemoteConfig; s=`$?; rm -f pmr-set-smtp.php; [ `$s -eq 0 ] || exit 3"

if (-not $Password) {
    Write-Host ''
    Write-Host 'Escribi o pega la contrasena de info@calculadoraspyme.com y apreta Enter.'
    $Password = Read-Host 'Contrasena (se ven asteriscos)' -AsSecureString
}
if ($Password.Length -eq 0) { throw 'No escribiste nada. No se cambio nada.' }

$ptr = [Runtime.InteropServices.Marshal]::SecureStringToGlobalAllocUnicode($Password)
try { $bytes = [Text.Encoding]::UTF8.GetBytes([Runtime.InteropServices.Marshal]::PtrToStringUni($ptr)) }
finally { [Runtime.InteropServices.Marshal]::ZeroFreeGlobalAllocUnicode($ptr) }

$code = 255
for ($i = 1; $i -le 6 -and $code -eq 255; $i++) {
    Write-Host "Conectando con el servidor (intento $i de 6)..."
    $code = Invoke-Native 'ssh.exe' "$common -p $($cfg.Port) $target `"$remote`"" $bytes
}
[Array]::Clear($bytes, 0, $bytes.Length)

if ($code -eq 255) { throw 'No pude conectar con el servidor. Proba de nuevo.' }
if ($code -ne 0) { throw 'El servidor rechazo el cambio (el motivo esta arriba).' }
Write-Host 'LISTO: la contrasena quedo en el servidor. Ya podes avisar en el chat.' -ForegroundColor Green
