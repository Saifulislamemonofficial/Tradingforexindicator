<?php

namespace App\Services\Coach\Contracts;

use App\Services\Coach\CoachModelException;
use App\Services\Coach\CoachModelResult;

/**
 * An AI provider that turns computed facts into a coaching narrative.
 * Implementations must only send the facts given (no personal data beyond
 * them) and return the narrative in the shared report shape.
 */
interface CoachModel
{
    public function key(): string;

    public function isConfigured(): bool;

    /**
     * @param  array<string, mixed>  $facts  numbers computed from the user's trades
     * @param  array<string, mixed>  $baseline  rule-based findings from the same facts
     * @param  string|null  $correction  feedback after a rejected attempt
     *
     * @throws CoachModelException
     */
    public function write(array $facts, array $baseline, ?string $correction = null): CoachModelResult;
}
