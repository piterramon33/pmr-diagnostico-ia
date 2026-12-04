<?php

declare(strict_types=1);

namespace Pmr\Diagnostico\Tests;

use PHPUnit\Framework\TestCase;
use Pmr\Diagnostico\App;

final class AppConfigTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function config(): array
    {
        $c = require dirname(__DIR__) . '/config/config.example.php';
        $c['app']['ip_salt'] = 'una-sal-de-prueba-suficientemente-larga-123456';
        return $c;
    }

    public function testElMockNoSePermiteEnProduccion(): void
    {
        $c = self::config();
        $c['llm']['provider'] = 'mock';
        $this->expectException(\RuntimeException::class);
        new App($c, dirname(__DIR__));
    }

    public function testLaSalDeEjemploNoSePermiteEnProduccion(): void
    {
        $c = require dirname(__DIR__) . '/config/config.example.php';
        $this->expectException(\RuntimeException::class);
        new App($c, dirname(__DIR__));
    }

    public function testElEsquemaSeParteEnDosCreateTable(): void
    {
        $stmts = App::schemaStatements((string) file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
        $this->assertCount(2, $stmts);
        $this->assertStringStartsWith('CREATE TABLE IF NOT EXISTS leads', $stmts[0]);
        $this->assertStringStartsWith('CREATE TABLE IF NOT EXISTS rate_limits', $stmts[1]);
        $this->assertStringContainsString('pdf_token_hash', $stmts[0]);
    }

    public function testLaConfigPublicaNoExponeSecretos(): void
    {
        $c = self::config();
        $c['llm']['api_key'] = 'sk-secreta';
        $c['turnstile']['secret_key'] = 'turnstile-secreto';
        $c['mail']['password'] = 'smtp-secreto';
        $json = json_encode((new App($c, dirname(__DIR__)))->publicConfig());
        foreach (['sk-secreta', 'turnstile-secreto', 'smtp-secreto', 'una-sal-de-prueba'] as $secreto) {
            $this->assertStringNotContainsString($secreto, $json);
        }
    }
}
