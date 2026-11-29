<?php

namespace Database\Seeders;

use App\Actions\ProvisionNewUser;
use App\Enums\AccountType;
use App\Enums\BillingCycle;
use App\Enums\ConnectionStatus;
use App\Enums\ConnectorType;
use App\Enums\MarketSession;
use App\Enums\NoteType;
use App\Enums\PaymentRequestStatus;
use App\Enums\Platform;
use App\Enums\ScreenshotType;
use App\Enums\TradeDirection;
use App\Enums\TradeSource;
use App\Enums\TradeStatus;
use App\Models\ActivityLog;
use App\Models\Broker;
use App\Models\Coupon;
use App\Models\Instrument;
use App\Models\PaymentRequest;
use App\Models\Plan;
use App\Models\RiskSetting;
use App\Models\Trade;
use App\Models\TradeScreenshot;
use App\Models\TradingAccount;
use App\Models\TradingNote;
use App\Models\TradingSession;
use App\Models\TradingStrategy;
use App\Models\User;
use App\Services\Billing\SubscriptionManager;
use App\Services\Growth\FeedbackService;
use App\Services\Growth\ReferralService;
use App\Services\Growth\SupportService;
use App\Services\PlatformSettings;
use App\Support\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Database\Support\MarketData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Realistic, deterministic demo data for local development and demos.
 * Never runs in production (see DatabaseSeeder).
 *
 * Every number is internally consistent: trade P&L is derived from price
 * moves and contract sizes, and account balances equal the initial balance
 * plus the sum of closed trades' net profit.
 */
class DemoDataSeeder extends Seeder
{
    public const DEMO_EMAIL = 'demo@tradepilot.test';

    public const ADMIN_EMAIL = 'admin@tradepilot.test';

    public const DEMO_PASSWORD = 'DemoTrader2026';

    public function run(ProvisionNewUser $provision): void
    {
        mt_srand(2026);
        fake()->seed(2026);

        DB::transaction(function () use ($provision) {
            $admin = $this->seedUser('Platform Admin', self::ADMIN_EMAIL, 'Asia/Dhaka', $provision);
            $admin->forceFill(['is_admin' => true])->save();
            $this->seedBillingSettings();

            $demo = $this->seedUser('Rahim Ahmed', self::DEMO_EMAIL, 'Asia/Dhaka', $provision);
            $this->seedTradingData($demo, tradeDays: 45);
            // Pro plan bought through the real offline flow: request, then admin approval.
            $this->seedPayment($demo, $admin, 'pro', 'monthly', 'bkash', 'DEMO8K2L5Q1X', approve: true);

            // A second tenant, so isolation can be checked by logging in as each.
            $other = $this->seedUser('Sarah Collins', 'sarah@tradepilot.test', 'Europe/London', $provision);
            // Sarah signed up through Rahim's referral link. A commission is
            // only created if an admin approves her payment (real flow).
            app(ReferralService::class)->attach($other, $demo->ensureReferralCode());
            $this->seedTradingData($other, tradeDays: 12, xm: false);
            // A payment waiting in the admin queue.
            $this->seedPayment($other, $admin, 'premium', 'yearly', 'bank', 'DEMO-BANK-20261128', approve: false);

            $this->seedGrowth($demo, $other, $admin);
        });
    }

    /**
     * Phase 12 demo content: a launch coupon, a support conversation and a
     * few feedback items, all created through the real services.
     */
    private function seedGrowth(User $demo, User $other, User $admin): void
    {
        $coupon = new Coupon;
        $coupon->forceFill([
            'code' => 'LAUNCH20', 'description' => 'Demo launch offer', 'type' => 'percent', 'value' => '20.00',
            'max_redemptions' => 100, 'max_per_user' => 1, 'is_active' => true, 'created_by' => $admin->id,
            'expires_at' => now()->addMonths(2),
        ])->save();

        $support = app(SupportService::class);
        $ticket = $support->open($demo, 'XM account stopped syncing', 'sync', 'My XM MT5 account has not synced since yesterday. The bridge says "token rejected".');
        $support->staffReply($ticket, $admin, 'The token was regenerated on the account page, so the bridge needs the new one. Open Accounts, then Sync, copy the new token into the bridge config and restart it.');

        $feedback = app(FeedbackService::class);
        $a = $feedback->submit($demo, 'feature', 'Telegram alerts when a risk rule is broken', 'Send a Telegram message when I go over my daily loss limit or max trades per day.');
        $b = $feedback->submit($other, 'feature', 'cTrader account sync', 'Many prop firms use cTrader. A read-only cTrader connector would help.');
        $feedback->submit($other, 'improvement', 'Dark mode for printed PDF reports', 'The PDF report is always light; an option for a dark version would be nice on screen.');
        $feedback->toggleVote($a, $other);
        $feedback->updateStatus($b, $admin, 'planned', 'We are looking at the cTrader Open API for a read-only connector.');
    }

