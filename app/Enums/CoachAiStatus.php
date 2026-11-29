<?php

namespace App\Enums;

/**
 * What happened to the AI narrative step of a coach report. The report's
 * findings are always computed; only the narrative depends on the AI.
 */
enum CoachAiStatus: string
{
    case None = 'none';                   // not attempted yet
    case Used = 'used';                   // AI narrative passed every check
    case NotConfigured = 'not_configured';
    case PlanNotIncluded = 'plan_not_included';
    case LimitReached = 'limit_reached';
    case NoTrades = 'no_trades';
    case Failed = 'failed';               // provider error
    case Rejected = 'rejected';           // output failed the grounding / safety checks

    public function message(): ?string
    {
        return match ($this) {
            self::NotConfigured => 'The AI narrative is not available right now, so this report shows the findings from your trades only.',
            self::PlanNotIncluded => 'Your plan does not include AI reviews, so this report shows the findings from your trades only. Upgrade to add the AI coach summary.',
            self::LimitReached => 'You have used all AI reviews included in your plan this month, so this report shows the findings from your trades only.',
            self::Failed => 'The AI provider could not be reached, so this report shows the findings from your trades only. You can regenerate it later.',
            self::Rejected => 'The AI summary did not pass our accuracy checks and was discarded. This report shows the findings from your trades only.',
            default => null,
        };
    }
}
