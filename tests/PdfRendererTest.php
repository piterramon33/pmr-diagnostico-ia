<?php

declare(strict_types=1);

namespace Pmr\Diagnostico\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pmr\Diagnostico\PdfRenderer;

final class PdfRendererTest extends TestCase
{
    private string $storage;

    protected function setUp(): void
    {
        $this->storage = sys_get_temp_dir() . '/pmr-diag-test-' . bin2hex(random_bytes(4));
        mkdir($this->storage);
    }

    private function renderer(): PdfRenderer
    {
        return new PdfRenderer(
            ['name' => 'PMR-Studio', 'tagline' => 'Software a medida para pymes', 'primary' => '#1F3A5F', 'accent' => '#E8833A', 'website' => 'https://example.com', 'contact_email' => 'hola@example.com'],
            'https://example.com/agendar',
            $this->storage,
        );
    }

    private static function meta(): array
    {
        return ['nombre' => 'Laura Ficticia', 'empresa' => 'Rotisería de Prueba', 'created_at' => '2026-12-01 10:00:00'];
    }

    public static function casos(): array
    {
        return Fixtures::casos();
    }

    #[DataProvider('casos')]
    public function testGeneraUnPdfPorCaso(string $caso): void
    {
        $pdf = $this->renderer()->render(Fixtures::llm($caso), self::meta());
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(5000, strlen($pdf));
    }

    public function testElHtmlEstaMarcadoComoPreliminarYCierraConLlamadoAAgendar(): void
    {
        $html = $this->renderer()->html(Fixtures::llm('pyme_chica'), self::meta());
        $this->assertStringContainsString('DIAGNÓSTICO PRELIMINAR', $html);
        $this->assertStringContainsString('Agendemos una reunión', $html);
        $this->assertStringContainsString('https://example.com/agendar', $html);
        $this->assertLessThan(strpos($html, 'Agendemos una reunión'), strpos($html, 'Próximo paso sugerido'));
    }

    public function testEscapaElTextoDelModelo(): void
    {
        $d = Fixtures::llm('pyme_chica');
        $d['resumen'] = '<img src="https://evil.example/x.png"><script>alert(1)</script> Texto normal del resumen para el test.';
        $html = $this->renderer()->html($d, self::meta());
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img src="https://evil', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testConMailtoMuestraElEmailParaCoordinar(): void
    {
        $r = new PdfRenderer(['name' => 'PMR-Studio', 'contact_email' => 'hola@example.com'], 'mailto:hola@example.com?subject=Reuni%C3%B3n', $this->storage);
        $html = $r->html(Fixtures::llm('pyme_chica'), self::meta());
        $this->assertStringContainsString('Escribinos para coordinar el horario', $html);
        $this->assertStringContainsString('href="mailto:hola@example.com?subject=Reuni%C3%B3n"', $html);
        $this->assertSame(1, substr_count($html, 'hola@example.com</a>'));
    }

    public function testIgnoraUnLinkDeAgendaQueNoEsHttp(): void
    {
        $r = new PdfRenderer(['name' => 'PMR-Studio'], 'javascript:alert(1)', $this->storage);
        $html = $r->html(Fixtures::llm('pyme_chica'), self::meta());
        $this->assertStringNotContainsString('javascript:', $html);
    }
}
