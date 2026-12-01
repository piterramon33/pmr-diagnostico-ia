<?php

declare(strict_types=1);

/** GET ?t=<token>: PDF del diagnóstico guardado. El token es aleatorio (128 bits) y vence. */

/** @var \Pmr\Diagnostico\App $app */
$app = require (require __DIR__ . '/../app-path.php') . '/bootstrap.php';

use Pmr\Diagnostico\App;
use Pmr\Diagnostico\LeadRepository;

$token = (string) ($_GET['t'] ?? '');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || !preg_match('/^[a-f0-9]{32}$/', $token)) {
    App::sendJson(400, ['ok' => false, 'error' => 'bad_token', 'message' => 'Enlace inválido.']);
}

try {
    $lead = (new LeadRepository($app->pdo()))->findByTokenHash(
        LeadRepository::hashToken($token),
        (int) ($app->config('app')['pdf_ttl_days'] ?? 30),
    );
    if ($lead === null) {
        App::sendJson(404, ['ok' => false, 'error' => 'not_found', 'message' => 'El enlace venció o no existe. Generá un nuevo diagnóstico.']);
    }
    @set_time_limit(60);
    $pdf = $app->pdfRenderer()->render($lead['diagnostico'], $lead);
} catch (\Throwable $e) {
    error_log('[diagnostico-ia] error generando PDF: ' . $e->getMessage());
    App::sendJson(500, ['ok' => false, 'error' => 'retry', 'message' => 'No pudimos generar el PDF. Probá de nuevo en unos minutos.']);
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="diagnostico-ia-preliminar.pdf"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
echo $pdf;
