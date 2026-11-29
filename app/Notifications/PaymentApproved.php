<?php

namespace App\Notifications;

use App\Models\Invoice;
use Illuminate\Notifications\Messages\MailMessage;

class PaymentApproved extends TradePilotNotification
{
    public function __construct(public Invoice $invoice)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $i = $this->invoice;

        return $this->mail()
            ->subject('Your '.ucfirst($i->plan->value).' plan is active')
            ->greeting('Hi '.$notifiable->name.',')
            ->line(sprintf('Your payment of %s %s was verified and your %s plan is active until %s.', $i->total, $i->currency, ucfirst($i->plan->value), $i->period_end?->format('d M Y')))
            ->line('Invoice number: '.$i->number)
            ->action('View invoice', route('billing.invoice', $i));
    }
}
