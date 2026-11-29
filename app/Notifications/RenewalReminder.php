<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Notifications\Messages\MailMessage;

class RenewalReminder extends TradePilotNotification
{
    public function __construct(public Subscription $subscription, public int $days)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $s = $this->subscription;
        $plan = ucfirst($s->plan->value);

        return $this->mail()
            ->subject(sprintf('Your %s plan ends in %d %s', $plan, $this->days, $this->days === 1 ? 'day' : 'days'))
            ->greeting('Hi '.$notifiable->name.',')
            ->line(sprintf('Your %s plan is paid until %s. Plans do not renew automatically.', $plan, $s->current_period_end->timezone($notifiable->timezone ?: 'UTC')->format('d M Y')))
            ->line('To keep your limits and features, pay for the next period before it ends. Your journal data is never deleted, even on the Free plan.')
            ->action('Renew now', route('billing.index'))
            ->line('You can turn off reminder emails in your profile settings.');
    }
}
