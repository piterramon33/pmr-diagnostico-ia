<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/**
 * POST /api/diagnostico.php
 *
 * Orden de controles (los baratos primero, el modelo al final):
 *   1. método, tamaño y tipo de contenido
 *   2. límite de intentos por IP (se cuenta antes de cualquier llamada externa)
 *   3. captcha Turnstile. Si no cargó en el navegador (sin_verificar), pasa por UnverifiedGate:
 *      campo trampa, tiempo mínimo y topes diarios. Un token presente pero inválido se rechaza siempre.
 *   4. validación del formulario y consentimiento
 *   5. LLM + validación contra el esquema
 *   6. guardar lead (solo con consentimiento) y avisar por email (si falla, no rompe la respuesta)
 */
final class DiagnosticoController
{
    public const MSG_RETRY = 'No pudimos generar el diagnóstico en este momento. Probá de nuevo en unos minutos.';

    /** @param callable(string): void|null $log */
    public function __construct(
        private RateLimiter $limiter,
        private Turnstile $turnstile,
        private InputValidator $validator,
        private DiagnosisService $diagnosis,
        private LeadRepository $leads,
        private Notifier $notifier,
        private string $ipSalt,
        private string $consentVersion,
        private string $bookingUrl,
        private int $maxBodyBytes = 16384,
        private string $modelName = '',
        private mixed $log = null,
        private ?UnverifiedGate $unverified = null,
    ) {
    }

    /** @return array{status: int, body: array<string, mixed>} */
    public function handle(string $method, string $contentType, string $body, string $remoteIp): array
    {
        if ($method !== 'POST') {
            return self::error(405, 'method', 'Método no permitido.');
        }
        if (strlen($body) > $this->maxBodyBytes) {
            return self::error(413, 'too_large', 'La solicitud es demasiado grande.');
        }
        if (stripos($contentType, 'application/json') !== 0) {
            return self::error(415, 'content_type', 'Formato no soportado.');
        }
        try {
            $input = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return self::error(400, 'bad_json', 'Solicitud inválida.');
        }
        if (!is_array($input) || array_is_list($input)) {
            return self::error(400, 'bad_json', 'Solicitud inválida.');
        }

        $ipHash = RateLimiter::hashIp($remoteIp, $this->ipSalt);
        if (!$this->limiter->hit($ipHash)) {
            return self::error(429, 'rate_limited', 'Hiciste varios intentos seguidos. Probá de nuevo en una hora.');
        }

        $token = $input['turnstile_token'] ?? '';
        $sinVerificar = $this->unverified !== null && $token === '' && ($input['sin_verificar'] ?? false) === true;
        $pasa = $sinVerificar ? $this->unverified->looksHuman($input) : $this->turnstile->verify($token, $remoteIp);
        if (!$pasa) {
            return self::error(403, 'captcha', 'No pudimos verificar el captcha. Recargá la página y probá de nuevo.');
        }

        $v = $this->validator->validate($input);
        if (!$v['ok']) {
            return ['status' => 422, 'body' => [
                'ok' => false, 'error' => 'validation',
                'message' => 'Revisá los campos marcados.', 'fields' => $v['errors'],
            ]];
        }
        $data = $v['data'];

        // Después de validar, así un error de tipeo no gasta el cupo.
        if ($sinVerificar && !$this->unverified->takeQuota($remoteIp)) {
            return self::error(429, 'unverified_limit', 'Por hoy no podemos recibir más envíos sin la verificación anti-spam. Tocá Reintentar para completarla, o probá de nuevo mañana.');
        }

        try {
            $diag = $this->diagnosis->diagnose($data);
        } catch (DiagnosisFailed $e) {
            $this->log('diagnóstico fallido: ' . $e->getMessage());
            return self::error(503, 'retry', self::MSG_RETRY);
        }

        $token = bin2hex(random_bytes(16));
        try {
            $leadId = $this->leads->save($data, $diag, $this->modelName, $ipHash, $this->consentVersion, LeadRepository::hashToken($token));
        } catch (\Throwable $e) {
            $this->log('no se pudo guardar el lead: ' . $e->getMessage());
            return self::error(500, 'retry', self::MSG_RETRY);
        }

        if ($sinVerificar) {
            // La marca va solo en el email: esta línea la conserva si el aviso falla.
            $this->log("lead $leadId guardado sin verificación anti-spam");
        }

        try {
            $this->notifier->notifyNewLead($leadId, $data + ['sin_verificar' => $sinVerificar], $diag);
        } catch (\Throwable $e) {
            $this->log("aviso por email fallido (lead $leadId): " . $e->getMessage());
        }

        return ['status' => 200, 'body' => [
            'ok'          => true,
            'diagnostico' => $diag,
            'aviso_fijo'  => DiagnosisService::AVISO_FIJO,
            'pdf_url'     => 'api/pdf.php?t=' . $token,
            'booking_url' => $this->bookingUrl,
        ]];
    }

    /** @return array{status: int, body: array<string, mixed>} */
    private static function error(int $status, string $code, string $message): array
    {
        return ['status' => $status, 'body' => ['ok' => false, 'error' => $code, 'message' => $message]];
    }

    private function log(string $msg): void
    {
        if (is_callable($this->log)) {
            ($this->log)($msg);
        } else {
            error_log('[diagnostico-ia] ' . $msg);
        }
    }
}
