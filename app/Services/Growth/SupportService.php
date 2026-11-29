<?php

namespace App\Services\Growth;

use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\SupportTicketUpdated;
use App\Services\ActivityLogger;
use App\Services\PlatformSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Support tickets between a customer and staff. Customers act only on
 * their own tickets (tenant scope); staff actions require is_admin.
 */
class SupportService
{
    public function __construct(private readonly PlatformSettings $settings, private readonly ActivityLogger $logger) {}

    public function open(User $user, string $subject, string $category, string $body): SupportTicket
    {
        $open = SupportTicket::query()->ownedBy($user)->where('status', '!=', 'closed')->count();
        if ($open >= 5) {
            throw ValidationException::withMessages(['subject' => 'You have 5 open tickets. Please wait for a reply or close one first.']);
        }

        $ticket = DB::transaction(function () use ($user, $subject, $category, $body) {
            $ticket = new SupportTicket;
            $ticket->forceFill([
                'user_id' => $user->id,
                'subject' => trim($subject),
                'category' => array_key_exists($category, SupportTicket::CATEGORIES) ? $category : 'other',
                'priority' => $category === 'billing' ? 'high' : 'normal',
                'status' => 'open',
                'last_reply_at' => now(),
            ])->save();
            $this->addMessage($ticket, $user, $body, false);

            return $ticket;
        });

        $this->notifyStaff($ticket, true);

        return $ticket;
    }

    public function customerReply(SupportTicket $ticket, User $user, string $body): void
    {
        if (! $ticket->isOwnedBy($user)) {
            abort(404);
        }
        DB::transaction(function () use ($ticket, $user, $body) {
            $this->addMessage($ticket, $user, $body, false);
            $ticket->forceFill(['status' => 'open', 'last_reply_at' => now(), 'closed_at' => null])->save();
        });
        $this->notifyStaff($ticket, false);
    }

    public function staffReply(SupportTicket $ticket, User $admin, string $body, bool $close = false): void
    {
        $this->assertAdmin($admin);
        DB::transaction(function () use ($ticket, $admin, $body, $close) {
            $this->addMessage($ticket, $admin, $body, true);
            $ticket->forceFill([
                'status' => $close ? 'closed' : 'answered',
                'last_reply_at' => now(),
                'first_response_at' => $ticket->first_response_at ?? now(),
                'closed_at' => $close ? now() : null,
                'assigned_to' => $ticket->assigned_to ?? $admin->id,
            ])->save();
        });
        $this->logger->log('admin.ticket_replied', $admin, $ticket, ['close' => $close]);
        User::query()->find($ticket->user_id)?->notify(new SupportTicketUpdated($ticket, toStaff: false));
    }

    public function close(SupportTicket $ticket, User $by): void
    {
        if (! $by->is_admin && ! $ticket->isOwnedBy($by)) {
            abort(404);
        }
        $ticket->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
    }

    public function setPriority(SupportTicket $ticket, User $admin, string $priority): void
    {
        $this->assertAdmin($admin);
        if (! array_key_exists($priority, SupportTicket::PRIORITIES)) {
            throw ValidationException::withMessages(['priority' => 'Unknown priority.']);
        }
        $ticket->forceFill(['priority' => $priority])->save();
    }

    private function addMessage(SupportTicket $ticket, User $author, string $body, bool $staff): void
    {
        $message = new SupportMessage;
        $message->forceFill([
            'support_ticket_id' => $ticket->id,
            'author_id' => $author->id,
            'is_staff' => $staff,
            'body' => trim($body),
        ])->save();
    }

    private function notifyStaff(SupportTicket $ticket, bool $isNew): void
    {
        $email = $this->settings->get('support_email');
        if (filled($email)) {
            Notification::route('mail', $email)->notify(new SupportTicketUpdated($ticket, toStaff: true, isNew: $isNew));
        }
    }

    private function assertAdmin(User $admin): void
    {
        if (! $admin->is_admin) {
            abort(404);
        }
    }
}