    /**
     * Demo payment methods (local only). Real numbers are entered by the
     * owner in /admin/settings.
     */
    private function seedBillingSettings(): void
    {
        $settings = app(PlatformSettings::class);
        $methods = PlatformSettings::defaults()['payment_methods'];
        $methods[0]['account'] = '01700-000000 (demo number)';
        $methods[0]['enabled'] = true;
        $methods[2]['account'] = 'Demo Bank · TradePilot Ltd · 0000000000 (demo)';
        $methods[2]['enabled'] = true;
        $settings->set('payment_methods', $methods);
        $settings->set('support_email', 'support@tradepilot.test');
    }

    private function seedPayment(User $user, User $admin, string $plan, string $cycle, string $method, string $reference, bool $approve): void
    {
        $model = Plan::forSlug($plan);
        $request = new PaymentRequest([
            'plan' => $plan, 'billing_cycle' => $cycle, 'method' => $method, 'reference' => $reference,
            'paid_on' => now()->subDay()->toDateString(),
        ]);
        $request->user_id = $user->id;
        $request->amount = $model->price(BillingCycle::from($cycle));
        $request->currency = $model->currency;
        $request->status = PaymentRequestStatus::Pending;
        $request->save();

        if ($approve) {
            app(SubscriptionManager::class)->approve($request, $admin, 'Found in bKash statement (demo).');
        }
    }

    private function seedUser(string $name, string $email, string $timezone, ProvisionNewUser $provision): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->fill(['name' => $name, 'password' => self::DEMO_PASSWORD, 'timezone' => $timezone, 'base_currency' => 'USD']);
        $user->email_verified_at = now();
        $user->save();

        $provision->handle($user);

