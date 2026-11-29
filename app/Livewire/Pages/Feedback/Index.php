<?php

namespace App\Livewire\Pages\Feedback;

use App\Models\FeedbackItem;
use App\Models\FeedbackVote;
use App\Services\Growth\FeedbackService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Shared feedback and feature-request board with voting.
 */
#[Layout('components.layouts.app')]
#[Title('Feedback')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: 'top')]
    public string $sort = 'top';

    #[Url(except: '')]
    public string $status = '';

    public bool $showForm = false;

    public string $type = 'feature';

    public string $title = '';

    public string $body = '';

    public function submit(FeedbackService $feedback): void
    {
        $this->validate([
            'type' => ['required', Rule::in(array_keys(FeedbackItem::TYPES))],
            'title' => ['required', 'string', 'min:5', 'max:150'],
            'body' => ['required', 'string', 'min:10', 'max:3000'],
        ], [], ['body' => 'description']);
        $key = 'feedback|'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['title' => 'Too many posts today. Please try again later.']);
        }
        RateLimiter::hit($key, 86400);

        $feedback->submit(Auth::user(), $this->type, $this->title, $this->body);
        $this->reset('title', 'body', 'showForm');
        $this->sort = 'new';
        session()->flash('status', 'Thanks! Your feedback is on the board.');
    }

    public function vote(string $publicId, FeedbackService $feedback): void
    {
        $key = 'feedback-vote|'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, 120)) {
            return;
        }
        RateLimiter::hit($key, 3600);
        $item = FeedbackItem::query()->where('public_id', $publicId)->firstOrFail();
        $feedback->toggleVote($item, Auth::user());
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $items = FeedbackItem::query()->with('user:id,name')
            ->when(array_key_exists($this->status, FeedbackItem::STATUSES), fn ($q) => $q->where('status', $this->status))
            ->when($this->sort === 'new', fn ($q) => $q->latest(), fn ($q) => $q->orderByDesc('votes_count')->latest())
            ->paginate(20);

        return view('livewire.pages.feedback.index', [
            'items' => $items,
            'voted' => FeedbackVote::query()->where('user_id', Auth::id())->whereIn('feedback_item_id', $items->pluck('id'))->pluck('feedback_item_id')->flip(),
        ]);
    }
}
