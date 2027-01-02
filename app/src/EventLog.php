<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/**
 * Registro técnico y anónimo de dónde se frena el formulario (una línea JSON por evento).
 * Solo guarda valores de listas cerradas: nunca respuestas, datos de contacto, IP ni navegador.
 * El archivo se rota al llegar al tope, así que nadie puede llenar el disco.
 */
final class EventLog
{
    private const EVENTS = [
        'abre', 'form_ok', 'form_reintento', 'form_error', 'paso', 'traba', 'espera',
        'envio', 'resultado', 'rechazo', 'sin_conexion', 'error_js',
    ];
    private const FIELDS = [
        'rubro', 'rubro_otro', 'empleados', 'herramientas', 'proceso_repetitivo', 'horas_perdidas', 'objetivo',
        'presupuesto', 'canal_contacto', 'nombre', 'email', 'whatsapp', 'empresa', 'consentimiento_datos',
        'consentimiento_contacto', 'captcha',
    ];
    private const CAPTCHA = ['loading', 'slow', 'error', 'ready', 'ok'];

    public function __construct(private string $file, private int $maxBytes = 512000)
    {
    }

    /** @param array<mixed> $input */
    public function record(array $input, int $now): bool
    {
        $line = self::clean($input);
        if ($line === null) {
            return false;
        }
        if (is_file($this->file) && filesize($this->file) >= $this->maxBytes) {
            @rename($this->file, $this->file . '.1');
        }
        $json = json_encode(['t' => gmdate('Y-m-d H:i:s', $now)] + $line, JSON_UNESCAPED_SLASHES);
        return @file_put_contents($this->file, $json . "\n", FILE_APPEND | LOCK_EX) !== false;
    }

    /**
     * @param array<mixed> $input
     * @return array<string, mixed>|null
     */
    private static function clean(array $input): ?array
    {
        $event = $input['evento'] ?? null;
        $visit = $input['visita'] ?? null;
        if (!in_array($event, self::EVENTS, true) || !is_string($visit) || !preg_match('/^[a-z0-9]{8}$/D', $visit)) {
            return null;
        }
        $out = ['visita' => $visit, 'evento' => $event];
        foreach (['v' => 9999, 'paso' => 4, 'seg' => 86400, 'linea' => 99999, 'estado' => 599] as $key => $max) {
            if (is_int($input[$key] ?? null) && $input[$key] >= 0 && $input[$key] <= $max) {
                $out[$key] = $input[$key];
            }
        }
        if (is_array($input['campos'] ?? null)) {
            $sent = array_filter($input['campos'], 'is_string');
            $out['campos'] = array_values(array_intersect(self::FIELDS, $sent));
        }
        if (in_array($input['captcha'] ?? null, self::CAPTCHA, true)) {
            $out['captcha'] = $input['captcha'];
        }
        return $out;
    }
}
