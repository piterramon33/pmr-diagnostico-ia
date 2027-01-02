<?php

declare(strict_types=1);

/** POST: registro técnico anónimo de dónde se frena el formulario. Ver EventLog: no guarda datos personales. */

/** @var \Pmr\Diagnostico\App $app */
$app = require (require __DIR__ . '/../app-path.php') . '/bootstrap.php';

$ok = false;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $data = json_decode((string) file_get_contents('php://input', false, null, 0, 2048), true);
    $ok = is_array($data) && $app->eventLog()->record($data, time());
}

\Pmr\Diagnostico\App::sendJson($ok ? 200 : 400, ['ok' => $ok]);
