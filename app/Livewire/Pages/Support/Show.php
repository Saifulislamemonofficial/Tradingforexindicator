<?php

namespace App\Livewire\Pages\Support;

use App\Models\SupportTicket;
use App\Services\Growth\SupportService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * A ticket thread. Route binding goes through the tenant scope, so another
 * user's ticket is a 404.
 */
#[Layout('components.layouts.app')]
class Show extends Component
{
    public SupportTicket $ticket;

    public string $body = '';

    public function mount(SupportTicket $ticket): void
    {
        $this->ticket = $ticket;
    }

    public function reply(SupportService $support): void
    {
        $this->validate(['body' => ['required', 'string', 'min:2', 'max:5000']], [], ['body' => 'message']);
        $key = 'ticket-reply|'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, 30)) {
            throw ValidationException::withMessages(['body' => 'Too many messages. Please try again later.']);
        }
        RateLimiter::hit($key, 3600);
        $support->customerReply($this->ticket, Auth::user(), $this->body);
        $this->reset('body');
        $this->ticket->refresh();
    }

    public function close(SupportService $support): void
    {
        $support->close($this->ticket, Auth::user());
        $this->ticket->refresh();
    }

    public function render()
    {
        return view('livewire.pages.support.show', [
            'messages' => $this->ticket->messages()->with('author:id,name')->get(),
        ])->title($this->ticket->subject.' · Support');
    }
}
