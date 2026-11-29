<?php

namespace App\Livewire\Pages\Coach;

use App\Enums\CoachPeriod;
use App\Models\CoachReport;
use App\Models\TradingAccount;
use App\Services\Coach\CoachService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * AI coach: pick a week or month, generate a report from the user's own
 * trades, and browse earlier reports.
 */
#[Layout('components.layouts.app')]
#[Title('AI Coach')]
class Index extends Component
{
    use WithPagination;

    public string $periodType = 'weekly';

    public string $periodStart = '';

    public string $currency = '';

    public function mount(): void
    {
        $this->periodStart = $this->defaultStart(CoachPeriod::Weekly);
        $this->currency = $this->currencies()[0] ?? '';
    }

    public function updatedPeriodType(): void
    {
        $this->periodStart = $this->defaultStart(CoachPeriod::tryFrom($this->periodType) ?? CoachPeriod::Weekly);
    }

    public function generate(CoachService $coach)
    {
        $period = CoachPeriod::tryFrom($this->periodType);
        $this->validate([
            'periodType' => ['required', Rule::enum(CoachPeriod::class)],
            'periodStart' => ['required', Rule::in(array_keys($this->periodOptions($period ?? CoachPeriod::Weekly)))],
            'currency' => ['required', Rule::in($this->currencies())],
        ], [
            'currency.required' => 'Add a trading account first.',
            'currency.in' => 'Choose one of your account currencies.',
            'periodStart.in' => 'Choose one of the listed periods.',
        ]);

        $user = Auth::user();
        $key = 'coach:'.$user->id;
        $max = (int) config('tradepilot.ai.generations_per_hour', 10);
        if (RateLimiter::tooManyAttempts($key, $max)) {
            $this->addError('periodStart', 'You have generated '.$max.' reports in the last hour. Please try again in '.ceil(RateLimiter::availableIn($key) / 60).' minutes.');

            return null;
        }
        RateLimiter::hit($key, 3600);

        $report = $coach->request($user, $period, CarbonImmutable::parse($this->periodStart), $this->currency);

        return $this->redirectRoute('coach.show', $report, navigate: true);
    }

    public function render(CoachService $coach)
    {
        $user = Auth::user();
        $period = CoachPeriod::tryFrom($this->periodType) ?? CoachPeriod::Weekly;

        return view('livewire.pages.coach.index', [
            'periodOptions' => $this->periodOptions($period),
            'currencies' => $this->currencies(),
            'allowance' => $coach->allowance($user),
            'aiAvailable' => $coach->aiAvailable(),
            'reports' => CoachReport::query()
                ->select(['id', 'public_id', 'user_id', 'period_type', 'period_start', 'period_end', 'currency', 'status', 'ai_status', 'insights', 'generated_at', 'updated_at'])
                ->latest('period_start')->latest('id')->paginate(10),
        ]);
    }

    /**
     * @return list<string>
     */
    private function currencies(): array
    {
        return TradingAccount::query()->distinct()->orderBy('currency')->pluck('currency')->all();
    }

    private function defaultStart(CoachPeriod $period): string
    {
        // The last complete period.
        $today = CarbonImmutable::now(Auth::user()->timezone ?: 'UTC');

        return $period->previousStart($period->start($today))->format('Y-m-d');
    }

    /**
     * Start date => label, newest first.
     *
     * @return array<string, string>
     */
    private function periodOptions(CoachPeriod $period): array
    {
        $current = $period->start(CarbonImmutable::now(Auth::user()->timezone ?: 'UTC'));
        $options = [];
        $start = $current;
        for ($i = 0; $i < ($period === CoachPeriod::Weekly ? 12 : 12); $i++) {
            $label = $period === CoachPeriod::Weekly
                ? $start->format('d M').' – '.$period->end($start)->format('d M Y')
                : $start->format('F Y');
            $options[$start->format('Y-m-d')] = $label.($i === 0 ? ' (in progress)' : '');
            $start = $period->previousStart($start);
        }

        return $options;
    }
}
