<?php

namespace App\Services\Analytics;

/**
 * Dashboard filters. Dates are calendar days (Y-m-d) in the user's timezone
 * and apply to the trade close time.
 */
final readonly class PerformanceFilters
{
    public function __construct(
        public ?int $brokerId = null,
        public ?string $account = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?string $symbol = null,
        public ?string $session = null,
        public ?string $strategy = null,
        public ?string $currency = null,
    ) {}

    public function withoutBroker(): self
    {
        return new self(null, $this->account, $this->from, $this->to, $this->symbol, $this->session, $this->strategy, $this->currency);
    }
}
