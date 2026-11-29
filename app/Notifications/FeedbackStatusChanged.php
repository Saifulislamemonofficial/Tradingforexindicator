<?php

namespace App\Notifications;

use App\Models\FeedbackItem;
use Illuminate\Notifications\Messages\MailMessage;

class FeedbackStatusChanged extends TradePilotNotification
{
    public function __construct(public FeedbackItem $item)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->mail()
            ->subject('Update on your feedback: '.$this->item->title)
            ->greeting('Hi '.$notifiable->name.',')
            ->line('The status of "'.$this->item->title.'" is now: '.$this->item->statusLabel().'.');
        if ($this->item->admin_response) {
            $mail->line('Our note: '.$this->item->admin_response);
        }

        return $mail->action('View the board', route('feedback.index'));
    }
}
