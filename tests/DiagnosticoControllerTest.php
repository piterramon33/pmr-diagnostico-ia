<?php

declare(strict_types=1);

namespace Pmr\Diagnostico\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pmr\Diagnostico\DiagnosisSchema;
use Pmr\Diagnostico\DiagnosisService;
use Pmr\Diagnostico\DiagnosticoController;
use Pmr\Diagnostico\InputValidator;
use Pmr\Diagnostico\LeadRepository;
use Pmr\Diagnostico\LlmClient;
use Pmr\Diagnostico\LlmException;
use Pmr\Diagnostico\MockLlmClient;
use Pmr\Diagnostico\Notifier;
use Pmr\Diagnostico\NullNotifier;
use Pmr\Diagnostico\RateLimiter;
use Pmr\Diagnostico\Turnstile;

/**
 * Pipeline completo con mocks: validación → límite por IP → captcha → LLM (mock) →
 * esquema → MySQL (SQLite en memoria) → aviso. No gasta tokens ni llama a Cloudflare.
 */
final class DiagnosticoControllerTest extends TestCase
{
    private \PDO $pdo;
    private NullNotifier $notifier;
    /** @var list<string> */
    private array $logs = [];
    private int $turnstileCalls = 0;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec((string) file_get_contents(dirname(__DIR__) . '/database/schema.sqlite.sql'));
        $this->notifier = new NullNotifier();
    }

    private function controller(LlmClient $llm, bool $captchaOk = true, int $perHour = 5, ?Notifier $notifier = null): DiagnosticoController
    {
        $turnstile = new Turnstile('secreto-de-test', 5, function (string $url, array $fields) use ($captchaOk): string {
            $this->turnstileCalls++;
            return json_encode(['success' => $captchaOk && $fields['response'] === 'token-ok']);
        });

        return new DiagnosticoController(
            new RateLimiter($this->pdo, $perHour, 20),
            $turnstile,
            new InputValidator(),
            new DiagnosisService($llm),
            new LeadRepository($this->pdo),
            $notifier ?? $this->notifier,
            'sal-de-test',
            '2026-12-01',
            'https://example.com/agendar',
            16384,
            $llm->modelName(),
            function (string $m): void { $this->logs[] = $m; },
        );
    }

    /** @param array<string, mixed> $input */
    private function post(DiagnosticoController $c, array $input, string $ip = '203.0.113.10'): array
    {
        $input['turnstile_token'] ??= 'token-ok';
        return $c->handle('POST', 'application/json', (string) json_encode($input), $ip);
    }

    private function leadCount(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn();
    }

    public static function casos(): array
    {
        return Fixtures::casos();
    }

    #[DataProvider('casos')]
    public function testPipelineCompletoPorCaso(string $caso): void
    {
        $r = $this->post($this->controller(new MockLlmClient([Fixtures::llmRaw("$caso.json")])), Fixtures::input($caso));

        $this->assertSame(200, $r['status'], json_encode($r['body'], JSON_UNESCAPED_UNICODE));
        $this->assertTrue($r['body']['ok']);
        $this->assertSame([], (new DiagnosisSchema())->validate($r['body']['diagnostico']));
        $this->assertSame(DiagnosisService::AVISO_FIJO, $r['body']['aviso_fijo']);
        $this->assertMatchesRegularExpression('#^api/pdf\.php\?t=[a-f0-9]{32}$#', $r['body']['pdf_url']);

        // Lead guardado con consentimiento, IP hasheada y diagnóstico recuperable por token.
        $row = $this->pdo->query('SELECT * FROM leads')->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame(1, $this->leadCount());
        $this->assertSame(1, (int) $row['consentimiento_datos']);
        $this->assertSame(1, (int) $row['consentimiento_contacto']);
        $this->assertSame('2026-12-01', $row['consentimiento_version']);
        $this->assertStringNotContainsString('203.0.113.10', $row['ip_hash']);
        $this->assertSame(64, strlen($row['ip_hash']));

        $token = substr($r['body']['pdf_url'], strlen('api/pdf.php?t='));
        $found = (new LeadRepository($this->pdo))->findByTokenHash(LeadRepository::hashToken($token), 30);
        $this->assertSame($r['body']['diagnostico'], $found['diagnostico']);

        $this->assertCount(1, $this->notifier->sent);
    }

    public function testRespuestaRotaDelLlmDevuelveMensajeParaReintentar(): void
    {
        $r = $this->post($this->controller(new MockLlmClient([Fixtures::llmRaw('roto_no_json.txt')])), Fixtures::input('pyme_chica'));

        $this->assertSame(503, $r['status']);
        $this->assertSame('retry', $r['body']['error']);
        $this->assertSame(DiagnosticoController::MSG_RETRY, $r['body']['message']);
        $this->assertArrayNotHasKey('diagnostico', $r['body']);
        $this->assertSame(0, $this->leadCount());
    }

    public function testTimeoutDelModeloDevuelveMensajeParaReintentar(): void
    {
        $r = $this->post($this->controller(new MockLlmClient([new LlmException('Timeout tras 20 s')])), Fixtures::input('pyme_mediana'));
        $this->assertSame(503, $r['status']);
        $this->assertStringContainsString('Timeout', implode(' ', $this->logs));
    }

    public function testCaptchaInvalidoNoLlegaAlModelo(): void
    {
        $mock = new MockLlmClient([Fixtures::llmRaw('pyme_chica.json')]);
        $r = $this->post($this->controller($mock, captchaOk: false), Fixtures::input('pyme_chica'));
        $this->assertSame(403, $r['status']);
        $this->assertCount(0, $mock->calls);
    }

    public function testSinConsentimientoNoSeGuardaNiSeLlamaAlModelo(): void
    {
        $mock = new MockLlmClient([Fixtures::llmRaw('pyme_chica.json')]);
        $in = Fixtures::input('pyme_chica');
        $in['consentimiento_contacto'] = false;
        $r = $this->post($this->controller($mock), $in);

        $this->assertSame(422, $r['status']);
        $this->assertArrayHasKey('consentimiento_contacto', $r['body']['fields']);
        $this->assertCount(0, $mock->calls);
        $this->assertSame(0, $this->leadCount());
    }

    public function testLimitePorIpCortaAntesDelCaptchaYDelModelo(): void
    {
        $mock = new MockLlmClient([Fixtures::llmRaw('pyme_chica.json')]);
        $c = $this->controller($mock, perHour: 2);
        $in = Fixtures::input('pyme_chica');

        $this->assertSame(200, $this->post($c, $in)['status']);
        $this->assertSame(200, $this->post($c, $in)['status']);
        $callsBefore = $this->turnstileCalls;
        $r = $this->post($c, $in);

        $this->assertSame(429, $r['status']);
        $this->assertSame($callsBefore, $this->turnstileCalls, 'No debe llamar al captcha');
        $this->assertCount(2, $mock->calls, 'No debe llamar al modelo');
        // Otra IP sigue pudiendo.
        $this->assertSame(200, $this->post($c, $in, '198.51.100.7')['status']);
    }

    public function testFallaDelEmailNoRompeLaRespuesta(): void
    {
        $roto = new class implements Notifier {
            public function notifyNewLead(int $leadId, array $lead, array $diagnosis): void
            {
                throw new \RuntimeException('SMTP caído');
            }
        };
        $r = $this->post($this->controller(new MockLlmClient([Fixtures::llmRaw('pyme_chica.json')]), notifier: $roto), Fixtures::input('pyme_chica'));
        $this->assertSame(200, $r['status']);
        $this->assertSame(1, $this->leadCount());
        $this->assertStringContainsString('SMTP caído', implode(' ', $this->logs));
    }

    public function testRechazaMetodoTamanoYFormato(): void
    {
        $c = $this->controller(new MockLlmClient([Fixtures::llmRaw('pyme_chica.json')]));
        $this->assertSame(405, $c->handle('GET', 'application/json', '', '1.1.1.1')['status']);
        $this->assertSame(413, $c->handle('POST', 'application/json', str_repeat('x', 20000), '1.1.1.1')['status']);
        $this->assertSame(415, $c->handle('POST', 'text/plain', '{}', '1.1.1.1')['status']);
        $this->assertSame(400, $c->handle('POST', 'application/json', '{roto', '1.1.1.1')['status']);
        $this->assertSame(400, $c->handle('POST', 'application/json', '[1,2]', '1.1.1.1')['status']);
    }
}
