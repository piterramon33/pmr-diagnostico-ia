<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/**
 * Validación del formulario del lado del servidor.
 * Devuelve datos limpios (solo los campos conocidos) o la lista de errores por campo.
 */
final class InputValidator
{
    public const MAX_PROCESO = 400;

    /**
     * @param array<string, mixed> $in
     * @return array{ok: bool, errors: array<string, string>, data: array<string, mixed>}
     */
    public function validate(array $in): array
    {
        $errors = [];
        $data = [];

        foreach (['rubro', 'empleados', 'horas_perdidas', 'objetivo', 'presupuesto', 'canal_contacto'] as $field) {
            $value = $in[$field] ?? null;
            if (!is_string($value) || !in_array($value, Questions::optionKeys($field), true)) {
                $errors[$field] = 'Elegí una opción válida.';
                continue;
            }
            $data[$field] = $value;
        }

        // Rubro "otro": texto corto obligatorio.
        $data['rubro_otro'] = null;
        if (($data['rubro'] ?? null) === 'otro') {
            $otro = self::cleanText($in['rubro_otro'] ?? null, 60);
            if ($otro === null || mb_strlen($otro) < 2) {
                $errors['rubro_otro'] = 'Contanos el rubro (2 a 60 caracteres).';
            } else {
                $data['rubro_otro'] = $otro;
            }
        }

        // Herramientas: lista de opciones válidas, sin repetir; "ninguna" es excluyente.
        $tools = $in['herramientas'] ?? null;
        $valid = Questions::optionKeys('herramientas');
        if (!is_array($tools) || $tools === [] || count($tools) > count($valid)) {
            $errors['herramientas'] = 'Marcá al menos una opción.';
        } else {
            $clean = [];
            foreach ($tools as $t) {
                if (!is_string($t) || !in_array($t, $valid, true)) {
                    $errors['herramientas'] = 'Hay una opción no válida.';
                    break;
                }
                $clean[$t] = true;
            }
            $clean = array_keys($clean);
            if (!isset($errors['herramientas']) && in_array('ninguna', $clean, true) && count($clean) > 1) {
                $errors['herramientas'] = '"Ninguna herramienta digital" no se puede combinar con otras opciones.';
            }
            if (!isset($errors['herramientas'])) {
                $data['herramientas'] = $clean;
            }
        }

        $proceso = self::cleanText($in['proceso_repetitivo'] ?? null, self::MAX_PROCESO + 1);
        if ($proceso === null || mb_strlen($proceso) < 10 || mb_strlen($proceso) > self::MAX_PROCESO) {
            $errors['proceso_repetitivo'] = 'Describí el proceso en 10 a ' . self::MAX_PROCESO . ' caracteres.';
        } else {
            $data['proceso_repetitivo'] = $proceso;
        }

        // Datos de contacto (mínimos).
        $nombre = self::cleanText($in['nombre'] ?? null, 81);
        if ($nombre === null || mb_strlen($nombre) < 2 || mb_strlen($nombre) > 80) {
            $errors['nombre'] = 'Ingresá tu nombre (2 a 80 caracteres).';
        } else {
            $data['nombre'] = $nombre;
        }

        $email = is_string($in['email'] ?? null) ? trim($in['email']) : '';
        if ($email === '' || strlen($email) > 160 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Ingresá un email válido.';
        } else {
            $data['email'] = mb_strtolower($email);
        }

        $whatsapp = is_string($in['whatsapp'] ?? null) ? trim($in['whatsapp']) : '';
        $needsPhone = in_array($data['canal_contacto'] ?? null, ['whatsapp', 'llamada'], true);
        if ($whatsapp === '') {
            $data['whatsapp'] = null;
            if ($needsPhone) {
                $errors['whatsapp'] = 'Para ese canal necesitamos un número de teléfono.';
            }
        } elseif (!preg_match('/^\+?[0-9 ()\-]{8,20}$/', $whatsapp)) {
            $errors['whatsapp'] = 'Ingresá un número válido (solo dígitos, espacios, +, guiones).';
        } else {
            $data['whatsapp'] = $whatsapp;
        }

        $empresa = self::cleanText($in['empresa'] ?? null, 101);
        if ($empresa !== null && mb_strlen($empresa) > 100) {
            $errors['empresa'] = 'Máximo 100 caracteres.';
        } else {
            $data['empresa'] = $empresa;
        }

        // Consentimientos explícitos (Ley 25.326): ambos tienen que ser true literal.
        if (($in['consentimiento_datos'] ?? null) !== true) {
            $errors['consentimiento_datos'] = 'Necesitamos tu consentimiento para tratar los datos.';
        }
        if (($in['consentimiento_contacto'] ?? null) !== true) {
            $errors['consentimiento_contacto'] = 'Necesitamos tu autorización para contactarte.';
        }
        $data['consentimiento_datos'] = ($in['consentimiento_datos'] ?? null) === true;
        $data['consentimiento_contacto'] = ($in['consentimiento_contacto'] ?? null) === true;

        return ['ok' => $errors === [], 'errors' => $errors, 'data' => $errors === [] ? $data : []];
    }

    /**
     * Limpia texto libre: quita caracteres de control y etiquetas, colapsa espacios
     * y corta en $max caracteres. Devuelve null si queda vacío o no es string.
     */
    public static function cleanText(mixed $value, int $max): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        if (!mb_check_encoding($value, 'UTF-8')) {
            return null;
        }
        $value = strip_tags($value);
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        return mb_substr($value, 0, $max);
    }
}
