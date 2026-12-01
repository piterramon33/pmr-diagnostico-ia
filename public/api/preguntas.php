<?php

declare(strict_types=1);

/** GET: catálogo de preguntas y datos públicos (site key de Turnstile, link de agenda). Sin secretos. */

/** @var \Pmr\Diagnostico\App $app */
$app = require (require __DIR__ . '/../app-path.php') . '/bootstrap.php';

\Pmr\Diagnostico\App::sendJson(200, $app->publicConfig());
