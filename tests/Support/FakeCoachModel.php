<?php

namespace Tests\Support;

use App\Services\Coach\CoachModelResult;
use App\Services\Coach\Contracts\CoachModel;
use Closure;

/**
 * Test double for the AI provider. Each call takes the next response from
 * the queue: an output array, or a Throwable to throw.
 */
class FakeCoachModel implements CoachModel
{
    /** @var list<array{facts: array, baseline: array, correction: ?string}> */
    public array $calls = [];

    /** @param list<array|\Throwable|Closure> $responses */
    public function __construct(public array $responses = [], public bool $configured = true) {}

    public function key(): string
    {
        return 'fake';
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function write(array $facts, array $baseline, ?string $correction = null): CoachModelResult
    {
        $this->calls[] = compact('facts', 'baseline', 'correction');
        $next = array_shift($this->responses) ?? $baseline;
        if ($next instanceof Closure) {
            $next = $next($facts, $baseline);
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return new CoachModelResult($next, 'fake-model', 1200, 300);
    }
}
