<?php

declare(strict_types=1);

namespace Pmr\Diagnostico\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pmr\Diagnostico\DiagnosisSchema;

final class DiagnosisSchemaTest extends TestCase
{
    public static function casos(): array
    {
        return Fixtures::casos();
    }

    #[DataProvider('casos')]
    public function testLasSalidasMockCumplenElEsquema(string $caso): void
    {
        $errors = (new DiagnosisSchema())->validate(Fixtures::llm($caso));
        $this->assertSame([], $errors);
    }

    /** @return array<string, array{callable, string}> */
    public static function rotos(): array
    {
        return [
            'dos oportunidades' => [fn (array $d) => array_merge($d, ['oportunidades' => array_slice($d['oportunidades'], 0, 2)]), 'oportunidades'],
            'clave extra en raíz' => [fn (array $d) => $d + ['precio' => 'USD 900'], 'clave no permitida'],
            'falta resumen' => [function (array $d) { unset($d['resumen']); return $d; }, 'falta "resumen"'],
            'etiqueta no coincide' => [function (array $d) { $d['nivel_madurez']['etiqueta'] = 'Integrado'; return $d; }, 'nivel_madurez.etiqueta'],
            'nivel como texto' => [function (array $d) { $d['nivel_madurez']['nivel'] = '2'; return $d; }, 'nivel_madurez.nivel'],
            'delegación inválida' => [function (array $d) { $d['oportunidades'][0]['delegacion'] = 'robot'; return $d; }, 'delegacion'],
            'estimación sin supuesto' => [function (array $d) { $d['oportunidades'][1]['estimacion'] = 'Ahorran entre 5 y 10 horas.'; return $d; }, 'supuesto'],
            'promesa de ahorro' => [function (array $d) { $d['resumen'] .= ' Ahorro garantizado desde el primer mes.'; return $d; }, 'promesa'],
            'aviso sin estimaciones' => [function (array $d) { $d['aviso'] = 'Este es un documento informativo de PMR-Studio.'; return $d; }, 'aviso'],
            'riesgos vacíos' => [fn (array $d) => array_merge($d, ['riesgos' => []]), 'riesgos'],
            'texto demasiado largo' => [function (array $d) { $d['oportunidades'][2]['titulo'] = str_repeat('x', 200); return $d; }, 'titulo'],
            'oportunidad con clave extra' => [function (array $d) { $d['oportunidades'][0]['precio'] = 'USD 1'; return $d; }, 'clave no permitida'],
        ];
    }

    #[DataProvider('rotos')]
    public function testRechazaSalidasRotas(callable $romper, string $esperado): void
    {
        $errors = (new DiagnosisSchema())->validate($romper(Fixtures::llm('pyme_chica')));
        $this->assertNotSame([], $errors);
        $this->assertStringContainsString($esperado, implode(' | ', $errors));
    }

    public function testRechazaNoObjetos(): void
    {
        $s = new DiagnosisSchema();
        $this->assertNotSame([], $s->validate(null));
        $this->assertNotSame([], $s->validate('texto'));
        $this->assertNotSame([], $s->validate([1, 2, 3]));
    }

    public function testJsonSchemaListaLasMismasClaves(): void
    {
        $schema = DiagnosisSchema::jsonSchema();
        $this->assertSame(array_keys(Fixtures::llm('pyme_chica')), $schema['required']);
        $this->assertFalse($schema['additionalProperties']);
        $this->assertSame(3, $schema['properties']['oportunidades']['minItems']);
    }
}
