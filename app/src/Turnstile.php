<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/**
 * Verificación de Cloudflare Turnstile del lado del servidor (siteverify).
 * Si Cloudflare no responde a tiempo, se rechaza (fail closed).
 *
 * Claves de prueba (docs de Cloudflare, "Testing"):
 *   site 1x00000000000000000000AA + secret 1x0000000000000000000000000000000AA = siempre pasa
 *   secret 2x0000000000000000000000000000000AA = siempre falla
 */
final class Turnstile
{
    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** @var callable(string, array<string, string>, int): ?string */
    private $post;

    /** @param null|callable(string, array<string, string>, int): ?string $post para tests */
    public function __construct(private string $secret, private int $timeoutSeconds = 5, ?callable $post = null)
    {
        $this->post = $post ?? [self::class, 'curlPost'];
    }

    public function verify(mixed $token, string $remoteIp): bool
    {
        if (!is_string($token) || $token === '' || strlen($token) > 2048 || $this->secret === '') {
            return false;
        }
        $body = ($this->post)(self::VERIFY_URL, [
            'secret'   => $this->secret,
            'response' => $token,
            'remoteip' => $remoteIp,
        ], $this->timeoutSeconds);

        if ($body === null) {
            return false;
        }
        $data = json_decode($body, true);
        return is_array($data) && ($data['success'] ?? false) === true;
    }

    /** @param array<string, string> $fields */
    public static function curlPost(string $url, array $fields, int $timeout): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($fields),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return (is_string($body) && $status === 200) ? $body : null;
    }
}
