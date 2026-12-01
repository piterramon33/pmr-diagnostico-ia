<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/**
 * Cliente de LLM. Implementaciones: AnthropicClient (real) y MockLlmClient (tests y desarrollo).
 */
interface LlmClient
{
    /**
     * Devuelve el texto crudo de la respuesta del modelo (se espera JSON).
     *
     * @param array<string, mixed> $jsonSchema esquema para salida estructurada
     * @throws LlmException si el proveedor falla, se agota el timeout o el modelo se niega
     */
    public function complete(string $system, string $user, array $jsonSchema): string;

    /** Identificador del modelo, para guardarlo con el lead. */
    public function modelName(): string;
}
