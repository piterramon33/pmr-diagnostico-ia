<?php

declare(strict_types=1);

namespace Pmr\Diagnostico\Tests;

use PHPUnit\Framework\TestCase;
use Pmr\Diagnostico\EventLog;

final class EventLogTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/eventos-' . bin2hex(random_bytes(6)) . '.log';
    }

    protected function tearDown(): void
    {
        foreach ([$this->file, $this->file . '.1'] as $f) {
            if (is_file($f)) {
                unlink($f);
            }
        }
    }

    public function testGuardaPasoYCamposQueFaltan(): void
    {
        $ok = (new EventLog($this->file))->record([
            'evento' => 'traba', 'visita' => 'abcd1234', 'v' => 9, 'paso' => 1, 'seg' => 12,
            'campos' => ['empleados', 'rubro'], 'captcha' => 'loading',
        ], 0);

        self::assertTrue($ok);
        self::assertSame([
            't' => '1970-01-01 00:00:00', 'visita' => 'abcd1234', 'evento' => 'traba', 'v' => 9, 'paso' => 1,
            'seg' => 12, 'campos' => ['rubro', 'empleados'], 'captcha' => 'loading',
        ], json_decode((string) file_get_contents($this->file), true));
    }

    public function testDescartaTodoLoQueNoEstaEnLasListas(): void
    {
        (new EventLog($this->file))->record([
            'evento' => 'envio', 'visita' => 'abcd1234', 'email' => 'ana@example.com', 'nombre' => 'Ana',
            'campos' => ['email', 'ana@example.com', ['x']], 'captcha' => 'ana', 'paso' => 'ana', 'seg' => -1,
        ], 0);

        $raw = (string) file_get_contents($this->file);
        self::assertStringNotContainsStringIgnoringCase('ana', $raw);
        self::assertSame(['t', 'visita', 'evento', 'campos'], array_keys(json_decode($raw, true)));
    }

    public function testRechazaEventosOVisitasInvalidos(): void
    {
        $log = new EventLog($this->file);
        self::assertFalse($log->record(['evento' => 'otro', 'visita' => 'abcd1234'], 0));
        self::assertFalse($log->record(['evento' => 'paso', 'visita' => "abcd1234\n"], 0));
        self::assertFalse($log->record(['evento' => ['paso'], 'visita' => 'abcd1234'], 0));
        self::assertFileDoesNotExist($this->file);
    }

    public function testRotaAlLlegarAlTope(): void
    {
        $log = new EventLog($this->file, 200);
        for ($i = 0; $i < 30; $i++) {
            $log->record(['evento' => 'paso', 'visita' => 'abcd1234', 'paso' => 2], 0);
        }
        clearstatcache();
        self::assertLessThan(400, filesize($this->file));
        self::assertLessThan(400, filesize($this->file . '.1'));
    }
}
