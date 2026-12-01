<?php

declare(strict_types=1);

namespace Pmr\Diagnostico\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pmr\Diagnostico\InputValidator;

final class InputValidatorTest extends TestCase
{
    private InputValidator $v;

    protected function setUp(): void
    {
        $this->v = new InputValidator();
    }

    public static function casos(): array
    {
        return Fixtures::casos();
    }

    #[DataProvider('casos')]
    public function testLosTresCasosSonValidos(string $caso): void
    {
        $r = $this->v->validate(Fixtures::input($caso));
        $this->assertTrue($r['ok'], json_encode($r['errors'], JSON_UNESCAPED_UNICODE));
        $this->assertTrue($r['data']['consentimiento_datos']);
        $this->assertTrue($r['data']['consentimiento_contacto']);
    }

    public function testSinConsentimientoNoPasa(): void
    {
        $in = Fixtures::input('pyme_chica');
        $in['consentimiento_datos'] = false;
        unset($in['consentimiento_contacto']);
        $r = $this->v->validate($in);
        $this->assertFalse($r['ok']);
        $this->assertArrayHasKey('consentimiento_datos', $r['errors']);
        $this->assertArrayHasKey('consentimiento_contacto', $r['errors']);
        $this->assertSame([], $r['data'], 'Sin consentimiento no se devuelven datos');
    }

    public function testConsentimientoComoTextoNoAlcanza(): void
    {
        $in = Fixtures::input('pyme_chica');
        $in['consentimiento_datos'] = 'true';
        $this->assertArrayHasKey('consentimiento_datos', $this->v->validate($in)['errors']);
    }

    public function testNingunaNoSeCombinaConOtras(): void
    {
        $in = Fixtures::input('sin_herramientas');
        $in['herramientas'] = ['ninguna', 'excel'];
        $this->assertArrayHasKey('herramientas', $this->v->validate($in)['errors']);
    }

    public function testOpcionFueraDelCatalogo(): void
    {
        $in = Fixtures::input('pyme_mediana');
        $in['presupuesto'] = 'un_millon';
        $in['herramientas'] = ['excel', 'sap'];
        $r = $this->v->validate($in);
        $this->assertArrayHasKey('presupuesto', $r['errors']);
        $this->assertArrayHasKey('herramientas', $r['errors']);
    }

    public function testCanalWhatsappExigeTelefono(): void
    {
        $in = Fixtures::input('pyme_chica');
        $in['whatsapp'] = '';
        $this->assertArrayHasKey('whatsapp', $this->v->validate($in)['errors']);
    }

    public function testEmailInvalido(): void
    {
        $in = Fixtures::input('pyme_chica');
        $in['email'] = 'no-es-un-email';
        $this->assertArrayHasKey('email', $this->v->validate($in)['errors']);
    }

    public function testLimpiaEtiquetasYEspacios(): void
    {
        $in = Fixtures::input('pyme_chica');
        $in['proceso_repetitivo'] = "  <script>alert(1)</script>Cargar   pedidos\n\na mano en la planilla  ";
        $r = $this->v->validate($in);
        $this->assertTrue($r['ok']);
        $this->assertSame('alert(1)Cargar pedidos a mano en la planilla', $r['data']['proceso_repetitivo']);
    }

    public function testProcesoDemasiadoLargo(): void
    {
        $in = Fixtures::input('pyme_chica');
        $in['proceso_repetitivo'] = str_repeat('a', InputValidator::MAX_PROCESO + 50);
        $this->assertArrayHasKey('proceso_repetitivo', $this->v->validate($in)['errors']);
    }

    public function testRubroOtroExigeDescripcion(): void
    {
        $in = Fixtures::input('pyme_chica');
        $in['rubro'] = 'otro';
        $this->assertArrayHasKey('rubro_otro', $this->v->validate($in)['errors']);
        $in['rubro_otro'] = 'Veterinaria';
        $r = $this->v->validate($in);
        $this->assertTrue($r['ok']);
        $this->assertSame('Veterinaria', $r['data']['rubro_otro']);
    }
}
