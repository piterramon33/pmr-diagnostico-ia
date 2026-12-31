<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/**
 * Controles para los envíos SIN captcha (Turnstile no cargó en el navegador del visitante).
 * Reemplazan al captcha con protecciones más débiles pero acotadas:
 *   - campo trampa que una persona no ve;
 *   - tiempo mínimo desde que se abrió el formulario, con marca de tiempo firmada por el servidor;
 *   - tope diario por IP y tope diario para todo el sitio (limita el gasto en el modelo).
 */
final class UnverifiedGate
{
    /** Campo trampa: tiene que llegar vacío. */
    public const TRAP_FIELD = 'detalle_extra';
    public const MIN_SECONDS = 15;
    public const MAX_SECONDS = 86400;

    /** @var \Closure(): int */
    private \Closure $clock;

    public function __construct(
        private RateLimiter $perIp,
        private RateLimiter $global,
        private string $salt,
        ?\Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /** Marca de tiempo firmada que el formulario recibe al abrirse y devuelve al enviarse. */
    public static function issueStart(string $salt, int $now): string
    {
        return $now . '.' . self::sign($salt, (string) $now);
    }

    /** @param array<string, mixed> $input */
    public function looksHuman(array $input): bool
    {
        if (($input[self::TRAP_FIELD] ?? '') !== '') {
            return false;
        }
        $start = $input['inicio'] ?? null;
        if (!is_string($start) || !preg_match('/^(\d{1,12})\.([a-f0-9]{64})$/D', $start, $m)) {
            return false;
        }
        if (!hash_equals(self::sign($this->salt, $m[1]), $m[2])) {
            return false;
        }
        $age = ($this->clock)() - (int) $m[1];
        return $age >= self::MIN_SECONDS && $age <= self::MAX_SECONDS;
    }

    /** Consume un lugar del cupo. Primero el de la IP, así una sola IP no agota el del sitio. */
    public function takeQuota(string $remoteIp): bool
    {
        return $this->perIp->hit(RateLimiter::hashIp('sin-verificar|' . $remoteIp, $this->salt))
            && $this->global->hit(RateLimiter::hashIp('sin-verificar|total', $this->salt));
    }

    private static function sign(string $salt, string $value): string
    {
        return hash_hmac('sha256', 'inicio|' . $value, $salt);
    }
}
