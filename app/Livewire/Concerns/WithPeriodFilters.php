<?php

namespace App\Livewire\Concerns;

use App\Models\TradingAccount;
use App\Services\Analytics\PerformanceFilters;
use Livewire\Attributes\Url;

/**
 * Account, date range and currency filters (URL-bound) for the strategy and
 * psychology pages. Values are validated the same way as on the dashboard.
 */
trait WithPeriodFilters
{
    #[Url(except: '')]
    public string $account = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: '')]
    public string $currency = '';

    public function clearFilters(): void
    {
        $this->reset('account', 'from', 'to', 'currency');
    }

    protected function periodFilters(?string $strategy = null): PerformanceFilters
    {
        $date = fn (string $v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;

        return new PerformanceFilters(
            account: $this->account ?: null,
            from: $date($this->from),
            to: $date($this->to),
            strategy: $strategy,
            currency: preg_match('/^[A-Z]{3,4}$/', $this->currency) ? $this->currency : null,
        );
    }

    protected function accountOptions()
    {
        return TradingAccount::query()->orderBy('name')->get(['id', 'public_id', 'name', 'currency']);
    }
}