        return $user;
    }

    private function seedTradingData(User $user, int $tradeDays, bool $xm = true): void
    {
        $exness = Broker::query()->where('slug', 'exness')->firstOrFail();
        $xmBroker = Broker::query()->where('slug', 'xm')->firstOrFail();

        $accounts = [$this->account($user, $exness, 'Exness Standard', 'Exness-MT5Real8', AccountType::Live, '5000.00', 500)];
        if ($xm) {
            $accounts[] = $this->account($user, $xmBroker, 'XM Demo', 'XMGlobal-MT5 2', AccountType::Demo, '10000.00', 1000);
        }

        $strategies = collect([
            ['London Breakout', 'Trade the break of the Asian range at the London open.', 'Close above/below Asian range on M15 with volume.', 'TP at 2R or end of London session.', 'M15', ['EURUSD', 'GBPUSD']],
            ['Gold Trend Pullback', 'Buy pullbacks to the H1 50 EMA in an H4 uptrend (and vice versa).', 'Bullish engulfing at EMA zone.', 'SL below swing low, TP at prior high.', 'H1', ['XAUUSD']],
            ['NY Reversal', 'Fade exhausted moves into key levels during New York.', 'Rejection wick at daily level + RSI divergence.', 'Partial at 1R, trail remainder.', 'M5', ['USDJPY', 'BTCUSD', 'EURUSD']],
        ])->map(function (array $s) use ($user) {
            $strategy = new TradingStrategy(['name' => $s[0], 'description' => $s[1], 'entry_rules' => $s[2], 'exit_rules' => $s[3], 'timeframe' => $s[4], 'symbols' => $s[5]]);
            $strategy->user_id = $user->id;
            $strategy->save();

            return $strategy;
        });

        $ticket = 400_000_000 + $user->id * 1_000_000;
        $day = CarbonImmutable::now('UTC')->subDays($tradeDays + 20)->startOfDay();
        $daysSeeded = 0;

        while ($daysSeeded < $tradeDays) {
            $day = $day->addDay();
            if ($day->isWeekend() || $day->isFuture()) {
                continue;
            }
            $daysSeeded++;

            $account = $accounts[array_rand($accounts)];
            $marketSession = fake()->randomElement([MarketSession::London, MarketSession::NewYork, MarketSession::LondonNewYorkOverlap]);
            $startHour = ['london' => 7, 'new_york' => 13, 'london_new_york_overlap' => 12][$marketSession->value];
            $start = $day->setTime($startHour, mt_rand(0, 45));

            $session = new TradingSession([
                'trading_account_id' => $account->id,
                'session_date' => $day->toDateString(),
                'market_session' => $marketSession,
                'started_at' => $start,
                'ended_at' => $start->addMinutes(mt_rand(90, 240)),
                'pre_session_plan' => fake()->randomElement([
                    'Wait for London range break on EURUSD. Max 2 trades.',
                    'CPI today: no trades 30 min before release. Focus on gold pullbacks.',
                    'Bias bullish XAUUSD above 2600. Only A+ setups.',
                    'Choppy Asian session. Trade only clean breaks.',
                ]),
                'post_session_review' => fake()->randomElement([
                    'Followed the plan. Patience paid off.',
                    'Entered early before confirmation. Need to wait for candle close.',
                    'Moved stop to breakeven too soon and got stopped out.',
                    'Good discipline, stopped after daily target.',
                ]),
                'mood_before' => mt_rand(2, 5),
                'mood_after' => mt_rand(1, 5),
                'discipline_rating' => mt_rand(2, 5),
            ]);
            $session->user_id = $user->id;
            $session->save();

            $tradesToday = mt_rand(1, 3);
            for ($i = 0; $i < $tradesToday; $i++) {
                $strategy = $strategies->random();
                $symbol = fake()->randomElement($strategy->symbols);
                $direction = fake()->randomElement(TradeDirection::cases());
                $volume = $symbol === 'BTCUSD' ? fake()->randomElement(['0.02', '0.05', '0.10']) : fake()->randomElement(['0.02', '0.05', '0.10', '0.15', '0.20']);
                $data = MarketData::simulate($symbol, $direction, $volume, mt_rand(1, 100) <= 50);
                $opened = $start->addMinutes(15 + $i * 50 + mt_rand(0, 20));
                $closed = $opened->addMinutes(mt_rand(10, 180));
                $swap = $closed->toDateString() !== $opened->toDateString() ? Decimal::sum([(string) (mt_rand(-150, 40) / 100)]) : '0.00';

                $trade = new Trade([
                    'trading_account_id' => $account->id,
                    'trading_strategy_id' => $strategy->id,
                    'trading_session_id' => $session->id,
                    'broker_ticket' => (string) (++$ticket),
                    'position_id' => (string) $ticket,
                    'symbol' => $symbol,
                    'direction' => $direction,
                    'status' => TradeStatus::Closed,
                    'source' => TradeSource::Mt5,
                    'volume' => $volume,
                    'open_price' => $data['open_price'],
                    'close_price' => $data['close_price'],
                    'stop_loss' => $data['stop_loss'],
                    'take_profit' => $data['take_profit'],
                    'opened_at' => $opened,
                    'closed_at' => $closed,
                    'commission' => $data['commission'],
                    'swap' => $swap,
                    'profit' => $data['profit'],
                    'risk_amount' => $data['risk_amount'],
                    'rating' => mt_rand(2, 5),
                    'entry_reason' => fake()->randomElement(['Break and retest of the Asian range high.', 'Bullish engulfing at the H1 50 EMA in an uptrend.', 'Rejection wick at the daily level with RSI divergence.', 'Liquidity sweep of the previous day low.']),
                    'exit_reason' => fake()->randomElement(['Take profit hit.', 'Stop loss hit.', 'Closed manually before news.', 'Trailing stop triggered.']),
                    'tags' => fake()->randomElements(['a-plus-setup', 'news', 'trend', 'counter-trend', 'early-entry', 'moved-sl', 'followed-plan'], mt_rand(1, 2)),
                ] + $this->psychology());
                $trade->user_id = $user->id;
                $this->attachInstrument($trade);
                $trade->save();

                if (mt_rand(1, 100) <= 25) {
                    $this->note($user, $trade, $session);
                }
                if (mt_rand(1, 100) <= 12) {
                    $this->screenshot($user, $trade);
                }
            }
        }

        // Currently open positions (floating P&L reflected in equity).
        foreach ($accounts as $account) {
            $symbol = 'XAUUSD';
            $direction = TradeDirection::Buy;
            $data = MarketData::simulate($symbol, $direction, '0.10', true);
            $trade = new Trade([
                'trading_account_id' => $account->id,
                'broker_ticket' => (string) (++$ticket),
                'symbol' => $symbol,
                'direction' => $direction,
                'status' => TradeStatus::Open,
                'source' => TradeSource::Mt5,
                'volume' => '0.10',
                'open_price' => $data['open_price'],
                'stop_loss' => $data['stop_loss'],
                'take_profit' => $data['take_profit'],
                'opened_at' => now()->subHours(3),
                'profit' => MarketData::floatingProfit($symbol, $direction, '0.10', $data['open_price'], $data['close_price']),
            ]);
            $trade->user_id = $user->id;
            $this->attachInstrument($trade);
            $trade->save();
        }

        foreach ($accounts as $account) {
            $this->refreshBalances($account);
        }

        // Standalone journal notes.
        foreach ([
            [NoteType::Lesson, 'Stop trading after two losses', 'Every time I took a third trade after two losses, it was revenge trading. Hard stop at two losses per day.', true],
            [NoteType::Idea, 'Track gold behaviour around US data', 'XAUUSD often spikes and reverses within 15 minutes of CPI/NFP. Consider waiting for the retest.', false],
            [NoteType::Review, 'Weekly review', 'Best results came from the London Breakout. NY Reversal trades were mostly impulsive.', false],
        ] as [$type, $title, $body, $pinned]) {
            $note = new TradingNote(['type' => $type, 'title' => $title, 'body' => $body, 'is_pinned' => $pinned]);
            $note->user_id = $user->id;
            $note->save();
        }

        // Per-account risk override for the live account.
        $override = new RiskSetting([
            'trading_account_id' => $accounts[0]->id,
            'max_risk_per_trade_percent' => '0.50',
            'max_daily_loss_percent' => '2.00',
            'max_weekly_loss_percent' => '4.00',
            'max_drawdown_percent' => '8.00',
            'max_open_trades' => 2,
            'max_trades_per_day' => 3,
            'min_risk_reward_ratio' => '2.00',
        ]);
        $override->user_id = $user->id;
        $override->save();

        foreach (range(1, 5) as $i) {
            ActivityLog::query()->withoutGlobalScopes()->create([
                'user_id' => $user->id,
                'event' => 'auth.login',
                'ip_address' => '203.0.113.'.mt_rand(1, 254),
                'user_agent' => 'Mozilla/5.0 (Demo seed)',
                'created_at' => now()->subDays($i * 3),
            ]);
        }
    }

    /**
     * Link the trade to its instrument spec and store pips.
     */
    private function attachInstrument(Trade $trade): void
    {
        $instrument = Instrument::query()->whereNull('user_id')->where('symbol', $trade->symbol)->first();
        if (! $instrument) {
            return;
        }

        $trade->instrument_id = $instrument->id;
        $trade->asset_class = $instrument->asset_class;

        if ($trade->close_price !== null) {
            $sign = $trade->direction === TradeDirection::Buy ? 1 : -1;
            $trade->pips = (string) BigDecimal::of($trade->close_price)->minus($trade->open_price)->multipliedBy($sign)
                ->dividedBy(BigDecimal::of((string) $instrument->pip_size), 2, RoundingMode::HALF_UP);
        }
    }

    private function account(User $user, Broker $broker, string $name, string $server, AccountType $type, string $balance, int $leverage): TradingAccount
    {
        $account = new TradingAccount([
            'broker_id' => $broker->id,
            'name' => $name,
            'account_number' => (string) mt_rand(10_000_000, 99_999_999),
            'server' => $server,
            'platform' => Platform::Mt5,
            'connector' => ConnectorType::Mt5,
            'account_type' => $type,
            'currency' => 'USD',
            'leverage' => $leverage,
            'initial_balance' => $balance,
            'current_balance' => $balance,
            'current_equity' => $balance,
        ]);
        $account->user_id = $user->id;
        $account->bridge_type = 'python';
        $account->save();

        // Simulate an MT5 bridge that is already set up (token hash only).
        $account->issueSyncToken();
        $account->forceFill([
            'connection_status' => ConnectionStatus::Connected,
            'connected_at' => now()->subDays(50),
            'last_synced_at' => now()->subMinutes(mt_rand(2, 30)),
        ])->save();

        return $account;
    }

    /**
     * balance = initial + Σ net_profit(closed); equity = balance + Σ net_profit(open).
     */
    private function refreshBalances(TradingAccount $account): void
    {
        $closed = Trade::query()->ownedBy($account->user_id)->where('trading_account_id', $account->id)->closed()->pluck('net_profit');
        $open = Trade::query()->ownedBy($account->user_id)->where('trading_account_id', $account->id)->open()->pluck('net_profit');

        $balance = Decimal::sum([$account->initial_balance, ...$closed->all()]);
        $account->forceFill([
            'current_balance' => $balance,
            'current_equity' => Decimal::sum([$balance, ...$open->all()]),
        ])->save();
    }

    private function note(User $user, Trade $trade, TradingSession $session): void
    {
        $win = Decimal::compare($trade->net_profit, '0') > 0;
        $note = new TradingNote([
            'trade_id' => $trade->id,
            'trading_session_id' => $session->id,
            'type' => $win ? NoteType::Lesson : NoteType::Mistake,
            'title' => $win ? "Clean {$trade->symbol} execution" : "{$trade->symbol}: what went wrong",
            'body' => $win
                ? 'Waited for confirmation and let the trade reach target without interfering.'
                : fake()->randomElement(['Entered before the candle closed.', 'Ignored higher-timeframe resistance.', 'Position size too large for the stop distance.', 'Traded into high-impact news.']),
        ]);
        $note->user_id = $user->id;
        $note->save();
    }

    /**
     * Writes a small generated chart image to the private disk so screenshot
     * rows always point at a real file.
     */
    private function screenshot(User $user, Trade $trade): void
    {
        $path = TradeScreenshot::directoryFor($user).'/'.$trade->public_id.'.png';
        $png = $this->renderChartPng();
        Storage::disk('local')->put($path, $png);

        $shot = new TradeScreenshot([
            'trade_id' => $trade->id,
            'type' => ScreenshotType::Before,
            'disk' => 'local',
            'path' => $path,
            'original_name' => strtolower($trade->symbol).'-entry.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen($png),
            'caption' => "{$trade->symbol} {$trade->direction->value} entry",
        ]);
        $shot->user_id = $user->id;
        $shot->save();
    }

    private function renderChartPng(): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            // 1x1 transparent PNG fallback when GD is unavailable.
            return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        }

        $w = 640;
        $h = 360;
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 15, 23, 42));
        $grid = imagecolorallocate($img, 30, 41, 59);
        for ($x = 0; $x < $w; $x += 64) {
            imageline($img, $x, 0, $x, $h, $grid);
        }
        for ($y = 0; $y < $h; $y += 45) {
            imageline($img, 0, $y, $w, $y, $grid);
        }

        $up = imagecolorallocate($img, 16, 185, 129);
        $down = imagecolorallocate($img, 244, 63, 94);
        $price = $h / 2;
        for ($x = 8; $x < $w - 8; $x += 12) {
            $open = $price;
            $price = max(30, min($h - 30, $price + mt_rand(-18, 18)));
            $color = $price <= $open ? $up : $down;
            imageline($img, $x + 4, (int) min($open, $price) - mt_rand(2, 10), $x + 4, (int) max($open, $price) + mt_rand(2, 10), $color);
            imagefilledrectangle($img, $x, (int) min($open, $price), $x + 8, (int) max($open, $price) + 1, $color);
        }

        ob_start();
        imagepng($img);
        imagedestroy($img);

        return (string) ob_get_clean();
    }

    /**
     * Demo psychology entries (about 70% of trades journaled).
     *
     * @return array<string, mixed>
     */
    private function psychology(): array
    {
        if (mt_rand(1, 100) > 70) {
            return [];
        }

        $followed = mt_rand(1, 100) <= 70;

        return [
            'emotion' => fake()->randomElement(['calm', 'confident', 'fearful', 'greedy', 'impatient', 'neutral']),
            'emotion_after' => fake()->randomElement(['calm', 'confident', 'frustrated', 'euphoric', 'neutral', 'anxious']),
            'confidence' => mt_rand(3, 9),
            'followed_plan' => $followed,
            'mistake_tags' => $followed ? null : fake()->randomElements(['fomo', 'moved_stop_loss', 'early_exit', 'oversized', 'revenge_trade', 'chased_entry'], mt_rand(1, 2)),
            'lessons_learned' => mt_rand(1, 100) <= 30 ? fake()->randomElement(['Wait for the candle close before entering.', 'Respect the stop loss, the setup was invalidated.', 'Size down after two losses in a row.', 'No trades in the 15 minutes before red-folder news.']) : null,
        ];
    }
}
