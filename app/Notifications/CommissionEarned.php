<?php

namespace App\Notifications;

use App\Models\ReferralCommission;
use Illuminate\Notifications\Messages\MailMessage;

class CommissionEarned extends TradePilotNotification
{
    public function __construct(public ReferralCommission $commission)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $c = $this->commission;

        return $this->mail()
            ->subject('You earned a referral commission')
            ->greeting('Hi '.$notifiable->name.',')
            ->line(sprintf('Someone you referred paid for a plan. You earned %s %s (%s%% of %s %s).', $c->amount, $c->currency, rtrim(rtrim((string) $c->rate, '0'), '.'), $c->invoice_total, $c->currency))
            ->line('It becomes available for payout after '.$c->available_at->format('d M Y').'.')
            ->action('View referrals', route('referrals.index'));
    }
}
