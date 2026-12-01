<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/**
 * No se pudo obtener un diagnóstico válido. Al usuario solo se le muestra un
 * mensaje para reintentar; el detalle queda para el log.
 */
final class DiagnosisFailed extends \RuntimeException
{
    public const LLM_UNAVAILABLE = 'llm_unavailable';
    public const INVALID_OUTPUT = 'invalid_output';

    /** @param string[] $details */
    public function __construct(public readonly string $reason, public readonly array $details = [], ?\Throwable $previous = null)
    {
        parent::__construct($reason . ($details ? ': ' . implode('; ', array_slice($details, 0, 5)) : ''), 0, $previous);
    }
}
