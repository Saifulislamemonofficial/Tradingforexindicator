<?php

namespace App\Services\Trading;

use App\Enums\TradeDirection;

/**
 * Raw numbers for one trade calculation. All values are decimal strings.
 */
final readonly class TradeInput
{
    public function __construct(
        public TradeDirection $direction,
        public string $volume,
        public string $entryPrice,
        public ?string $exitPrice = null,
        public ?string $stopLoss = null,
        public ?string $takeProfit = null,
        public string $commission = '0',
        public string $swap = '0',
        /** Quote → account currency rate; only needed when neither leg is the account currency. */
        public ?string $conversionRate = null,
        /** Broker-reported gross profit; when given it is used instead of the price-based value. */
        public ?string $grossProfitOverride = null,
        /** Manually entered initial risk; when null it is derived from the stop loss. */
        public ?string $riskAmountOverride = null,
    ) {}
}
