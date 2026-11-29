<?php

namespace App\Livewire\Pages\Support;

use App\Models\SupportTicket;
use App\Services\Growth\SupportService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Support')]
class Index extends Component
{
    use WithPagination;

    public bool $showForm = false;

    public string $subject = '';

    public string $category = 'other';

    public string $body = '';

    public function create(SupportService $support)
    {
        $this->validate([
            'subject' => ['required', 'string', 'min:5', 'max:150'],
            'category' => ['required', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'body' => ['required', 'string', 'min:10', 'max:5000'],
        ], [], ['body' => 'message']);

        $key = 'ticket-open|'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['subject' => 'Too many new tickets. Please try again later.']);
        }
        RateLimiter::hit($key, 3600);

        $ticket = $support->open(Auth::user(), $this->subject, $this->category, $this->body);

        return $this->redirectRoute('support.show', $ticket, navigate: true);
    }

    public function render()
    {
        return view('livewire.pages.support.index', [
            'tickets' => SupportTicket::query()->latest('last_reply_at')->paginate(15),
        ]);
    }
}
