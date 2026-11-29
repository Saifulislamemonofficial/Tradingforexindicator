<?php

namespace App\Services\Coach;

final readonly class CoachModelResult
{
    /**
     * @param  array<string, mixed>  $output  headline, summary, observations, suggestions
     */
    public function __construct(
        public array $output,
        public string $model,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {}
}
