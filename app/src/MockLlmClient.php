<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/**
 * LLM falso: devuelve respuestas preparadas en orden, sin gastar tokens.
 * Cada respuesta es un string (texto crudo) o una LlmException para simular fallas.
 * Si se acaban las respuestas, repite la última.
 *
 * Solo se permite con app.env = development o en tests (ver Bootstrap).
 */
final class MockLlmClient implements LlmClient
{
    /** @var list<array{system: string, user: string}> */
    public array $calls = [];

    /** @param list<string|LlmException> $responses */
    public function __construct(private array $responses)
    {
        if ($responses === []) {
            throw new \InvalidArgumentException('MockLlmClient necesita al menos una respuesta.');
        }
    }

    public static function fromFile(string $path): self
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException("No se pudo leer el mock: $path");
        }
        return new self([$raw]);
    }

    public function complete(string $system, string $user, array $jsonSchema): string
    {
        $this->calls[] = ['system' => $system, 'user' => $user];
        $i = min(count($this->calls) - 1, count($this->responses) - 1);
        $r = $this->responses[$i];
        if ($r instanceof LlmException) {
            throw $r;
        }
        return $r;
    }

    public function modelName(): string
    {
        return 'mock';
    }
}
