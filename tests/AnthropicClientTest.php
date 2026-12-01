<?php

declare(strict_types=1);

namespace Pmr\Diagnostico\Tests;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Pmr\Diagnostico\AnthropicClient;
use Pmr\Diagnostico\DiagnosisSchema;
use Pmr\Diagnostico\DiagnosisService;
use Pmr\Diagnostico\LlmException;

/**
 * El cliente real con respuestas HTTP simuladas (Guzzle MockHandler): no sale a la red
 * ni gasta tokens. Verifica el pedido que arma y cómo traduce los errores.
 */
final class AnthropicClientTest extends TestCase
{
    /** @var list<array{request: \Psr\Http\Message\RequestInterface}> */
    private array $history = [];

    /** @param list<mixed> $queue */
    private function client(array $queue): AnthropicClient
    {
        $stack = HandlerStack::create(new MockHandler($queue));
        $stack->push(Middleware::history($this->history));
        return new AnthropicClient('sk-test-falsa', 'claude-haiku-5-5', 20, 8000, 'low', new GuzzleClient(['handler' => $stack, 'http_errors' => false]));
    }

    private static function apiResponse(string $text, string $stop = 'end_turn'): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5',
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => $stop, 'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
        ]));
    }

    public function testArmaElPedidoConSalidaEstructuradaYDevuelveElTexto(): void
    {
        $json = Fixtures::llmRaw('pyme_chica.json');
        $schema = DiagnosisService::apiSchema(DiagnosisSchema::jsonSchema());
        $text = $this->client([self::apiResponse($json)])->complete('sistema', 'usuario', $schema);

        $this->assertSame($json, $text);
        $this->assertCount(1, $this->history);
        $req = $this->history[0]['request'];
        $this->assertStringEndsWith('/v1/messages', (string) $req->getUri()->getPath());
        // El SDK 1.x envía la clave como "Authorization: Bearer ...".
        $this->assertSame('Bearer sk-test-falsa', $req->getHeaderLine('Authorization'));

        $body = json_decode((string) $req->getBody(), true);
        $this->assertSame('claude-haiku-5-5', $body['model']);
        $this->assertSame('sistema', $body['system']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $this->assertSame('low', $body['output_config']['effort']);
        $this->assertSame(['resumen', 'nivel_madurez', 'oportunidades', 'riesgos', 'queda_en_manos_humanas', 'proximo_paso', 'aviso'], $body['output_config']['format']['schema']['required']);
    }

    public function testErrorHttpNoSeReintentaYSeTraduce(): void
    {
        $client = $this->client([
            new Response(529, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"overloaded_error","message":"Overloaded"}}'),
            self::apiResponse('{}'),
        ]);
        try {
            $client->complete('s', 'u', []);
            $this->fail('Se esperaba LlmException');
        } catch (LlmException) {
            $this->assertCount(1, $this->history, 'El SDK no debe reintentar por su cuenta');
        }
    }

    public function testTimeoutDeRedSeTraduceALlmException(): void
    {
        $client = $this->client([new ConnectException('Operation timed out after 20000 ms', new Request('POST', 'https://api.anthropic.com/v1/messages'))]);
        $this->expectException(LlmException::class);
        $client->complete('s', 'u', []);
    }

    public function testRechazoDelModeloEsUnError(): void
    {
        $this->expectException(LlmException::class);
        $this->client([self::apiResponse('', 'refusal')])->complete('s', 'u', []);
    }

    public function testRespuestaCortadaPorMaxTokensEsUnError(): void
    {
        $this->expectException(LlmException::class);
        $this->client([self::apiResponse('{"resumen": "cortad', 'max_tokens')])->complete('s', 'u', []);
    }

    public function testSinClaveNoArranca(): void
    {
        $this->expectException(\RuntimeException::class);
        new AnthropicClient('', 'claude-haiku-5-5');
    }
}
