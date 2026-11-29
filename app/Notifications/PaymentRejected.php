<?php

namespace App\Notifications;

use App\Models\PaymentRequest;
use Illuminate\Notifications\Messages\MailMessage;

class PaymentRejected extends TradePilotNotification
{
    public function __construct(public PaymentRequest $payment)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->mail()
            ->subject('We could not verify your payment')
            ->greeting('Hi '.$notifiable->name.',')
            ->line(sprintf('We could not verify the %s payment with transaction ID %s.', $this->payment->methodLabel(), $this->payment->reference))
            ->line('Reason: '.($this->payment->admin_note ?: 'not given'))
            ->line('If you believe this is a mistake, open a support ticket and include your receipt.')
            ->action('Contact support', route('support.index'));
    }
}
