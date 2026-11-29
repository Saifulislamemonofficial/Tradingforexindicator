<?php

namespace App\Services\Sync;

use Carbon\CarbonImmutable;

/**
 * One validated MT5 deal, normalised to UTC and fixed-scale decimals.
 */
final readonly class DealData
{
    public function __construct(
        public string $ticket,
        public ?string $order,
        public ?string $positionId,
        public string $symbol,
        public string $type,
        public string $entry,
        public string $volume,
        public string $price,
        public string $profit,
        public string $commission,
        public string $swap,
        public string $fee,
        public ?string $stopLoss,
        public ?string $takeProfit,
        public ?string $magic,
        public ?string $comment,
        public CarbonImmutable $executedAt,
        /** @var array<string, mixed> */
        public array $raw,
    ) {}

    /**
     * @param  array<string, mixed>  $deal  validated payload item
     * @param  int  $utcOffsetSeconds  broker server time minus UTC
     */
    public static function fromPayload(array $deal, int $utcOffsetSeconds): self
    {
        // MT5 reports deal times in trade-server time; convert to UTC.
        $serverSeconds = isset($deal['time_msc']) ? intdiv((int) $deal['time_msc'], 1000) : (int) $deal['time'];

        return new self(
            ticket: (string) $deal['ticket'],
            order: isset($deal['order']) && (string) $deal['order'] !== '0' ? (string) $deal['order'] : null,
            positionId: isset($deal['position_id']) && (string) $deal['position_id'] !== '0' ? (string) $deal['position_id'] : null,
            symbol: strtoupper(trim((string) ($deal['symbol'] ?? ''))),
            type: $deal['type'],
            entry: $deal['entry'] ?? 'none',
            volume: Num::dec($deal['volume'] ?? 0, 4),
            price: Num::dec($deal['price'] ?? 0, 8),
            profit: Num::dec($deal['profit'] ?? 0, 2),
            commission: Num::dec($deal['commission'] ?? 0, 2),
            swap: Num::dec($deal['swap'] ?? 0, 2),
            fee: Num::dec($deal['fee'] ?? 0, 2),
            stopLoss: Num::decOrNull($deal['sl'] ?? null, 8),
            takeProfit: Num::decOrNull($deal['tp'] ?? null, 8),
            magic: isset($deal['magic']) ? (string) $deal['magic'] : null,
            comment: isset($deal['comment']) ? mb_substr((string) $deal['comment'], 0, 100) : null,
            executedAt: CarbonImmutable::createFromTimestampUTC($serverSeconds - $utcOffsetSeconds),
            raw: $deal,
        );
    }
}
