<?php

namespace App\Livewire\Admin\Support;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\Scopes\OwnedByAuthenticatedUserScope;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Growth\SupportService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('components.layouts.app')]
class Show extends Component
{
    use RequiresAdmin;

    #[Locked]
    public int $ticketId;

    public string $body = '';

    public string $priority = 'normal';

    public function mount(string $ticket): void
    {
        $model = $this->find($ticket);
        $this->ticketId = $model->id;
        $this->priority = $model->priority;
    }

    private function find(?string $publicId = null): SupportTicket
    {
        return SupportTicket::query()->withoutGlobalScope(OwnedByAuthenticatedUserScope::class)
            ->when($publicId, fn ($q) => $q->where('public_id', $publicId), fn ($q) => $q->whereKey($this->ticketId))
            ->firstOrFail();
    }

    public function reply(SupportService $support, bool $close = false): void
    {
        $this->validate(['body' => ['required', 'string', 'min:2', 'max:5000']], [], ['body' => 'reply']);
        $support->staffReply($this->find(), Auth::user(), $this->body, $close);
        $this->reset('body');
        session()->flash('status', $close ? 'Reply sent and ticket closed.' : 'Reply sent.');
    }

    public function close(SupportService $support): void
    {
        $support->close($this->find(), Auth::user());
    }

    public function updatedPriority(SupportService $support): void
    {
        $support->setPriority($this->find(), Auth::user(), $this->priority);
    }

    public function render()
    {
        $ticket = $this->find();

        return view('livewire.admin.support.show', [
            'ticket' => $ticket,
            'customer' => User::query()->find($ticket->user_id),
            'messages' => $ticket->messages()->with('author:id,name')->get(),
        ])->title($ticket->subject.' · Support');
    }
}
