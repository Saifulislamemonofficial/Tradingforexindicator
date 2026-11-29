<?php

namespace App\Livewire\Admin\Payments;

use App\Enums\PaymentRequestStatus;
use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\PaymentRequest;
use App\Models\Scopes\OwnedByAuthenticatedUserScope;
use App\Services\Admin\AdminMetrics;
use App\Services\Billing\SubscriptionManager;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Offline payment verification queue. An admin checks each transaction in
 * the real bKash/Nagad/bank statement, then approves (activates the plan and
 * writes the invoice) or rejects with a reason.
 */
#[Layout('components.layouts.app')]
#[Title('Payments')]
class Index extends Component
{
    use RequiresAdmin, WithPagination;

    #[Url(except: 'pending')]
    public string $status = 'pending';

    #[Url(except: '')]
    public string $search = '';

    #[Locked]
    public ?string $reviewing = null;

    public string $decision = 'approve';

    public string $adminNote = '';

    public bool $confirmed = false;

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function review(string $publicId, string $decision): void
    {
        $this->find($publicId);
        $this->reviewing = $publicId;
        $this->decision = $decision === 'reject' ? 'reject' : 'approve';
        $this->reset('adminNote', 'confirmed');
        $this->resetValidation();
    }

    public function closeReview(): void
    {
        $this->reset('reviewing', 'adminNote', 'confirmed', 'decision');
    }

    public function submitReview(SubscriptionManager $manager): void
    {
        $request = $this->find((string) $this->reviewing);

        if ($this->decision === 'approve') {
            $this->validate([
                'confirmed' => ['accepted'],
                'adminNote' => ['nullable', 'string', 'max:500'],
            ], ['confirmed.accepted' => 'Confirm that you found this payment in your statement.']);
            $invoice = $manager->approve($request, Auth::user(), $this->adminNote ?: null);
            session()->flash('status', "Payment approved. Invoice {$invoice->number} created and the plan is active.");
        } else {
            $this->validate(['adminNote' => ['required', 'string', 'min:5', 'max:500']], ['adminNote.required' => 'Tell the customer why the payment was rejected.']);
            $manager->reject($request, Auth::user(), $this->adminNote);
            session()->flash('status', 'Payment rejected. The customer can see the reason on their billing page.');
        }

        $this->closeReview();
    }

    private function find(string $publicId): PaymentRequest
    {
        return AdminMetrics::paymentRequests()->where('public_id', $publicId)->firstOrFail();
    }

    public function render()
    {
        $query = AdminMetrics::paymentRequests()->with(['user:id,name,email', 'reviewer:id,name', 'invoice' => fn ($q) => $q->withoutGlobalScope(OwnedByAuthenticatedUserScope::class)->select('id', 'public_id', 'number')]);
        if (PaymentRequestStatus::tryFrom($this->status)) {
            $query->where('status', $this->status);
        }
        if (($term = trim($this->search)) !== '') {
            $query->where(function ($q) use ($term) {
                $q->where('reference', 'like', '%'.PaymentRequest::normaliseReference($term).'%')
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%'));
            });
        }

        $current = $this->reviewing ? AdminMetrics::paymentRequests()->with('user:id,name,email')->where('public_id', $this->reviewing)->first() : null;

        return view('livewire.admin.payments.index', [
            'requests' => $query->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->oldest()->paginate(20),
            'counts' => AdminMetrics::paymentRequests()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->all(),
            'current' => $current,
            'tz' => Auth::user()->timezone,
        ]);
    }
}
