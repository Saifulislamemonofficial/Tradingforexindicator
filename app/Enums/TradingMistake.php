<?php

namespace App\Enums;

/**
 * Structured mistake tags for the psychology journal. Free-text detail stays
 * in the trade's `mistakes` field; these make mistakes countable.
 */
enum TradingMistake: string
{
    case Fomo = 'fomo';
    case NoStopLoss = 'no_stop_loss';
    case MovedStopLoss = 'moved_stop_loss';
    case Oversized = 'oversized';
    case EarlyExit = 'early_exit';
    case LateExit = 'late_exit';
    case ChasedEntry = 'chased_entry';
    case RevengeTrade = 'revenge_trade';
    case Overtrading = 'overtrading';
    case IgnoredPlan = 'ignored_plan';
    case NewsGamble = 'news_gamble';
    case CounterTrend = 'counter_trend';

    public function label(): string
    {
        return match ($this) {
            self::Fomo => 'FOMO entry',
            self::NoStopLoss => 'No stop loss',
            self::MovedStopLoss => 'Moved stop loss',
            self::Oversized => 'Position too large',
            self::EarlyExit => 'Exited too early',
            self::LateExit => 'Held a loser too long',
            self::ChasedEntry => 'Chased the price',
            self::RevengeTrade => 'Revenge trade',
            self::Overtrading => 'Overtrading',
            self::IgnoredPlan => 'Ignored trading plan',
            self::NewsGamble => 'Traded into news',
            self::CounterTrend => 'Traded against the trend',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<string, string> value => label
     */
    public static function options(): array
    {
        return array_combine(self::values(), array_map(fn (self $m) => $m->label(), self::cases()));
    }
}
