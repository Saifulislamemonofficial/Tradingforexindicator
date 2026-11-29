<?php

namespace App\Notifications;

use App\Models\PaymentRequest;
use Illuminate\Notifications\Messages\MailMessage;

class PaymentSubmitted extends TradePilotNotification
{
    public function __construct(public PaymentRequest $payment)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->payment;

        return $this->mail()
            ->subject('We received your payment details')
            ->greeting('Hi '.$notifiable->name.',')
            ->line(sprintf('We received your %s payment of %s %s (transaction ID %s) for the %s plan.', $p->methodLabel(), $p->amount, $p->currency, $p->reference, ucfirst($p->plan->value)))
            ->line('Our team checks every payment against our statement before activating the plan. You will get another email once it is verified.')
            ->action('View billing', route('billing.index'));
    }
}
