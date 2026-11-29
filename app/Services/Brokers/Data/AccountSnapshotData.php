<?php

namespace App\Services\Brokers\Data;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Normalised account state from any connector (Phase 5 sync input).
 * Money values are decimal strings, never floats.
 */
final readonly class AccountSnapshotData
{
    public function __construct(
        public string $accountNumber,
        public string $server,
        public string $currency,
        public string $balance,
        public string $equity,
        public ?int $leverage,
        public DateTimeImmutable $capturedAt,
    ) {
        foreach (['balance' => $balance, 'equity' => $equity] as $field => $value) {
            if (! preg_match('/^-?\d{1,18}(\.\d{1,8})?$/', $value)) {
                throw new InvalidArgumentException("Invalid decimal for {$field}: {$value}");
            }
        }
    }
}
