<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachAiStatus;
use App\Enums\CoachPeriod;
use App\Enums\CoachReportStatus;
use App\Livewire\Pages\Coach\Index;
use App\Livewire\Pages\Coach\Show;
use App\Models\AiUsage;
use App\Models\Broker;
use App\Models\CoachReport;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\Coach\CoachModelException;
use App\Services\Coach\CoachService;
use App\Services\Coach\Contracts\CoachModel;
use Carbon\CarbonImmutable;
use Database\Seeders\BrokerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Support\FakeCoachModel;
use Tests\TestCase;

class CoachReportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private FakeCoachModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BrokerSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-11-25 12:00', 'UTC'));
        $this->user = $this->trader();
        Subscription::factory()->pro()->create(['user_id' => $this->user->id]);
        $this->fake();
    }

    private function fake(array $responses = [], bool $configured = true): FakeCoachModel
    {
        $this->model = new FakeCoachModel($responses, $configured);
        $this->app->instance(CoachModel::class, $this->model);

        return $this->model;
    }

    private function trader(): User
    {
        $user = User::factory()->create(['timezone' => 'UTC', 'base_currency' => 'USD']);
        $account = TradingAccount::factory()->create(['user_id' => $user->id, 'broker_id' => Broker::where('slug', 'exness')->value('id'), 'currency' => 'USD']);
        foreach ([['80', '2026-11-16 09:00'], ['-30', '2026-11-17 14:00'], ['45.50', '2026-11-18 15:00']] as [$net, $closed]) {
            Trade::factory()->create([
                'user_id' => $user->id, 'trading_account_id' => $account->id, 'symbol' => 'EURUSD', 'direction' => 'buy', 'status' => 'closed',
                'opened_at' => CarbonImmutable::parse($closed)->subHours(2), 'closed_at' => $closed,
                'profit' => $net, 'commission' => '0', 'swap' => '0', 'mistake_tags' => null, 'followed_plan' => null, 'emotion' => null,
            ]);
        }

        return $user;
    }

    private function generate(?User $user = null): CoachReport
    {
        $user ??= $this->user;
        $this->actingAs($user);

        return app(CoachService::class)->request($user, CoachPeriod::Weekly, CarbonImmutable::parse('2026-11-18'), 'USD')->refresh();
    }

    private function narrative(string $headline = 'Net 95.50 USD from 3 trades', array $extra = []): array
    {
        return array_merge([
            'headline' => $headline,
            'summary' => 'You closed 3 trades with a win rate of 66.67% and a net result of 95.50 USD.',
            'observations' => [['tone' => 'positive', 'area' => 'performance', 'title' => 'Two winners', 'detail' => 'Your average win was 62.75 USD.']],
            'suggestions' => [['area' => 'journal', 'title' => 'Journal every trade', 'detail' => 'Record emotions and plan adherence so the coach can spot patterns.']],
        ], $extra);
    }

    public function test_pro_user_gets_a_validated_ai_narrative_and_one_review_is_counted(): void
    {
        $this->fake([$this->narrative()]);
        $report = $this->generate();

        $this->assertSame(CoachReportStatus::Ready, $report->status);
        $this->assertSame(CoachAiStatus::Used, $report->ai_status);
        $this->assertSame('Net 95.50 USD from 3 trades', $report->ai_output['headline']);
        $this->assertSame('95.50', $report->facts['summary']['net_profit']);
        $this->assertSame(['fake', 'fake-model', 1200, 300], [$report->provider, $report->model, $report->input_tokens, $report->output_tokens]);
        $this->assertNotEmpty($report->insights['observations'] ?? $report->insights['suggestions']);

        // The model only received computed facts.
        $this->assertSame(3, $this->model->calls[0]['facts']['summary']['total']);
        $this->assertSame(['limit' => 50, 'used' => 1, 'remaining' => 49], app(CoachService::class)->allowance($this->user));
    }

    public function test_free_plan_gets_findings_without_calling_the_ai(): void
    {
        $free = $this->trader();
        $report = $this->generate($free);

        $this->assertSame(CoachReportStatus::Ready, $report->status);
        $this->assertSame(CoachAiStatus::PlanNotIncluded, $report->ai_status);
        $this->assertNull($report->ai_output);
        $this->assertSame('Profitable period: net 95.50 USD from 3 trades', $report->insights['headline']);
        $this->assertSame([], $this->model->calls);
        $this->assertSame(0, AiUsage::query()->withoutGlobalScopes()->count());
    }

    public function test_monthly_limit_is_enforced(): void
    {
        Plan::query()->where('slug', 'pro')->update(['limits' => json_encode(['trading_accounts' => 5, 'screenshots_per_trade' => 10, 'ai_reviews_per_month' => 1])]);
        Plan::flushCache();

        $this->fake([$this->narrative(), $this->narrative()]);
        $this->assertSame(CoachAiStatus::Used, $this->generate()->ai_status);
        $second = $this->generate(); // regenerate the same period

        $this->assertSame(CoachAiStatus::LimitReached, $second->ai_status);
        $this->assertNull($second->ai_output);
        $this->assertCount(1, $this->model->calls);

        // Usage from last month does not count.
        AiUsage::query()->update(['created_at' => '2026-10-31 23:00:00']);
        $this->assertSame(CoachAiStatus::Used, $this->generate()->ai_status);
    }

    public function test_invented_numbers_are_rejected_after_one_retry_and_not_counted(): void
    {
        $bad = $this->narrative('You made 999.99 USD this week');
        $this->fake([$bad, $bad]);
        $report = $this->generate();

        $this->assertSame(CoachAiStatus::Rejected, $report->ai_status);
        $this->assertNull($report->ai_output);
        $this->assertCount(2, $this->model->calls);
        $this->assertStringContainsString('999.99', $this->model->calls[1]['correction']);
        $this->assertSame('rejected', AiUsage::query()->value('status'));
        $this->assertSame(0, app(CoachService::class)->allowance($this->user)['used']);

        $this->actingAs($this->user)->get(route('coach.show', $report))->assertOk()
            ->assertSee('did not pass our accuracy checks')->assertDontSee('999.99');
    }

    public function test_retry_succeeds_when_the_second_answer_is_grounded(): void
    {
        $this->fake([$this->narrative('Net 1,234.00 USD'), $this->narrative()]);
        $report = $this->generate();

        $this->assertSame(CoachAiStatus::Used, $report->ai_status);
        $this->assertSame([2400, 600], [$report->input_tokens, $report->output_tokens]);
    }

    public function test_profit_promises_are_rejected(): void
    {
        $promise = $this->narrative('Net 95.50 USD', ['summary' => 'Keep this up and profits are guaranteed.']);
        $this->fake([$promise, $promise]);
        $this->assertSame(CoachAiStatus::Rejected, $this->generate()->ai_status);

        // A disclaimer is fine.
        $this->fake([$this->narrative('Net 95.50 USD', ['summary' => 'No strategy can guarantee profit, but your process is improving.'])]);
        $this->assertSame(CoachAiStatus::Used, $this->generate()->ai_status);
    }

    public function test_provider_errors_and_missing_configuration_fall_back_to_findings(): void
    {
        $this->fake([new CoachModelException('timeout', 'connection')]);
        $report = $this->generate();
        $this->assertSame([CoachReportStatus::Ready, CoachAiStatus::Failed], [$report->status, $report->ai_status]);
        $this->assertSame('failed', AiUsage::query()->value('status'));
        $this->assertSame(0, app(CoachService::class)->allowance($this->user)['used']);

        $this->fake([], configured: false);
        $this->assertSame(CoachAiStatus::NotConfigured, $this->generate()->ai_status);
    }

    public function test_empty_period_does_not_call_the_ai(): void
    {
        $this->actingAs($this->user);
        $report = app(CoachService::class)->request($this->user, CoachPeriod::Monthly, CarbonImmutable::parse('2026-05-01'), 'USD')->refresh();

        $this->assertSame(CoachAiStatus::NoTrades, $report->ai_status);
        $this->assertSame([], $this->model->calls);
    }

    public function test_generate_page_flow_validation_and_rate_limit(): void
    {
        $this->fake([$this->narrative()]);
        $this->actingAs($this->user);

        $page = Livewire::test(Index::class)
            ->assertSet('periodStart', '2026-11-16') // last complete week
            ->assertSee('AI reviews this month');

        $page->set('periodStart', '2020-01-06')->call('generate')->assertHasErrors(['periodStart']);
        $page->set('periodStart', '2026-11-16')->set('currency', 'JPY')->call('generate')->assertHasErrors(['currency']);

        $page->set('currency', 'USD')->call('generate')->assertHasNoErrors();
        $report = CoachReport::query()->firstOrFail();
        $page->assertRedirect(route('coach.show', $report));

        $this->get(route('coach.show', $report))->assertOk()
            ->assertSee('Net 95.50 USD from 3 trades')->assertSee('AI summary of your numbers')
            ->assertSee('By market session')->assertSee('not financial advice');
        $this->get(route('coach.index'))->assertOk()->assertSee('Week of 16 Nov 2026');

        RateLimiter::increment('coach:'.$this->user->id, amount: 10);
        Livewire::test(Index::class)->call('generate')->assertHasErrors(['periodStart']);
        $this->assertSame(1, CoachReport::query()->count());
    }

    public function test_working_report_polls_and_can_be_deleted(): void
    {
        $this->actingAs($this->user);
        $report = new CoachReport;
        $report->forceFill([
            'user_id' => $this->user->id, 'period_type' => CoachPeriod::Weekly, 'period_start' => '2026-11-16', 'period_end' => '2026-11-22',
            'currency' => 'USD', 'status' => CoachReportStatus::Processing, 'ai_status' => CoachAiStatus::None,
        ])->save();

        Livewire::test(Show::class, ['report' => $report])
            ->assertSee('Analysing your trades')->assertSeeHtml('wire:poll.2s="refreshStatus"')
            ->call('delete')->assertRedirect(route('coach.index'));
        $this->assertSame(0, CoachReport::query()->count());
    }

    public function test_reports_are_private_to_their_owner(): void
    {
        $mine = $this->generate();
        $other = $this->trader();
        $theirs = $this->generate($other);

        $this->actingAs($this->user);
        $this->get(route('coach.show', $theirs))->assertNotFound();
        $this->get(route('coach.index'))->assertOk()->assertDontSee($theirs->public_id)->assertSee($mine->public_id);

        // Facts never include the other user's trades.
        $this->assertSame(3, $theirs->facts['summary']['total']);
        $this->assertSame($other->id, $theirs->user_id);
    }

    public function test_coach_requires_login(): void
    {
        $this->get('/coach')->assertRedirect('/login');
    }
}
