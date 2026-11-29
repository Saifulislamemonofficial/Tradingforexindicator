<?php

namespace App\Livewire\Pages\Journal;

use App\Enums\AssetClass;
use App\Models\Broker;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\TradingStrategy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Trade journal')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $account = '';

    #[Url(except: '')]
    public string $broker = '';

    #[Url(except: '')]
    public string $assetClass = '';

    #[Url(except: '')]
    public string $direction = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $result = '';

    #[Url(except: '')]
    public string $strategy = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: 'opened_at')]
    public string $sort = 'opened_at';

    #[Url(except: 'desc')]
    public string $dir = 'desc';

    // Locked: a client-chosen page size could load every trade at once.
    #[Locked]
    public int $perPage = 15;

    private const SORTABLE = ['opened_at', 'closed_at', 'symbol', 'volume', 'net_profit', 'r_multiple'];

    public function updating(string $property): void
    {
        if ($property !== 'page') {
            $this->resetPage();
        }
    }

    public function sortBy(string $column): void
    {
        if (! in_array($column, self::SORTABLE, true)) {
            return;
        }

        $this->dir = $this->sort === $column && $this->dir === 'desc' ? 'asc' : 'desc';
        $this->sort = $column;
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'account', 'broker', 'assetClass', 'direction', 'status', 'result', 'strategy', 'from', 'to');
        $this->resetPage();
    }

    /**
     * The filtered query. Tenant scope keeps it to the user's own trades.
     */
    public function query(): Builder
    {
        $tz = Auth::user()->timezone;
        $search = trim($this->search);

        return Trade::query()
            ->with(['tradingAccount.broker', 'strategy'])
            ->withCount('screenshots')
            ->when($search !== '', fn (Builder $q) => $q->where(function (Builder $q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where('symbol', 'like', $like)
                    ->orWhere('broker_ticket', 'like', $like)
                    ->orWhere('entry_reason', 'like', $like)
                    ->orWhere('exit_reason', 'like', $like)
                    ->orWhere('mistakes', 'like', $like)
                    ->orWhere('lessons_learned', 'like', $like)
                    ->orWhere('personal_notes', 'like', $like);
            }))
            ->when($this->account !== '', fn (Builder $q) => $q->whereHas('tradingAccount', fn ($a) => $a->where('public_id', $this->account)))
            ->when($this->broker !== '', fn (Builder $q) => $q->whereHas('tradingAccount', fn ($a) => $a->where('broker_id', (int) $this->broker)))
            ->when($this->assetClass !== '', fn (Builder $q) => $q->where('asset_class', $this->assetClass))
            ->when(in_array($this->direction, ['buy', 'sell'], true), fn (Builder $q) => $q->where('direction', $this->direction))
            ->when(in_array($this->status, ['open', 'closed'], true), fn (Builder $q) => $q->where('status', $this->status))
            ->when($this->result === 'win', fn (Builder $q) => $q->closed()->where('net_profit', '>', 0))
            ->when($this->result === 'loss', fn (Builder $q) => $q->closed()->where('net_profit', '<', 0))
            ->when($this->result === 'breakeven', fn (Builder $q) => $q->closed()->where('net_profit', '=', 0))
            ->when($this->strategy !== '', fn (Builder $q) => $q->whereHas('strategy', fn ($s) => $s->where('public_id', $this->strategy)))
            ->when($this->validDate($this->from), fn (Builder $q) => $q->where('opened_at', '>=', CarbonImmutable::parse($this->from, $tz)->startOfDay()->utc()))
            ->when($this->validDate($this->to), fn (Builder $q) => $q->where('opened_at', '<=', CarbonImmutable::parse($this->to, $tz)->endOfDay()->utc()))
            ->orderBy(in_array($this->sort, self::SORTABLE, true) ? $this->sort : 'opened_at', $this->dir === 'asc' ? 'asc' : 'desc')
            ->orderByDesc('id');
    }

    private function validDate(string $value): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
    }

    public function render()
    {
        return view('livewire.pages.journal.index', [
            'trades' => $this->query()->paginate($this->perPage),
            'accounts' => TradingAccount::query()->orderBy('name')->get(['id', 'public_id', 'name']),
            'brokers' => Broker::query()->active()->get(['id', 'name']),
            'strategies' => TradingStrategy::query()->orderBy('name')->get(['id', 'public_id', 'name']),
            'assetClasses' => AssetClass::cases(),
            'hasAccounts' => TradingAccount::query()->exists(),
        ]);
    }
}
