<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\FeedbackItem;
use App\Services\Growth\FeedbackService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Feedback')]
class Feedback extends Component
{
    use RequiresAdmin, WithPagination;

    #[Url(except: '')]
    public string $status = '';

    #[Locked]
    public ?int $editing = null;

    public string $newStatus = 'open';

    public string $response = '';

    public function edit(int $id): void
    {
        $item = FeedbackItem::query()->findOrFail($id);
        $this->editing = $item->id;
        $this->newStatus = $item->status;
        $this->response = (string) $item->admin_response;
    }

    public function cancelEdit(): void
    {
        $this->reset('editing', 'response');
    }

    public function save(FeedbackService $feedback): void
    {
        $this->validate(['newStatus' => ['required', Rule::in(array_keys(FeedbackItem::STATUSES))], 'response' => ['nullable', 'string', 'max:1000']]);
        $feedback->updateStatus(FeedbackItem::query()->findOrFail((int) $this->editing), Auth::user(), $this->newStatus, $this->response);
        $this->reset('editing', 'response');
        session()->flash('status', 'Feedback updated.');
    }

    public function render()
    {
        return view('livewire.admin.feedback', [
            'items' => FeedbackItem::query()->with('user:id,name,email')
                ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
                ->orderByDesc('votes_count')->latest()->paginate(25),
            'counts' => FeedbackItem::query()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }
}
