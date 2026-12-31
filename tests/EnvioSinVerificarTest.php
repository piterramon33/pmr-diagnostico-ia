<?php

declare(strict_types=1);

namespace Pmr\Diagnostico\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pmr\Diagnostico\App;
use Pmr\Diagnostico\DiagnosisService;
use Pmr\Diagnostico\DiagnosticoController;
use Pmr\Diagnostico\InputValidator;
use Pmr\Diagnostico\LeadRepository;
use Pmr\Diagnostico\MockLlmClient;
use Pmr\Diagnostico\NullNotifier;
use Pmr\Diagnostico\RateLimiter;
use Pmr\Diagnostico\SmtpNotifier;
use Pmr\Diagnostico\Turnstile;
use Pmr\Diagnostico\UnverifiedGate;

/** Envíos sin captcha cuando Turnstile no carga: qué se acepta, qué se rechaza y los topes. */
final class EnvioSinVerificarTest extends TestCase
{
    private const SAL = 'sal-de-test';
    private const IP = '203.0.113.10';

    private \PDO $pdo;
    private NullNotifier $notifier;
    private MockLlmClient $llm;
    private int $ahora = 1_800_000_000;
    private int $turnstileCalls = 0;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec((string) file_get_contents(dirname(__DIR__) . '/database/schema.sqlite.sql'));
        $this->notifier = new NullNotifier();
        $this->llm = new MockLlmClient([Fixtures::llmRaw('pyme_chica.json')]);
    }

    private function controller(int $porIp = 2, int $porDia = 20, bool $habilitado = true): DiagnosticoController
    {
        $clock = fn (): int => $this->ahora;
        $turnstile = new Turnstile('secreto', 5, function (string $url, array $f): string {
            $this->turnstileCalls++;
            return (string) json_encode(['success' => $f['response'] === 'token-ok']);
        });
        $gate = new UnverifiedGate(
            new RateLimiter($this->pdo, $porIp, $porIp, $clock),
            new RateLimiter($this->pdo, $porDia, $porDia, $clock),
            self::SAL,
            $clock,
        );
        return new DiagnosticoController(
            new RateLimiter($this->pdo, 100, 100, $clock),
            $turnstile,
            new InputValidator(),
            new DiagnosisService($this->llm),
            new LeadRepository($this->pdo),
            $this->notifier,
            self::SAL,
            '2026-12-01',
            '',
            16384,
            'mock',
            static function (string $m): void {
            },
            $habilitado ? $gate : null,
        );
    }

    /** @param array<string, mixed> $cambios */
    private function enviar(DiagnosticoController $c, array $cambios = [], string $ip = self::IP): array
    {
        $in = array_merge(Fixtures::input('pyme_chica'), [
            'turnstile_token' => '',
            'sin_verificar'   => true,
            'inicio'          => UnverifiedGate::issueStart(self::SAL, $this->ahora - 60),
            'detalle_extra'   => '',
        ], $cambios);
        return $c->handle('POST', 'application/json', (string) json_encode($in), $ip);
    }

    public function testSinCaptchaSeAceptaYElAvisoLlegaMarcado(): void
    {
        $r = $this->enviar($this->controller());

        $this->assertSame(200, $r['status'], (string) json_encode($r['body']));
        $this->assertSame(0, $this->turnstileCalls);
        $this->assertTrue($this->notifier->leads[0]['sin_verificar']);
        $this->assertStringStartsWith('[SIN VERIFICAR] ', SmtpNotifier::subject($this->notifier->leads[0]));
        $body = SmtpNotifier::body(1, $this->notifier->leads[0], Fixtures::llm('pyme_chica'));
        $this->assertStringContainsString('Verificación anti-spam: NO completada', $body);
    }

    public function testConCaptchaElAvisoNoSeMarcaNiGastaCupo(): void
    {
        $c = $this->controller(porIp: 1);
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(200, $this->enviar($c, ['turnstile_token' => 'token-ok', 'sin_verificar' => false])['status']);
        }
        $this->assertFalse($this->notifier->leads[0]['sin_verificar']);
        $this->assertStringStartsWith('Nuevo lead', SmtpNotifier::subject($this->notifier->leads[0]));
        $this->assertSame(200, $this->enviar($c)['status'], 'El cupo sin verificar tiene que seguir libre');
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function rechazados(): array
    {
        $t = 1_800_000_000;
        $firma = substr(UnverifiedGate::issueStart(self::SAL, $t - 60), strlen((string) $t) + 1);
        return [
            'token presente pero inválido' => [['turnstile_token' => 'token-malo']],
            'no pide enviar sin verificar' => [['sin_verificar' => false]],
            'sin_verificar no booleano'    => [['sin_verificar' => 'true']],
            'campo trampa completo'        => [['detalle_extra' => 'http://spam.example']],
            'demasiado rápido'             => [['inicio' => UnverifiedGate::issueStart(self::SAL, $t - 14)]],
            'formulario de otro día'       => [['inicio' => UnverifiedGate::issueStart(self::SAL, $t - 86401)]],
            'marca de tiempo del futuro'   => [['inicio' => UnverifiedGate::issueStart(self::SAL, $t + 60)]],
            'firma de otra sal'            => [['inicio' => UnverifiedGate::issueStart('otra', $t - 60)]],
            'hora cambiada'                => [['inicio' => ($t - 90) . '.' . $firma]],
            'sin marca de tiempo'          => [['inicio' => '']],
            'marca de tiempo no texto'     => [['inicio' => ['x']]],
        ];
    }

    /** @param array<string, mixed> $cambios */
    #[DataProvider('rechazados')]
    public function testRechazaSinLlamarAlModelo(array $cambios): void
    {
        $r = $this->enviar($this->controller(), $cambios);
        $this->assertSame(403, $r['status']);
        $this->assertCount(0, $this->llm->calls);
        $this->assertCount(0, $this->notifier->sent);
    }

    public function testTopePorIpSeRenuevaAlDiaSiguiente(): void
    {
        $c = $this->controller(porIp: 2);
        $this->assertSame(200, $this->enviar($c)['status']);
        $this->assertSame(200, $this->enviar($c)['status']);
        $r = $this->enviar($c);
        $this->assertSame(429, $r['status']);
        $this->assertSame('unverified_limit', $r['body']['error']);
        $this->assertCount(2, $this->llm->calls);

        $this->assertSame(200, $this->enviar($c, [], '198.51.100.7')['status'], 'Otra IP sigue pudiendo');
        $this->ahora += 86401;
        $this->assertSame(200, $this->enviar($c)['status']);
    }

    public function testTopeDeTodoElSitioNoAfectaALosVerificados(): void
    {
        $c = $this->controller(porDia: 3);
        for ($i = 1; $i <= 3; $i++) {
            $this->assertSame(200, $this->enviar($c, [], "198.51.100.$i")['status']);
        }
        $this->assertSame(429, $this->enviar($c, [], '198.51.100.99')['status']);
        $this->assertCount(3, $this->llm->calls);
        $this->assertSame(200, $this->enviar($c, ['turnstile_token' => 'token-ok'], '198.51.100.99')['status']);
    }

    public function testUnErrorDeDatosNoGastaElCupo(): void
    {
        $c = $this->controller(porIp: 1);
        $this->assertSame(422, $this->enviar($c, ['email' => 'mal'])['status']);
        $this->assertSame(200, $this->enviar($c)['status']);
    }

    public function testDesactivadoExigeElCaptcha(): void
    {
        $this->assertSame(403, $this->enviar($this->controller(habilitado: false))['status']);
    }

    public function testLaConfigPublicaDaLaMarcaFirmadaYElPermiso(): void
    {
        $c = require dirname(__DIR__) . '/config/config.example.php';
        $c['app']['ip_salt'] = self::SAL;
        $pub = (new App($c, dirname(__DIR__)))->publicConfig();
        $this->assertTrue($pub['permite_sin_verificar']);
        $this->assertSame(UnverifiedGate::issueStart(self::SAL, (int) explode('.', $pub['inicio'])[0]), $pub['inicio']);

        $c['rate_limit']['unverified_per_day'] = 0;
        $this->assertFalse((new App($c, dirname(__DIR__)))->publicConfig()['permite_sin_verificar']);

        // El servidor en producción no tiene las claves nuevas: valen los topes por defecto.
        unset($c['rate_limit']['unverified_per_day'], $c['rate_limit']['unverified_per_ip']);
        $this->assertTrue((new App($c, dirname(__DIR__)))->publicConfig()['permite_sin_verificar']);
    }
}
