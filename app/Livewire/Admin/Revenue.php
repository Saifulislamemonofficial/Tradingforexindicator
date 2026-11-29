<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Services\Admin\AdminMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Revenue from verified payments (paid invoices), per currency and plan,
 * with the invoice list and a CSV export.
 */
#[Layout('components.layouts.app')]
#[Title('Revenue')]
class Revenue extends Component
{
    use RequiresAdmin, WithPagination;

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function range(string $from, string $to, string $tz): array
    {
        $parse = fn (string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? CarbonImmutable::createFromFormat('!Y-m-d', $d, $tz) : null;
        $start = $parse($from) ?? CarbonImmutable::now($tz)->startOfMonth();
        $end = ($parse($to) ?? CarbonImmutable::now($tz))->addDay()->startOfDay();
        if ($end <= $start) {
            $end = $start->addDay();
        }

        return [$start->utc(), $end->utc()];
    }

    public function render(AdminMetrics $metrics)
    {
        $tz = Auth::user()->timezone;
        [$start, $end] = self::range($this->from, $this->to, $tz);

        return view('livewire.admin.revenue', [
            'totals' => $metrics->revenue($start, $end),
            'byPlan' => $metrics->revenueByPlan($start, $end),
            'monthly' => $metrics->monthlyRevenue($tz),
            'mrr' => $metrics->mrr(),
            'invoices' => AdminMetrics::invoices()->with('user:id,name,email')
                ->where('paid_at', '>=', $start)->where('paid_at', '<', $end)
                ->latest('paid_at')->paginate(25),
            'start' => $start->setTimezone($tz),
            'end' => $end->setTimezone($tz)->subDay(),
            'tz' => $tz,
        ]);
    }
}
