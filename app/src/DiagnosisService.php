<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/**
 * Pide el diagnóstico al LLM y lo valida contra el esquema.
 * - Si la respuesta no es JSON válido o no cumple el esquema, reintenta (schemaRetries veces)
 *   avisándole al modelo qué falló.
 * - Si el proveedor falla (timeout, red, HTTP, rechazo), no reintenta: devuelve error para que
 *   el usuario pruebe de nuevo.
 * Nunca devuelve una respuesta rota: o un diagnóstico válido, o DiagnosisFailed.
 */
final class DiagnosisService
{
    public const AVISO_FIJO = 'Diagnóstico preliminar generado automáticamente a partir de las respuestas del formulario. '
        . 'Las cifras son estimaciones orientativas y no constituyen compromisos de ahorro ni de resultados. '
        . 'Para un análisis completo, agendá una reunión con PMR-Studio.';

    private DiagnosisSchema $schema;

    public function __construct(private LlmClient $llm, private int $schemaRetries = 1)
    {
        $this->schema = new DiagnosisSchema();
    }

    /**
     * @param array<string, mixed> $answers datos limpios de InputValidator
     * @return array<string, mixed> diagnóstico válido
     * @throws DiagnosisFailed
     */
    public function diagnose(array $answers): array
    {
        $system = Prompt4D::system();
        $user = Prompt4D::user($answers);
        $schema = self::apiSchema(DiagnosisSchema::jsonSchema());
        $errors = [];

        for ($attempt = 0; $attempt <= $this->schemaRetries; $attempt++) {
            $prompt = $attempt === 0 ? $user : $user . Prompt4D::retryNote($errors);
            try {
                $raw = $this->llm->complete($system, $prompt, $schema);
            } catch (LlmException $e) {
                throw new DiagnosisFailed(DiagnosisFailed::LLM_UNAVAILABLE, [$e->getMessage()], $e);
            }

            $data = self::parseJson($raw);
            if ($data === null) {
                $errors = ['la respuesta no es un JSON válido'];
                continue;
            }
            $errors = $this->schema->validate($data);
            if ($errors === []) {
                return $data;
            }
        }

        throw new DiagnosisFailed(DiagnosisFailed::INVALID_OUTPUT, $errors);
    }

    /** Extrae el objeto JSON de la respuesta (tolera ```json ... ``` alrededor). */
    public static function parseJson(string $raw): ?array
    {
        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');
        if ($start === false || $end === false || $end <= $start) {
            return null;
        }
        try {
            $data = json_decode(substr($raw, $start, $end - $start + 1), true, 12, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        return is_array($data) ? $data : null;
    }

    /**
     * La salida estructurada de la API no acepta minLength/maxLength ni límites de arrays:
     * se quitan del esquema que se envía y se validan acá con DiagnosisSchema.
     *
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    public static function apiSchema(array $schema): array
    {
        unset($schema['minLength'], $schema['maxLength'], $schema['minItems'], $schema['maxItems']);
        foreach ($schema as $k => $v) {
            if (is_array($v)) {
                $schema[$k] = self::apiSchema($v);
            }
        }
        return $schema;
    }
}
