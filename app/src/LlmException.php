<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/** Falla del proveedor de LLM (red, timeout, HTTP, rechazo del modelo). No se reintenta. */
final class LlmException extends \RuntimeException
{
}
