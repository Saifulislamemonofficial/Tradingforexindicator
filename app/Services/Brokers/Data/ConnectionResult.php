<?php

namespace App\Services\Brokers\Data;

use App\Enums\ConnectionStatus;

/**
 * Outcome of BrokerConnector::connect(). `plainToken` is shown to the user
 * exactly once and is never persisted in plain text.
 */
final readonly class ConnectionResult
{
    /**
     * @param  array<string, string>  $instructions  ordered setup steps for the user
     */
    public function __construct(
        public ConnectionStatus $status,
        public string $message,
        public ?string $plainToken = null,
        public array $instructions = [],
    ) {}
}
