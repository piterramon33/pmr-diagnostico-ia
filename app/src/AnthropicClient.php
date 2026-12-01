<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;

/**
 * Cliente real de Claude con el SDK oficial (anthropic-ai/sdk).
 *
 * - La clave se pasa desde config/config.php (fuera de public_html); no se lee del entorno.
 * - El timeout lo aplica el cliente HTTP (Guzzle): el SDK no lo hace por su cuenta.
 * - Sin reintentos automáticos del SDK: DiagnosisService decide cuándo reintentar.
 * - Salida estructurada con output_config.format = json_schema.
 */
final class AnthropicClient implements LlmClient
{
    private Client $client;

    public function __construct(
        string $apiKey,
        private string $model,
        int $timeoutSeconds = 20,
        private int $maxTokens = 8000,
        private string $effort = 'low',
        ?ClientInterface $http = null,
    ) {
        if ($apiKey === '') {
            throw new \RuntimeException('Falta llm.api_key en config/config.php.');
        }
        $factory = new HttpFactory();
        $this->client = new Client(
            apiKey: $apiKey,
            requestOptions: [
                'timeout'        => (float) $timeoutSeconds,
                'maxRetries'     => 0,
                'transporter'    => $http ?? new GuzzleClient([
                    'timeout'         => $timeoutSeconds,
                    'connect_timeout' => min(5, $timeoutSeconds),
                    'http_errors'     => false,
                ]),
                'uriFactory'     => $factory,
                'streamFactory'  => $factory,
                'requestFactory' => $factory,
            ],
            openTelemetry: false,
        );
    }

    public function complete(string $system, string $user, array $jsonSchema): string
    {
        try {
            $message = $this->client->messages->create(
                model: $this->model,
                maxTokens: $this->maxTokens,
                system: $system,
                messages: [['role' => 'user', 'content' => $user]],
                outputConfig: [
                    'effort' => $this->effort,
                    'format' => ['type' => 'json_schema', 'schema' => $jsonSchema],
                ],
            );
        } catch (AnthropicException $e) {
            // Incluye timeout, conexión, 4xx/5xx. No se muestra al usuario: va al log.
            throw new LlmException(get_class($e) . ': ' . $e->getMessage(), 0, $e);
        } catch (ClientExceptionInterface $e) {
            throw new LlmException('HTTP: ' . $e->getMessage(), 0, $e);
        }

        if ($message->stopReason === 'refusal') {
            throw new LlmException('El modelo rechazó la solicitud (refusal).');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new LlmException('Respuesta cortada por max_tokens.');
        }

        foreach ($message->content as $block) {
            if (($block->type ?? null) === 'text') {
                return (string) $block->text;
            }
        }
        throw new LlmException('La respuesta no tiene bloque de texto.');
    }

    public function modelName(): string
    {
        return $this->model;
    }
}
