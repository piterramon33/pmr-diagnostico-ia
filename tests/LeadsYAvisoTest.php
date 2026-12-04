<?php

declare(strict_types=1);

namespace Pmr\Diagnostico\Tests;

use PHPUnit\Framework\TestCase;
use Pmr\Diagnostico\InputValidator;
use Pmr\Diagnostico\LeadRepository;
use Pmr\Diagnostico\SmtpNotifier;

final class LeadsYAvisoTest extends TestCase
{
    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec((string) file_get_contents(dirname(__DIR__) . '/database/schema.sqlite.sql'));
    }

    /** @return array<string, mixed> */
    private function lead(string $caso = 'pyme_mediana'): array
    {
        return (new InputValidator())->validate(Fixtures::input($caso))['data'];
    }

    public function testNoGuardaSinConsentimientoAunqueSeLlameDirecto(): void
    {
        $data = $this->lead();
        $data['consentimiento_contacto'] = false;
        $this->expectException(\LogicException::class);
        (new LeadRepository($this->pdo))->save($data, Fixtures::llm('pyme_mediana'), 'mock', str_repeat('a', 64), 'v1', str_repeat('b', 64));
    }

    public function testElTokenDelPdfVence(): void
    {
        $repo = new LeadRepository($this->pdo);
        $repo->save($this->lead(), Fixtures::llm('pyme_mediana'), 'mock', str_repeat('a', 64), 'v1', LeadRepository::hashToken('tok'));
        $this->assertNotNull($repo->findByTokenHash(LeadRepository::hashToken('tok'), 30));
        $this->assertNull($repo->findByTokenHash(LeadRepository::hashToken('otro'), 30));

        $this->pdo->exec("UPDATE leads SET created_at = '2020-01-01 00:00:00'");
        $this->assertNull($repo->findByTokenHash(LeadRepository::hashToken('tok'), 30));
    }

    public function testElEmailDeAvisoTieneLosDatosClaveEnTextoPlano(): void
    {
        $body = SmtpNotifier::body(7, $this->lead(), Fixtures::llm('pyme_mediana'));
        foreach (['Lead #7', 'Martín Ejemplo', 'martin@example.com', 'Metalúrgica Demo S.A.', 'Videollamada', '51 a 200', 'USD 1.500 a 5.000', 'En desarrollo', 'Piloto de lectura de órdenes en PDF'] as $txt) {
            $this->assertStringContainsString($txt, $body);
        }
        $this->assertStringNotContainsString('<', $body);
    }
}
