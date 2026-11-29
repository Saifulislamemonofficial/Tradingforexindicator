<?php

namespace App\Livewire\Pages\Screenshots;

use App\Enums\ScreenshotType;
use App\Models\TradeScreenshot;
use App\Models\TradingAccount;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Screenshot library: every chart screenshot across all trades, with
 * filters, captions, before/during/after labels and deletion.
 */
#[Layout('components.layouts.app')]
#[Title('Screenshots')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $account = '';

    #[Url(except: '')]
    public string $symbol = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['account', 'symbol', 'type', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('account', 'symbol', 'type', 'from', 'to');
        $this->resetPage();
    }

    public function updateCaption(string $publicId, string $caption): void
    {
        $shot = $this->find($publicId);
        $this->authorize('update', $shot);
        $caption = trim(mb_substr($caption, 0, 255));
        $shot->forceFill(['caption' => $caption === '' ? null : $caption])->save();
    }

    public function updateType(string $publicId, string $type): void
    {
        validator(['type' => $type], ['type' => ['required', Rule::enum(ScreenshotType::class)]])->validate();
        $shot = $this->find($publicId);
        $this->authorize('update', $shot);
        $shot->forceFill(['type' => $type])->save();
    }

    public function delete(string $publicId): void
    {
        $shot = $this->find($publicId);
        $this->authorize('delete', $shot);
        $shot->delete();
        session()->flash('status', 'Screenshot deleted.');
    }

    private function find(string $publicId): TradeScreenshot
    {
        return TradeScreenshot::query()->where('public_id', $publicId)->firstOrFail();
    }

    public function render()
    {
        $tz = Auth::user()->timezone ?: 'UTC';
        $day = fn (string $v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? CarbonImmutable::createFromFormat('!Y-m-d', $v, $tz) : null;
        $from = $day($this->from);
        $to = $day($this->to);

        $query = TradeScreenshot::query()
            ->whereHas('trade', function (Builder $t) use ($from, $to) {
                $t->when($this->account !== '', fn ($q) => $q->whereHas('tradingAccount', fn ($a) => $a->where('public_id', $this->account)))
                    ->when($this->symbol !== '', fn ($q) => $q->where('symbol', $this->symbol))
                    ->when($from, fn ($q) => $q->where('opened_at', '>=', $from->startOfDay()->utc()))
                    ->when($to, fn ($q) => $q->where('opened_at', '<=', $to->endOfDay()->utc()));
            })
            ->when(ScreenshotType::tryFrom($this->type), fn ($q, $type) => $q->where('type', $type->value));

        return view('livewire.pages.screenshots.index', [
            'shots' => (clone $query)->with('trade.tradingAccount')->latest('id')->paginate(24),
            'totalCount' => TradeScreenshot::query()->count(),
            'totalBytes' => (int) TradeScreenshot::query()->sum('size_bytes'),
            'accounts' => TradingAccount::query()->orderBy('name')->get(['id', 'public_id', 'name']),
            'symbols' => TradeScreenshot::query()->join('trades', 'trades.id', '=', 'trade_screenshots.trade_id')
                ->where('trades.user_id', Auth::id())->distinct()->orderBy('trades.symbol')->pluck('trades.symbol'),
            'types' => ScreenshotType::cases(),
        ]);
    }
}
