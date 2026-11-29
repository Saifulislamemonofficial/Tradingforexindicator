<?php

namespace App\Livewire\Pages\Accounts;

use App\Models\TradingAccount;
use App\Services\Brokers\Exceptions\ConnectorUnavailableException;
use App\Services\TradingAccountService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Trading accounts')]
class Index extends Component
{
    /** One-time bridge token, shown in a dialog right after it is issued. */
    public ?string $issuedToken = null;

    /** @var list<string> */
    public array $issuedInstructions = [];

    public ?string $issuedFor = null;

    public function connect(string $publicId, TradingAccountService $service): void
    {
        $account = $this->find($publicId);
        $this->authorize('update', $account);

        try {
            $result = $service->connect($account);
        } catch (ConnectorUnavailableException $e) {
            $this->addError('accounts', $e->getMessage());

            return;
        }

        $this->issuedToken = $result->plainToken;
        $this->issuedInstructions = $result->instructions;
        $this->issuedFor = $account->name;

        session()->flash('status', $result->message);
    }

    public function closeTokenDialog(): void
    {
        $this->reset('issuedToken', 'issuedInstructions', 'issuedFor');
    }

    public function disconnect(string $publicId, TradingAccountService $service): void
    {
        $account = $this->find($publicId);
        $this->authorize('update', $account);

        $service->disconnect($account);
        session()->flash('status', "{$account->name} was disconnected. Its history is kept.");
    }

    public function delete(string $publicId, TradingAccountService $service): void
    {
        $account = $this->find($publicId);
        $this->authorize('delete', $account);

        $service->delete($account);
        session()->flash('status', "{$account->name} was deleted.");
    }

    /**
     * Resolved through the tenant scope: another user's account is a 404.
     */
    private function find(string $publicId): TradingAccount
    {
        return TradingAccount::query()->where('public_id', $publicId)->firstOrFail();
    }

    public function render()
    {
        $accounts = TradingAccount::query()
            ->with('broker')
            ->withCount('trades')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return view('livewire.pages.accounts.index', [
            'accounts' => $accounts,
            'canCreate' => Auth::user()->can('create', TradingAccount::class),
            'limit' => Auth::user()->subscription?->limit('trading_accounts'),
        ]);
    }
}
