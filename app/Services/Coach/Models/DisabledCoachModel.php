<?php

namespace App\Services\Coach\Models;

use App\Services\Coach\CoachModelException;
use App\Services\Coach\CoachModelResult;
use App\Services\Coach\Contracts\CoachModel;

/**
 * provider = "none": reports contain the computed findings only.
 */
class DisabledCoachModel implements CoachModel
{
    public function key(): string
    {
        return 'none';
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function write(array $facts, array $baseline, ?string $correction = null): CoachModelResult
    {
        throw new CoachModelException('No AI provider is configured.', 'not_configured');
    }
}
