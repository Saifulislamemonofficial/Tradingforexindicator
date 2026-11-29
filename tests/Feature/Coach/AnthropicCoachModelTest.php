<?php

namespace Tests\Feature\Coach;

use App\Services\Coach\CoachModelException;
use App\Services\Coach\Models\AnthropicCoachModel;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

/**
 * The Anthropic driver against a mocked HTTP transport (no network).
 */
class AnthropicCoachModelTest extends TestCase
{
    /** @var list<array{request: RequestInterface}> */
    private array $history = [];

    private function model(array $responses, ?string $key = 'test-key'): AnthropicCoachModel
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new AnthropicCoachModel($key, 'claude-opus-5-5', 'medium', 16000, 30, new Client(['handler' => $stack]));
    }

    private function message(array $content, string $stopReason = 'end_turn'): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => $content, 'stop_reason' => $stopReason, 'stop_sequence' => null,
            'usage' => ['input_tokens' => 1500, 'output_tokens' => 420],
        ]));
    }

    private function error(int $status, string $type): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => 'nope']]));
    }

    public function test_sends_facts_with_structured_output_and_parses_the_answer(): void
    {
        $answer = ['headline' => 'h', 'summary' => 's', 'observations' => [], 'suggestions' => [['area' => 'a', 'title' => 't', 'detail' => 'd']]];
        $model = $this->model([$this->message([['type' => 'text', 'text' => json_encode($answer)]])]);

        $result = $model->write(['summary' => ['total' => 3, 'net_profit' => '95.50']], ['headline' => 'base']);

        $this->assertSame($answer, $result->output);
        $this->assertSame(['claude-opus-5-5', 1500, 420], [$result->model, $result->inputTokens, $result->outputTokens]);

        $request = $this->history[0]['request'];
        $this->assertStringContainsString('test-key', $request->getHeaderLine('x-api-key').$request->getHeaderLine('Authorization'));
        $body = json_decode((string) $request->getBody(), true);
        $this->assertSame('claude-opus-5-5', $body['model']);
        $this->assertSame(16000, $body['max_tokens']);
        $this->assertSame('medium', $body['output_config']['effort']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $this->assertFalse($body['output_config']['format']['schema']['additionalProperties']);
        $this->assertArrayNotHasKey('thinking', $body);
        $this->assertStringContainsString('"net_profit": "95.50"', $body['messages'][0]['content']);
        $this->assertStringContainsString('Never promise or imply guaranteed profits', $body['system']);
    }

    public function test_refusal_and_bad_json_are_errors(): void
    {
        try {
            $this->model([$this->message([['type' => 'text', 'text' => '']], 'refusal')])->write([], []);
            $this->fail('Expected an exception');
        } catch (CoachModelException $e) {
            $this->assertSame('refusal', $e->reason);
        }

        $this->expectExceptionObject(new CoachModelException('The model did not return valid JSON.', 'format'));
        $this->model([$this->message([['type' => 'text', 'text' => 'not json']])])->write([], []);
    }

    public function test_api_errors_are_mapped(): void
    {
        foreach ([[401, 'authentication_error', 'auth'], [404, 'not_found_error', 'model'], [400, 'invalid_request_error', 'bad_request']] as [$status, $type, $reason]) {
            try {
                $this->model([$this->error($status, $type)])->write([], []);
                $this->fail("Expected {$reason}");
            } catch (CoachModelException $e) {
                $this->assertSame($reason, $e->reason);
            }
        }
    }

    public function test_requires_a_key(): void
    {
        $model = $this->model([], key: '');
        $this->assertFalse($model->isConfigured());
        $this->expectException(CoachModelException::class);
        $model->write([], []);
    }
}
