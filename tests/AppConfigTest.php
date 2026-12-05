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

    public function testConDsnSqliteCreaLaCarpetaYLasTablasSolas(): void
    {
        $root = sys_get_temp_dir() . '/pmr-app-' . bin2hex(random_bytes(4));
        mkdir($root . '/database', 0777, true);
        copy(dirname(__DIR__) . '/database/schema.sqlite.sql', $root . '/database/schema.sqlite.sql');
        $c = self::config();
        $c['db'] = ['dsn' => 'sqlite', 'user' => '', 'password' => ''];

        $pdo = (new App($c, $root))->pdo();

        $this->assertFileExists($root . '/storage/diagnostico.sqlite');
        $tablas = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertContains('leads', $tablas);
        $this->assertContains('rate_limits', $tablas);

        // Una segunda conexión sobre el mismo archivo no falla (IF NOT EXISTS).
        (new App($c, $root))->pdo();
    }

    public function testElLinkDeAgendaNuncaQuedaRoto(): void
    {
        $c = self::config();
        $c['app']['booking_url'] = 'COMPLETAR_link_para_agendar';
        $c['brand']['website'] = 'https://pmrstudio.site';
        $c['brand']['contact_email'] = '';
        $this->assertSame('https://pmrstudio.site', (new App($c, dirname(__DIR__)))->bookingUrl());

        // Sin link de agenda pero con email de contacto: el botón abre un email.
        $c['brand']['contact_email'] = 'hola@example.com';
        $this->assertSame('mailto:hola@example.com?subject=Reuni%C3%B3n%20por%20el%20diagn%C3%B3stico%20de%20IA', (new App($c, dirname(__DIR__)))->bookingUrl());
        $c['brand']['contact_email'] = '';

        $c['app']['booking_url'] = 'https://calendly.com/pmr/30min';
        $this->assertSame('https://calendly.com/pmr/30min', (new App($c, dirname(__DIR__)))->bookingUrl());

        $c['app']['booking_url'] = 'javascript:alert(1)';
        $c['brand']['website'] = '';
        $this->assertSame('', (new App($c, dirname(__DIR__)))->bookingUrl());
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
