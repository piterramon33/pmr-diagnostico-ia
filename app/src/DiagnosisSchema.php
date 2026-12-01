<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/**
 * Esquema fijo del diagnóstico y su validador estricto.
 *
 * - Sin claves extra en ningún nivel.
 * - Exactamente 3 oportunidades.
 * - Enums cerrados y largos acotados.
 * - Reglas de contenido: cada estimación declara su supuesto, el aviso habla de
 *   estimaciones y no hay promesas ("garantizado", "100%").
 *
 * jsonSchema() devuelve el mismo esquema en formato JSON Schema para el prompt
 * y para la documentación.
 */
final class DiagnosisSchema
{
    public const NIVELES = [1 => 'Inicial', 2 => 'Básico', 3 => 'En desarrollo', 4 => 'Integrado'];
    public const AREAS = ['atencion_cliente', 'administracion', 'stock_logistica', 'direccion'];
    public const DELEGACION = ['ia_sola', 'ia_con_revision', 'humano'];
    public const NIVEL_3 = ['alto', 'medio', 'bajo'];

    private const PROMESAS = [
        '/garantiz/iu',
        '/\b100\s?%/u',
        '/sin\s+ning[uú]n\s+riesgo/iu',
        '/resultados?\s+asegurados?/iu',
    ];

    /** @var string[] */
    private array $errors = [];

    /** @return string[] lista de errores; vacía si es válido */
    public function validate(mixed $d): array
    {
        $this->errors = [];

        if (!is_array($d) || array_is_list($d)) {
            return ['raíz: se esperaba un objeto'];
        }

        $this->keys($d, ['resumen', 'nivel_madurez', 'oportunidades', 'riesgos', 'queda_en_manos_humanas', 'proximo_paso', 'aviso'], 'raíz');

        $this->str($d, 'resumen', 40, 900, 'resumen');

        if ($this->obj($d, 'nivel_madurez', 'nivel_madurez')) {
            $n = $d['nivel_madurez'];
            $this->keys($n, ['nivel', 'etiqueta', 'justificacion'], 'nivel_madurez');
            $nivel = $n['nivel'] ?? null;
            if (!is_int($nivel) || !isset(self::NIVELES[$nivel])) {
                $this->errors[] = 'nivel_madurez.nivel: entero de 1 a 4';
            } elseif (($n['etiqueta'] ?? null) !== self::NIVELES[$nivel]) {
                $this->errors[] = 'nivel_madurez.etiqueta: debe ser "' . self::NIVELES[$nivel] . '" para el nivel ' . $nivel;
            }
            $this->str($n, 'justificacion', 20, 400, 'nivel_madurez.justificacion');
        }

        if ($this->list($d, 'oportunidades', 3, 3, 'oportunidades')) {
            foreach ($d['oportunidades'] as $i => $o) {
                $p = "oportunidades[$i]";
                if (!is_array($o) || array_is_list($o)) {
                    $this->errors[] = "$p: se esperaba un objeto";
                    continue;
                }
                $this->keys($o, ['titulo', 'descripcion', 'area', 'delegacion', 'que_necesita', 'como_se_revisa', 'impacto', 'esfuerzo', 'estimacion'], $p);
                $this->str($o, 'titulo', 5, 90, "$p.titulo");
                $this->str($o, 'descripcion', 20, 500, "$p.descripcion");
                $this->enum($o, 'area', self::AREAS, "$p.area");
                $this->enum($o, 'delegacion', self::DELEGACION, "$p.delegacion");
                $this->strList($o, 'que_necesita', 1, 5, 3, 160, "$p.que_necesita");
                $this->str($o, 'como_se_revisa', 10, 300, "$p.como_se_revisa");
                $this->enum($o, 'impacto', self::NIVEL_3, "$p.impacto");
                $this->enum($o, 'esfuerzo', self::NIVEL_3, "$p.esfuerzo");
                if ($this->str($o, 'estimacion', 10, 300, "$p.estimacion") && mb_stripos($o['estimacion'], 'supuesto') === false) {
                    $this->errors[] = "$p.estimacion: tiene que declarar el supuesto (\"Supuesto: ...\")";
                }
            }
        }

        if ($this->list($d, 'riesgos', 1, 4, 'riesgos')) {
            foreach ($d['riesgos'] as $i => $r) {
                $p = "riesgos[$i]";
                if (!is_array($r) || array_is_list($r)) {
                    $this->errors[] = "$p: se esperaba un objeto";
                    continue;
                }
                $this->keys($r, ['riesgo', 'mitigacion'], $p);
                $this->str($r, 'riesgo', 5, 200, "$p.riesgo");
                $this->str($r, 'mitigacion', 5, 300, "$p.mitigacion");
            }
        }

        $this->strList($d, 'queda_en_manos_humanas', 1, 5, 3, 160, 'queda_en_manos_humanas');

        if ($this->obj($d, 'proximo_paso', 'proximo_paso')) {
            $this->keys($d['proximo_paso'], ['titulo', 'descripcion'], 'proximo_paso');
            $this->str($d['proximo_paso'], 'titulo', 5, 90, 'proximo_paso.titulo');
            $this->str($d['proximo_paso'], 'descripcion', 20, 500, 'proximo_paso.descripcion');
        }

        if ($this->str($d, 'aviso', 20, 400, 'aviso') && mb_stripos($d['aviso'], 'estimaci') === false) {
            $this->errors[] = 'aviso: tiene que aclarar que son estimaciones';
        }

        if ($this->errors === []) {
            $this->checkPromesas($d, 'raíz');
        }

        return $this->errors;
    }

