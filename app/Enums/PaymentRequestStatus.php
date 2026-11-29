<?php

namespace App\Enums;

/** Offline payment request lifecycle. Only an admin moves it out of pending. */
enum PaymentRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for verification',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Canceled => 'Canceled',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Approved => 'profit',
            self::Rejected => 'loss',
            self::Canceled => 'slate',
        };
    }
}
