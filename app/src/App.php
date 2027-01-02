<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/**
 * Arma los objetos a partir de config/config.php. Un solo lugar con las decisiones de entorno:
 * - El mock del LLM solo se permite con app.env = development.
 * - La IP sale de REMOTE_ADDR (no se confía en cabeceras reenviadas, salvo CF-Connecting-IP
 *   si se activa explícitamente porque el sitio está detrás de Cloudflare).
 */
final class App
{
    private ?\PDO $pdo = null;

    /** @param array<string, mixed> $config */
    public function __construct(private array $config, private string $rootDir)
    {
        if (($config['llm']['provider'] ?? '') === 'mock' && $this->env() !== 'development') {
            throw new \RuntimeException('llm.provider = mock no está permitido fuera de app.env = development.');
        }
        if ($this->env() === 'production' && str_starts_with((string) ($config['app']['ip_salt'] ?? ''), 'CAMBIAR')) {
            throw new \RuntimeException('Configurá app.ip_salt antes de usar el sitio en producción.');
        }
    }

    public static function fromRoot(string $rootDir): self
    {
        $file = $rootDir . '/config/config.php';
        if (!is_file($file)) {
            throw new \RuntimeException('Falta config/config.php (copiá config/config.example.php).');
        }
        $config = require $file;
        if (!is_array($config)) {
            throw new \RuntimeException('config/config.php tiene que devolver un array.');
        }
        return new self($config, $rootDir);
    }

    public function env(): string
    {
        return (string) ($this->config['app']['env'] ?? 'production');
    }

    /** @return array<string, mixed> */
    public function config(string $section): array
    {
        return (array) ($this->config[$section] ?? []);
    }

    public function pdo(): \PDO
    {
        if ($this->pdo === null) {
            $db = $this->config('db');
            $dsn = $this->dsn((string) ($db['dsn'] ?? ''));
            $this->pdo = new \PDO($dsn, (string) ($db['user'] ?? ''), (string) ($db['password'] ?? ''), [
                \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES   => false,
                \PDO::ATTR_TIMEOUT            => 5,
            ]);
            $this->ensureSchema($this->pdo);
        }
        return $this->pdo;
    }

    /**
     * db.dsn = 'sqlite' es un atajo: base SQLite en storage/diagnostico.sqlite (fuera de public_html).
     * Para un dsn sqlite:<archivo> se crea la carpeta si no existe.
     */
    public function dsn(string $dsn): string
    {
        if ($dsn === 'sqlite') {
            $dsn = 'sqlite:' . $this->rootDir . '/storage/diagnostico.sqlite';
        }
        if (str_starts_with($dsn, 'sqlite:') && $dsn !== 'sqlite::memory:') {
            $dir = dirname(substr($dsn, strlen('sqlite:')));
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
        }
        return $dsn;
    }

    /**
     * Crea las tablas si no existen, así no hace falta importar el esquema a mano.
     * - MySQL: database/schema.sql, una sola vez (deja una marca en storage/).
     * - SQLite: database/schema.sqlite.sql en cada conexión (CREATE TABLE IF NOT EXISTS es barato
     *   y así se recupera si alguien borra el archivo de la base).
     */
    private function ensureSchema(\PDO $pdo): void
    {
        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $file = match ($driver) {
            'mysql'  => '/database/schema.sql',
            'sqlite' => '/database/schema.sqlite.sql',
            default  => null,
        };
        if ($file === null) {
            return;
        }
        $flag = $this->rootDir . '/storage/.schema-ok-mysql';
        if ($driver === 'mysql' && is_file($flag)) {
            return;
        }
        $sql = @file_get_contents($this->rootDir . $file);
        if ($sql === false) {
            throw new \RuntimeException("No se encontró el esquema $file");
        }
        foreach (self::schemaStatements($sql) as $statement) {
            $pdo->exec($statement);
        }
        if ($driver === 'mysql') {
            if (!is_dir(dirname($flag))) {
                @mkdir(dirname($flag), 0775, true);
            }
            @file_put_contents($flag, date('c'));
        }
    }

    /** @return list<string> sentencias SQL sin comentarios de línea completa */
    public static function schemaStatements(string $sql): array
    {
        $sql = (string) preg_replace('/^\s*--.*$/m', '', $sql);
        return array_values(array_filter(array_map('trim', explode(';', $sql)), fn (string $s) => $s !== ''));
    }

    public function llm(): LlmClient
    {
        $llm = $this->config('llm');
        if (($llm['provider'] ?? '') === 'mock') {
            return MockLlmClient::fromFile($this->rootDir . '/app/dev/mock-diagnostico.json');
        }
        return new AnthropicClient(
            (string) $llm['api_key'],
            (string) ($llm['model'] ?? 'claude-haiku-5-5'),
            (int) ($llm['timeout_seconds'] ?? 20),
            (int) ($llm['max_tokens'] ?? 8000),
            (string) ($llm['effort'] ?? 'low'),
        );
    }

