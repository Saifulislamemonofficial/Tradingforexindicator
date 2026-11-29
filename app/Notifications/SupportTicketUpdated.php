<?php

namespace App\Notifications;

use App\Models\SupportTicket;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * To the customer when support replies, or to the support inbox when a
 * customer opens or replies to a ticket.
 */
class SupportTicketUpdated extends TradePilotNotification
{
    public function __construct(public SupportTicket $ticket, public bool $toStaff, public bool $isNew = false)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $t = $this->ticket;
        if ($this->toStaff) {
            return $this->mail()
                ->subject(($this->isNew ? 'New support ticket: ' : 'Customer replied: ').$t->subject)
                ->line('Category: '.(SupportTicket::CATEGORIES[$t->category] ?? $t->category).', priority: '.$t->priority.'.')
                ->action('Open ticket', route('admin.support.show', $t));
        }

        return $this->mail()
            ->subject('Support replied: '.$t->subject)
            ->greeting('Hi '.$notifiable->name.',')
            ->line('Our support team replied to your ticket "'.$t->subject.'".')
            ->action('Read the reply', route('support.show', $t));
    }
}