    /** @return array<string, mixed> */
    public static function jsonSchema(): array
    {
        $s = fn (int $min, int $max) => ['type' => 'string', 'minLength' => $min, 'maxLength' => $max];
        $obj = fn (array $props) => [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => array_keys($props),
            'properties' => $props,
        ];

        return $obj([
            'resumen' => $s(40, 900),
            'nivel_madurez' => $obj([
                'nivel' => ['type' => 'integer', 'enum' => [1, 2, 3, 4]],
                'etiqueta' => ['type' => 'string', 'enum' => array_values(self::NIVELES)],
                'justificacion' => $s(20, 400),
            ]),
            'oportunidades' => [
                'type' => 'array', 'minItems' => 3, 'maxItems' => 3,
                'items' => $obj([
                    'titulo' => $s(5, 90),
                    'descripcion' => $s(20, 500),
                    'area' => ['type' => 'string', 'enum' => self::AREAS],
                    'delegacion' => ['type' => 'string', 'enum' => self::DELEGACION],
                    'que_necesita' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 5, 'items' => $s(3, 160)],
                    'como_se_revisa' => $s(10, 300),
                    'impacto' => ['type' => 'string', 'enum' => self::NIVEL_3],
                    'esfuerzo' => ['type' => 'string', 'enum' => self::NIVEL_3],
                    'estimacion' => $s(10, 300),
                ]),
            ],
            'riesgos' => [
                'type' => 'array', 'minItems' => 1, 'maxItems' => 4,
                'items' => $obj(['riesgo' => $s(5, 200), 'mitigacion' => $s(5, 300)]),
            ],
            'queda_en_manos_humanas' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 5, 'items' => $s(3, 160)],
            'proximo_paso' => $obj(['titulo' => $s(5, 90), 'descripcion' => $s(20, 500)]),
            'aviso' => $s(20, 400),
        ]);
    }

    // ---- helpers ----

    /** @param array<string, mixed> $a @param string[] $expected */
    private function keys(array $a, array $expected, string $path): void
    {
        foreach (array_diff($expected, array_keys($a)) as $missing) {
            $this->errors[] = "$path: falta \"$missing\"";
        }
        foreach (array_diff(array_keys($a), $expected) as $extra) {
            $this->errors[] = "$path: clave no permitida \"$extra\"";
        }
    }

    /** @param array<string, mixed> $a */
    private function str(array $a, string $k, int $min, int $max, string $path): bool
    {
        if (!array_key_exists($k, $a)) {
            return false; // ya reportado por keys()
        }
        $v = $a[$k];
        if (!is_string($v)) {
            $this->errors[] = "$path: se esperaba texto";
            return false;
        }
        $len = mb_strlen(trim($v));
        if ($len < $min || $len > $max) {
            $this->errors[] = "$path: largo $len fuera de rango ($min-$max)";
            return false;
        }
        return true;
    }

    /** @param array<string, mixed> $a @param string[] $allowed */
    private function enum(array $a, string $k, array $allowed, string $path): void
    {
        if (array_key_exists($k, $a) && !in_array($a[$k], $allowed, true)) {
            $this->errors[] = "$path: valor no permitido (usar " . implode('|', $allowed) . ')';
        }
    }

    /** @param array<string, mixed> $a */
    private function obj(array $a, string $k, string $path): bool
    {
        if (!array_key_exists($k, $a)) {
            return false;
        }
        if (!is_array($a[$k]) || array_is_list($a[$k])) {
            $this->errors[] = "$path: se esperaba un objeto";
            return false;
        }
        return true;
    }

    /** @param array<string, mixed> $a */
    private function list(array $a, string $k, int $min, int $max, string $path): bool
    {
        if (!array_key_exists($k, $a)) {
            return false;
        }
        $v = $a[$k];
        if (!is_array($v) || !array_is_list($v)) {
            $this->errors[] = "$path: se esperaba una lista";
            return false;
        }
        if (count($v) < $min || count($v) > $max) {
            $this->errors[] = "$path: se esperaban entre $min y $max elementos, llegaron " . count($v);
            return false;
        }
        return true;
    }

    /** @param array<string, mixed> $a */
    private function strList(array $a, string $k, int $min, int $max, int $smin, int $smax, string $path): void
    {
        if (!$this->list($a, $k, $min, $max, $path)) {
            return;
        }
        foreach ($a[$k] as $i => $item) {
            $this->str([$i => $item], (string) $i, $smin, $smax, "{$path}[$i]");
        }
    }

    private function checkPromesas(mixed $node, string $path): void
    {
        if (is_string($node)) {
            foreach (self::PROMESAS as $re) {
                if (preg_match($re, $node)) {
                    $this->errors[] = "$path: contiene una promesa no permitida";
                    return;
                }
            }
            return;
        }
        if (is_array($node)) {
            foreach ($node as $k => $v) {
                $this->checkPromesas($v, "$path.$k");
            }
        }
    }
}
