<?php

namespace App\Livewire\Pages\Accounts;

use App\Enums\ConnectionStatus;
use App\Enums\ConnectorType;
use App\Models\BrokerSyncRun;
use App\Models\TradingAccount;
use App\Services\Sync\CsvTradeImporter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Per-account sync centre: MT5 bridge status, manual "sync now", bridge
 * downloads, CSV import and the sync/error log.
 */
#[Layout('components.layouts.app')]
#[Title('Sync and import')]
class Sync extends Component
{
    use WithFileUploads, WithPagination;

    public TradingAccount $account;

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    public string $utcOffset = '0';

    public ?string $expandedRun = null;

    public function mount(TradingAccount $account): void
    {
        $this->authorize('view', $account);
        $this->account = $account->load('broker');
        $this->utcOffset = (string) (config("tradepilot.brokers.{$account->broker->slug}.server_utc_offset") ?? 0);
    }

    public function requestSync(): void
    {
        $this->authorize('update', $this->account);
        abort_unless($this->account->connector === ConnectorType::Mt5, 403);

        $this->account->forceFill(['sync_requested_at' => now()])->save();
        session()->flash('status', 'Sync requested. The bridge picks it up on its next check (within about '.config('tradepilot.mt5_bridge.poll_seconds').' seconds) while MetaTrader 5 is running.');
    }

    public function import(CsvTradeImporter $importer): void
    {
        $this->authorize('update', $this->account);
        $this->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'utcOffset' => ['required', 'integer', 'between:-12,14'],
        ], ['file.mimes' => 'Upload a .csv file.']);

        $run = $importer->import($this->account, $this->file->getRealPath(), (int) $this->utcOffset * 3600, $this->file->getClientOriginalName());
        $this->reset('file');
        $this->expandedRun = $run->public_id;

        session()->flash('status', "Import finished: {$run->created} new trades, {$run->skipped} skipped.");
    }

    public function toggleRun(string $publicId): void
    {
        $this->expandedRun = $this->expandedRun === $publicId ? null : $publicId;
    }

    public function render()
    {
        $this->account->refresh();

        return view('livewire.pages.accounts.sync', [
            'runs' => BrokerSyncRun::query()->where('trading_account_id', $this->account->id)->latest('started_at')->latest('id')->paginate(10),
            'isMt5' => $this->account->connector === ConnectorType::Mt5,
            'connected' => in_array($this->account->connection_status, [ConnectionStatus::Connected, ConnectionStatus::Error, ConnectionStatus::Pending], true),
            'rawDeals' => $this->account->rawDeals()->count(),
            'endpoint' => url(config('tradepilot.mt5_bridge.sync_endpoint')),
        ]);
    }
}
