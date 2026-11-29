<?php

namespace App\Services\Coach\Models;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Services\Coach\CoachModelException;
use App\Services\Coach\CoachModelResult;
use App\Services\Coach\CoachPrompt;
use App\Services\Coach\Contracts\CoachModel;
use GuzzleHttp\Client as GuzzleClient;
use Psr\Http\Client\ClientInterface;

/**
 * Claude (Anthropic API) via the official PHP SDK, with structured JSON
 * output. Configured by tradepilot.ai.* (ANTHROPIC_API_KEY, model, effort).
 */
class AnthropicCoachModel implements CoachModel
{
    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly string $effort = 'medium',
        private readonly int $maxTokens = 16000,
        private readonly int $timeout = 180,
        private readonly ?ClientInterface $transporter = null,
    ) {}

    public function key(): string
    {
        return 'anthropic';
    }

    public function isConfigured(): bool
    {
        return is_string($this->apiKey) && trim($this->apiKey) !== '';
    }

    public function write(array $facts, array $baseline, ?string $correction = null): CoachModelResult
    {
        if (! $this->isConfigured()) {
            throw new CoachModelException('Anthropic API key is not configured.', 'not_configured');
        }

        $client = new Client(apiKey: $this->apiKey, requestOptions: [
            'maxRetries' => 2,
            'timeout' => (float) $this->timeout,
            'transporter' => $this->transporter ?? new GuzzleClient(['timeout' => $this->timeout]),
        ]);

        try {
            $message = $client->messages->create(
                maxTokens: $this->maxTokens,
                model: $this->model,
                system: CoachPrompt::SYSTEM,
                messages: [['role' => 'user', 'content' => CoachPrompt::user($facts, $baseline, $correction)]],
                outputConfig: [
                    'effort' => $this->effort,
                    'format' => ['type' => 'json_schema', 'schema' => CoachPrompt::schema()],
                ],
            );
        } catch (AuthenticationException|PermissionDeniedException $e) {
            throw new CoachModelException('Anthropic rejected the API key: '.$e->getMessage(), 'auth', $e);
        } catch (NotFoundException $e) {
            throw new CoachModelException("Anthropic model {$this->model} was not found: ".$e->getMessage(), 'model', $e);
        } catch (RateLimitException $e) {
            throw new CoachModelException('Anthropic rate limit reached: '.$e->getMessage(), 'rate_limit', $e);
        } catch (BadRequestException $e) {
            throw new CoachModelException('Anthropic rejected the request: '.$e->getMessage(), 'bad_request', $e);
        } catch (APIConnectionException $e) {
            throw new CoachModelException('Could not reach the Anthropic API: '.$e->getMessage(), 'connection', $e);
        } catch (APIStatusException $e) {
            throw new CoachModelException('Anthropic API error: '.$e->getMessage(), 'server', $e);
        } catch (APIException $e) {
            throw new CoachModelException('Anthropic SDK error: '.$e->getMessage(), 'error', $e);
        }

        $usage = [$message->usage->inputTokens ?? 0, $message->usage->outputTokens ?? 0];

        if ($message->stopReason === 'refusal') {
            throw new CoachModelException('The model declined to write the report.', 'refusal');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new CoachModelException('The model ran out of output tokens.', 'max_tokens');
        }

        $text = null;
        foreach ($message->content as $block) {
            if (($block->type ?? null) === 'text') {
                $text = $block->text;
                break;
            }
        }
        $output = is_string($text) ? json_decode($text, true) : null;
        if (! is_array($output)) {
            throw new CoachModelException('The model did not return valid JSON.', 'format');
        }

        return new CoachModelResult($output, $message->model, $usage[0], $usage[1]);
    }
}
