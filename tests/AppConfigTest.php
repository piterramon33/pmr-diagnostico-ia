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
