<?php

namespace App\Enums;

enum CoachReportStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Queued',
            self::Processing => 'Analysing',
            self::Ready => 'Ready',
            self::Failed => 'Failed',
        };
    }

    public function isWorking(): bool
    {
        return $this === self::Pending || $this === self::Processing;
    }
}
