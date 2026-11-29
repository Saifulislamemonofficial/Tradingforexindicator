<?php

namespace App\Services\Brokers\Data;

use App\Enums\TradeDirection;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Normalised closed/open position from any connector (Phase 5 sync input).
 * `ticket` + trading account is the duplicate-prevention key.
 */
final readonly class TradeData
{
    public function __construct(
        public string $ticket,
        public string $symbol,
        public TradeDirection $direction,
        public string $volume,
        public string $openPrice,
        public ?string $closePrice,
        public DateTimeImmutable $openedAt,
        public ?DateTimeImmutable $closedAt,
        public string $profit = '0',
        public string $commission = '0',
        public string $swap = '0',
        public ?string $stopLoss = null,
        public ?string $takeProfit = null,
        public ?string $positionId = null,
    ) {
        foreach (['volume' => $volume, 'openPrice' => $openPrice, 'profit' => $profit, 'commission' => $commission, 'swap' => $swap] as $field => $value) {
            if (! preg_match('/^-?\d{1,18}(\.\d{1,8})?$/', $value)) {
                throw new InvalidArgumentException("Invalid decimal for {$field}: {$value}");
            }
        }

        if ($ticket === '') {
            throw new InvalidArgumentException('Trade ticket is required.');
        }
    }

    public function isClosed(): bool
    {
        return $this->closedAt !== null;
    }
}
