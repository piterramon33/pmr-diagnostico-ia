<?php

declare(strict_types=1);

/**
 * Arranque común de los endpoints. Vive FUERA de public_html.
 * Estructura esperada (un nivel arriba de app/): config/, vendor/, storage/.
 */

$root = dirname(__DIR__);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
date_default_timezone_set('America/Argentina/Buenos_Aires');

require $root . '/vendor/autoload.php';

try {
    return \Pmr\Diagnostico\App::fromRoot($root);
} catch (\Throwable $e) {
    error_log('[diagnostico-ia] error de arranque: ' . $e->getMessage());
    \Pmr\Diagnostico\App::sendJson(500, ['ok' => false, 'error' => 'server', 'message' => 'El servicio no está disponible en este momento.']);
}
