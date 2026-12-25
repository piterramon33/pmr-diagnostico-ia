<?php
/**
 * Escribe la contraseña SMTP en la sección 'mail' de config/config.php, en el servidor.
 * Writes the SMTP password into the 'mail' section of config/config.php, on the server.
 *
 * Uso: printf '%s' "$SMTP_PASSWORD" | php set-smtp-password.php ruta/a/config.php
 * La contraseña llega por stdin (nunca por argumento, para que no aparezca en `ps`)
 * y nunca se imprime: solo se informa su largo.
 */
declare(strict_types=1);

$file = $argv[1] ?? '';
if ($file === '' || !is_file($file)) {
    fwrite(STDERR, "No existe el archivo de config: {$file}\n");
    exit(1);
}

// Windows puede anteponer un BOM al enviar por stdin.
$password = preg_replace('/^\xEF\xBB\xBF/', '', rtrim((string) stream_get_contents(STDIN), "\r\n"));
if ($password === '') {
    fwrite(STDERR, "La contraseña llegó vacía (¿está cargado el secret SMTP_PASSWORD?).\n");
    exit(1);
}

$src = (string) file_get_contents($file);
$mail = strpos($src, "'mail'");
$key = $mail === false ? false : strpos($src, "'password'", $mail);
$eol = $key === false ? false : strpos($src, "\n", $key);
if ($eol === false) {
    fwrite(STDERR, "No encontré 'password' dentro de la sección 'mail'.\n");
    exit(1);
}

// Solo se reemplaza esa línea; var_export escapa comillas y barras.
$line = "'password'        => " . var_export($password, true) . ',';
$out = substr($src, 0, (int) $key) . $line . substr($src, $eol);

// Se valida en memoria: el hosting desactiva exec(), así que no se puede usar `php -l`.
try {
    token_get_all($out, TOKEN_PARSE);
} catch (ParseError) {
    fwrite(STDERR, "El archivo resultante no es PHP válido; no se cambió nada.\n");
    exit(1);
}

$tmp = $file . '.tmp';
umask(0077);
if (file_put_contents($tmp, $out) !== strlen($out) || !chmod($tmp, 0600) || !rename($tmp, $file)) {
    @unlink($tmp);
    fwrite(STDERR, "No se pudo escribir el archivo; no se cambió nada.\n");
    exit(1);
}

$cfg = require $file;
echo 'Contraseña SMTP cargada (' . strlen((string) ($cfg['mail']['password'] ?? '')) . " caracteres).\n";
