<?php

namespace App\Services\Growth;

use App\Models\FeedbackItem;
use App\Models\FeedbackVote;
use App\Models\User;
use App\Notifications\FeedbackStatusChanged;
use App\Services\ActivityLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Feedback board: anyone signed in can post and vote once per item; the
 * vote count is kept in sync inside a transaction. Admins set the status.
 */
class FeedbackService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function submit(User $user, string $type, string $title, string $body): FeedbackItem
    {
        if (! array_key_exists($type, FeedbackItem::TYPES)) {
            throw ValidationException::withMessages(['type' => 'Choose a type.']);
        }

        return DB::transaction(function () use ($user, $type, $title, $body) {
            $item = new FeedbackItem;
            $item->forceFill(['user_id' => $user->id, 'type' => $type, 'title' => trim($title), 'body' => trim($body), 'status' => 'open', 'votes_count' => 0])->save();
            $this->vote($item, $user); // authors support their own idea

            return $item->refresh();
        });
    }

    /**
     * Toggles the user's vote. Returns true when the user now votes for it.
     */
    public function toggleVote(FeedbackItem $item, User $user): bool
    {
        return DB::transaction(function () use ($item, $user) {
            $existing = FeedbackVote::query()->where('feedback_item_id', $item->id)->where('user_id', $user->id)->first();
            if ($existing) {
                $existing->delete();
                $this->recount($item);

                return false;
            }
            $this->vote($item, $user);

            return true;
        });
    }

    public function updateStatus(FeedbackItem $item, User $admin, string $status, ?string $response): void
    {
        if (! $admin->is_admin) {
            abort(404);
        }
        if (! array_key_exists($status, FeedbackItem::STATUSES)) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }
        $changed = $item->status !== $status;
        $item->forceFill(['status' => $status, 'admin_response' => filled($response) ? trim($response) : null])->save();
        $this->logger->log('admin.feedback_updated', $admin, $item, ['status' => $status]);
        if ($changed) {
            User::query()->find($item->user_id)?->notify(new FeedbackStatusChanged($item));
        }
    }

    private function vote(FeedbackItem $item, User $user): void
    {
        try {
            $vote = new FeedbackVote;
            $vote->forceFill(['feedback_item_id' => $item->id, 'user_id' => $user->id])->save();
        } catch (UniqueConstraintViolationException) {
            // Double click: the vote already exists.
        }
        $this->recount($item);
    }

    private function recount(FeedbackItem $item): void
    {
        // Write through a query: the in-memory model may hold a stale count,
        // in which case a model save would see "no change" and skip it.
        $count = FeedbackVote::query()->where('feedback_item_id', $item->id)->count();
        FeedbackItem::query()->whereKey($item->id)->update(['votes_count' => $count]);
        $item->setAttribute('votes_count', $count)->syncOriginalAttribute('votes_count');
    }
}
