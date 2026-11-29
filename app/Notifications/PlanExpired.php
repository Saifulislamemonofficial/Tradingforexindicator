<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Notifications\Messages\MailMessage;

class PlanExpired extends TradePilotNotification
{
    public function __construct(public Subscription $subscription)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->mail()
            ->subject('Your '.ucfirst($this->subscription->plan->value).' plan has ended')
            ->greeting('Hi '.$notifiable->name.',')
            ->line('Your '.ucfirst($this->subscription->plan->value).' plan has ended and your account is on the Free plan now. All your trades and notes are kept.')
            ->action('Choose a plan', route('billing.index'));
    }
}
