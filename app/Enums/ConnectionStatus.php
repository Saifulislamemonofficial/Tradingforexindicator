<?php

namespace App\Enums;

/**
 * Connection state of a trading account's data source.
 */
enum ConnectionStatus: string
{
    /** Manual / CSV accounts: no live connection. */
    case Manual = 'manual';
    /** Automatic connector chosen but no bridge token issued yet. */
    case NotConnected = 'not_connected';
    /** A bridge token was issued; waiting for the first sync. */
    case Pending = 'pending';
    case Connected = 'connected';
    case Disconnected = 'disconnected';
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual / CSV',
            self::NotConnected => 'Not connected',
            self::Pending => 'Awaiting first sync',
            self::Connected => 'Connected',
            self::Disconnected => 'Disconnected',
            self::Error => 'Sync error',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Manual => 'slate',
            self::NotConnected => 'amber',
            self::Pending => 'amber',
            self::Connected => 'profit',
            self::Disconnected => 'slate',
            self::Error => 'loss',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
