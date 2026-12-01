<?php

declare(strict_types=1);

namespace Pmr\Diagnostico\Tests;

/** Acceso a los fixtures de tests (datos ficticios). */
final class Fixtures
{
    public const CASOS = ['pyme_chica', 'pyme_mediana', 'sin_herramientas'];

    /** @return array<string, mixed> */
    public static function input(string $name): array
    {
        return json_decode(self::raw("input/$name.json"), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function llmRaw(string $name): string
    {
        return self::raw("llm/$name");
    }

    /** @return array<string, mixed> */
    public static function llm(string $name): array
    {
        return json_decode(self::raw("llm/$name.json"), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, array{string}> */
    public static function casos(): array
    {
        $out = [];
        foreach (self::CASOS as $c) {
            $out[$c] = [$c];
        }
        return $out;
    }

    private static function raw(string $rel): string
    {
        $path = __DIR__ . '/Fixtures/' . $rel;
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException("Fixture no encontrado: $path");
        }
        return $raw;
    }
}
