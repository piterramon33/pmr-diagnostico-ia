<?php

declare(strict_types=1);

/** POST: recibe el formulario y devuelve el diagnóstico (JSON). */

/** @var \Pmr\Diagnostico\App $app */
$app = require (require __DIR__ . '/../app-path.php') . '/bootstrap.php';

// Margen para la llamada al modelo (si el hosting lo permite).
@set_time_limit(60);

$body = file_get_contents('php://input', false, null, 0, 65536);

try {
    $result = $app->controller()->handle(
        (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
        (string) ($_SERVER['CONTENT_TYPE'] ?? ''),
        $body === false ? '' : $body,
        $app->clientIp(),
    );
} catch (\Throwable $e) {
    error_log('[diagnostico-ia] error inesperado: ' . $e->getMessage());
    $result = ['status' => 500, 'body' => ['ok' => false, 'error' => 'retry', 'message' => \Pmr\Diagnostico\DiagnosticoController::MSG_RETRY]];
}

\Pmr\Diagnostico\App::sendJson($result['status'], $result['body']);
