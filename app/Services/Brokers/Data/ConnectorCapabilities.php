<?php

namespace App\Services\Brokers\Data;

final readonly class ConnectorCapabilities
{
    public function __construct(
        /** Data arrives automatically (bridge push or API pull) rather than by manual upload. */
        public bool $automatic,
        /** The remote side sends data to TradePilot (true) or TradePilot fetches it (false). */
        public bool $push,
        public bool $balanceAndEquity,
        public bool $tradeHistory,
        public bool $openPositions,
        /** Always true. Kept explicit so UIs and tests can assert it. */
        public bool $readOnly = true,
    ) {}
}
