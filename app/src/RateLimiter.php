<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/**
 * Límite de intentos por IP (guardada como hash, nunca en claro).
 * Cuenta cada intento ANTES de llamar al captcha y al modelo.
 * Tabla: rate_limits(ip_hash CHAR(64), created_at INT unix).
 */
final class RateLimiter
{
    /** @var \Closure(): int */
    private \Closure $clock;

    public function __construct(private \PDO $pdo, private int $perHour, private int $perDay, ?\Closure $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /** Registra el intento y devuelve true si está dentro del límite. */
    public function hit(string $ipHash): bool
    {
        $now = ($this->clock)();

        // Primero se anota y después se cuenta: así varios pedidos simultáneos no superan el tope.
        $this->pdo->prepare('INSERT INTO rate_limits (ip_hash, created_at) VALUES (:ip, :t)')
            ->execute([':ip' => $ipHash, ':t' => $now]);
        $id = $this->pdo->lastInsertId();

        $count = $this->pdo->prepare('SELECT
                SUM(CASE WHEN created_at > :hour THEN 1 ELSE 0 END) AS h,
                COUNT(*) AS d
            FROM rate_limits WHERE ip_hash = :ip AND created_at > :day');
        $count->execute([':ip' => $ipHash, ':hour' => $now - 3600, ':day' => $now - 86400]);
        $row = $count->fetch(\PDO::FETCH_ASSOC) ?: ['h' => 0, 'd' => 0];
        $count->closeCursor();

        if ((int) $row['h'] > $this->perHour || (int) $row['d'] > $this->perDay) {
            // Los rechazados no cuentan: insistir no alarga el bloqueo.
            $this->pdo->prepare('DELETE FROM rate_limits WHERE id = :id')->execute([':id' => $id]);
            return false;
        }

        // Limpieza ocasional de registros viejos.
        if (random_int(1, 50) === 1) {
            $this->pdo->prepare('DELETE FROM rate_limits WHERE created_at < :old')
                ->execute([':old' => $now - 2 * 86400]);
        }
        return true;
    }

    public static function hashIp(string $ip, string $salt): string
    {
        return hash_hmac('sha256', $ip, $salt);
    }
}
