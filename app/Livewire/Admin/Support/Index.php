<?php

namespace App\Livewire\Admin\Support;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\Scopes\OwnedByAuthenticatedUserScope;
use App\Models\SupportTicket;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Support tickets')]
class Index extends Component
{
    use RequiresAdmin, WithPagination;

    #[Url(except: 'open')]
    public string $status = 'open';

    #[Url(except: '')]
    public string $search = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $base = fn () => SupportTicket::query()->withoutGlobalScope(OwnedByAuthenticatedUserScope::class);

        return view('livewire.admin.support.index', [
            'tickets' => $base()->with('user:id,name,email')
                ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
                ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('subject', 'like', '%'.$this->search.'%')
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', '%'.$this->search.'%')->orWhere('name', 'like', '%'.$this->search.'%'))))
                ->orderByRaw("case priority when 'high' then 0 when 'normal' then 1 else 2 end")
                ->orderBy('last_reply_at')
                ->paginate(20),
            'counts' => $base()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }
}