    public function notifier(): Notifier
    {
        $mail = $this->config('mail');
        if (empty($mail['enabled']) || empty($mail['notify_to'])) {
            return new NullNotifier();
        }
        return new SmtpNotifier($mail, (string) ($this->config['app']['base_url'] ?? ''));
    }

    public function controller(): DiagnosticoController
    {
        $app = $this->config('app');
        $rl = $this->config('rate_limit');
        $ts = $this->config('turnstile');
        $llm = $this->llm();

        return new DiagnosticoController(
            new RateLimiter($this->pdo(), (int) ($rl['per_hour'] ?? 5), (int) ($rl['per_day'] ?? 20)),
            new Turnstile((string) ($ts['secret_key'] ?? ''), (int) ($ts['timeout_seconds'] ?? 5)),
            new InputValidator(),
            new DiagnosisService($llm, (int) ($this->config['llm']['schema_retries'] ?? 1)),
            new LeadRepository($this->pdo()),
            $this->notifier(),
            (string) $app['ip_salt'],
            (string) ($app['consent_version'] ?? ''),
            $this->bookingUrl(),
            (int) ($app['max_body_bytes'] ?? 16384),
            $llm->modelName(),
            null,
            $this->unverifiedGate(),
        );
    }

    /** Envíos sin captcha cuando Turnstile no carga. Con rate_limit.unverified_per_day = 0 se desactiva. */
    private function unverifiedGate(): ?UnverifiedGate
    {
        if (!$this->allowsUnverified()) {
            return null;
        }
        $rl = $this->config('rate_limit');
        $perIp = (int) ($rl['unverified_per_ip'] ?? 2);
        $total = $this->unverifiedPerDay();
        return new UnverifiedGate(
            new RateLimiter($this->pdo(), $perIp, $perIp),
            new RateLimiter($this->pdo(), $total, $total),
            (string) $this->config['app']['ip_salt'],
        );
    }

    private function unverifiedPerDay(): int
    {
        return (int) ($this->config('rate_limit')['unverified_per_day'] ?? 20);
    }

    private function allowsUnverified(): bool
    {
        return $this->unverifiedPerDay() > 0;
    }

    public function eventLog(): EventLog
    {
        return new EventLog($this->rootDir . '/storage/eventos.log');
    }

    public function pdfRenderer(): PdfRenderer
    {
        return new PdfRenderer($this->config('brand'), $this->bookingUrl(), $this->rootDir . '/storage');
    }

    /**
     * Link del botón "Agendar una reunión". Si app.booking_url no es un http(s) válido
     * (por ejemplo, sigue el valor de ejemplo), usa brand.website; si tampoco, devuelve ''
     * y el frontend oculta el botón. Así nunca se muestra un link roto.
     */
    public function bookingUrl(): string
    {
        $booking = trim((string) ($this->config['app']['booking_url'] ?? ''));
        if (self::isHttpUrl($booking)) {
            return $booking;
        }
        // Sin link de agenda: el botón abre un email a la casilla de contacto para coordinar.
        $email = trim((string) ($this->config['brand']['contact_email'] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'mailto:' . $email . '?subject=' . rawurlencode('Reunión por el diagnóstico de IA');
        }
        $website = trim((string) ($this->config['brand']['website'] ?? ''));
        return self::isHttpUrl($website) ? $website : '';
    }

    private static function isHttpUrl(string $url): bool
    {
        return (bool) preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    public function clientIp(): string
    {
        if (!empty($this->config['app']['trust_cf_connecting_ip']) && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $ip = (string) $_SERVER['HTTP_CF_CONNECTING_IP'];
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    /** Datos públicos que necesita el frontend (sin secretos). */
    /** @return array<string, mixed> */
    public function publicConfig(): array
    {
        return [
            'questions'         => Questions::all(),
            'turnstile_site_key' => (string) ($this->config['turnstile']['site_key'] ?? ''),
            // Marca de tiempo firmada (no expone la sal) y permiso para enviar si Turnstile no carga.
            'inicio'            => UnverifiedGate::issueStart((string) ($this->config['app']['ip_salt'] ?? ''), time()),
            'permite_sin_verificar' => $this->allowsUnverified(),
            'booking_url'       => $this->bookingUrl(),
            'consent_version'  => (string) ($this->config['app']['consent_version'] ?? ''),
            'brand'             => [
                'name'          => (string) ($this->config['brand']['name'] ?? 'PMR-Studio'),
                'contact_email' => (string) ($this->config['brand']['contact_email'] ?? ''),
                'website'       => (string) ($this->config['brand']['website'] ?? ''),
            ],
        ];
    }

    /** @param array<string, mixed> $body */
    public static function sendJson(int $status, array $body): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
