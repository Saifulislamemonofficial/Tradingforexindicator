<?php

/*
|--------------------------------------------------------------------------
| TradePilot application configuration
|--------------------------------------------------------------------------
|
| Central, product-level settings. Broker integrations are declared here so
| the rest of the application never hard-codes broker capabilities.
|
| Rules enforced by design (see docs/ARCHITECTURE.md):
|  - MT5 brokers (Exness, XM, others) share ONE reusable MT5 integration.
|  - The Exness proprietary API is a separate, optional connector and is
|    never assumed to be available for an MT5 account.
|  - No public XM API is assumed to exist.
|  - CSV import is the fallback for every broker.
|  - Integrations are READ-ONLY. TradePilot never places or closes trades
|    and never stores broker trading passwords.
|
*/

return [

    'name' => env('APP_NAME', 'TradePilot'),

    'tagline' => 'Multi-Broker Trading Journal, Risk Management & AI Trading Coach',

    /*
    | Integration safety switches. These are hard product rules and are not
    | expected to change via environment variables.
    */
    'integrations' => [
        'read_only' => true,
        'allow_trade_execution' => false,
        'store_broker_trading_passwords' => false,
    ],

    /*
    | Connector types. A broker account is linked through exactly one of these.
    */
    'connectors' => [
        'mt5' => [
            'label' => 'MetaTrader 5 bridge',
            'description' => 'Reusable read-only MT5 integration (Python MetaTrader5 package or MQL5 EA bridge).',
        ],
        'exness_api' => [
            'label' => 'Exness proprietary API',
            'description' => 'Optional connector for Exness accounts that explicitly support it. Separate from MT5.',
            'optional' => true,
            // Not implemented yet. Stays disabled until the official API
            // integration is built and verified; MT5 accounts never fall back to it.
            'enabled' => (bool) env('TRADEPILOT_EXNESS_API_ENABLED', false),
        ],
        'csv' => [
            'label' => 'CSV import',
            'description' => 'Manual statement import. Available for every broker as a fallback.',
        ],
    ],

    /*
    | Trading platforms. Only MT5 has an automated bridge; MT4 uses CSV import.
    */
    'platforms' => [
        'mt5' => ['label' => 'MetaTrader 5', 'connectors' => ['mt5', 'exness_api', 'csv']],
        'mt4' => ['label' => 'MetaTrader 4', 'connectors' => ['csv']],
    ],

    /*
    | MT5 bridge (Phase 5). The bridge runs next to the trader's MT5 terminal
    | and pushes read-only data using a per-account token.
    */
    /*
    | Market analysis (Phase 13): price candles come from the user's own MT5
    | bridge/EA or a CSV upload. Suggestions are rule-based ideas, not advice.
    */
    'analysis' => [
        'bridge_candles' => 300,          // closed bars the bridge sends per series each time
        'bridge_interval_seconds' => 300, // how often the bridge sends candles
        'max_series_per_push' => 20,
        'max_candles_per_series' => 1000,
        'max_watchlist_symbols' => 10,
        'keep_candles' => 3000,           // newest bars kept per series
        'analyze_candles' => 400,         // newest bars used for one analysis
        'csv_max_rows' => 5000,
        'csv_max_kb' => 4096,
    ],

    'mt5_bridge' => [
        'types' => [
            'python' => 'Python (MetaTrader5 package)',
            'mql5_ea' => 'MQL5 Expert Advisor',
        ],
        'sync_endpoint' => '/api/v1/sync',
        // Reject bridge requests over plain HTTP (always on in production).
        'require_https' => (bool) env('TRADEPILOT_BRIDGE_REQUIRE_HTTPS', env('APP_ENV') === 'production'),
        'requests_per_minute' => (int) env('TRADEPILOT_BRIDGE_RATE_LIMIT', 30),
        'poll_seconds' => 30,
        'stale_after_minutes' => 15,
        'initial_history_days' => 365,
    ],

    /*
    | Broker symbol aliases mapped to TradePilot instrument symbols before
    | suffix matching (e.g. "GOLD" at some brokers is XAUUSD).
    */
    'symbol_aliases' => [
        'GOLD' => 'XAUUSD',
        'SILVER' => 'XAGUSD',
        'USTEC' => 'NAS100',
        'NDX100' => 'NAS100',
        'US100' => 'NAS100',
        'DJ30' => 'US30',
        'US500' => 'SPX500',
        'DE40' => 'GER40',
        'DAX40' => 'GER40',
        'FTSE100' => 'UK100',
    ],

    'currencies' => ['USD', 'USC', 'EUR', 'GBP', 'JPY', 'AUD', 'CAD', 'CHF', 'NZD', 'SGD', 'AED', 'INR', 'BDT', 'USDT'],

    /*
    | Supported brokers and the connectors each one may use.
    */
    'brokers' => [
        'exness' => [
            'name' => 'Exness',
            'connectors' => ['mt5', 'exness_api', 'csv'],
            // Suggested CSV statement time zone (hours from UTC); the user can change it on import.
            'server_utc_offset' => 0,
        ],
        'xm' => [
            'name' => 'XM',
            'connectors' => ['mt5', 'csv'],
            'server_utc_offset' => 2, // XM servers run on GMT+2 (GMT+3 during summer time)
        ],
        'other_mt5' => [
            'name' => 'Other MT5 broker',
            'connectors' => ['mt5', 'csv'],
        ],
    ],

    /*
    | SaaS plans. These are the DEFAULTS used to create the `plans` table rows
    | (PlanSeeder / migration); after that, prices and limits are edited by an
    | admin in /admin/plans and the database wins. Prices are DECIMAL strings;
    | a limit of null means unlimited. Every new user starts on Free.
    */
    'plans' => [
        'free' => [
            'name' => 'Free',
            'description' => 'Journal one account and learn the basics.',
            'price' => ['monthly' => '0.00', 'yearly' => '0.00'],
            'limits' => ['trading_accounts' => 1, 'screenshots_per_trade' => 2, 'ai_reviews_per_month' => 0],
            'features' => ['1 trading account', 'Manual journal and CSV import', 'Performance dashboard', '2 screenshots per trade'],
        ],
        'pro' => [
            'name' => 'Pro',
            'description' => 'For active traders with several accounts.',
            'price' => ['monthly' => '19.00', 'yearly' => '190.00'],
            'limits' => ['trading_accounts' => 5, 'screenshots_per_trade' => 10, 'ai_reviews_per_month' => 50],
            'features' => ['5 trading accounts', 'MT5 auto-sync', 'Excel and PDF reports', '10 screenshots per trade', '50 AI reviews a month'],
        ],
        'premium' => [
            'name' => 'Premium',
            'description' => 'Unlimited accounts and AI coaching.',
            'price' => ['monthly' => '49.00', 'yearly' => '490.00'],
            'limits' => ['trading_accounts' => null, 'screenshots_per_trade' => 25, 'ai_reviews_per_month' => null],
            'features' => ['Unlimited trading accounts', 'Everything in Pro', '25 screenshots per trade', 'Unlimited AI reviews'],
        ],
    ],

    /*
    | Limit keys an admin can configure, with labels for the UI.
    */
    'plan_limits' => [
        'trading_accounts' => 'Trading accounts',
        'screenshots_per_trade' => 'Screenshots per trade',
        'ai_reviews_per_month' => 'AI reviews per month',
    ],

    /*
    | Billing. The active provider is "offline": the customer pays by bKash,
    | Nagad, bank transfer etc. and submits the transaction reference; an
    | admin verifies it and approves. Nothing is ever confirmed
    | automatically. Online providers can be added as drivers later
    | (see docs/BILLING.md). Payment methods and their instructions are
    | platform settings edited in /admin/settings.
    */
    'billing' => [
        'provider' => env('BILLING_PROVIDER', 'offline'),
        // Days a paid plan keeps working after its period ends, before it
        // falls back to Free (gives time to renew).
        'grace_days' => (int) env('BILLING_GRACE_DAYS', 3),
        'proof_max_kb' => 5120,
    ],

    /*
    | AI trading coach. The coach always computes its findings from the user's
    | own trades; the AI provider only writes the narrative around those
    | numbers. provider: "anthropic" or "none" (findings only, no AI calls).
    | The AI narrative counts against the plan's ai_reviews_per_month.
    */
    'ai' => [
        'provider' => env('TRADEPILOT_AI_PROVIDER', 'anthropic'),
        'model' => env('TRADEPILOT_AI_MODEL') ?: 'claude-opus-5-5',
        'effort' => env('TRADEPILOT_AI_EFFORT', 'medium'),   // low | medium | high
        'max_tokens' => (int) env('TRADEPILOT_AI_MAX_TOKENS', 16000),
        'timeout' => (int) env('TRADEPILOT_AI_TIMEOUT', 180),  // seconds per request
        'anthropic_key' => env('ANTHROPIC_API_KEY'),
        // Report generations a user may start per hour (any plan).
        'generations_per_hour' => (int) env('TRADEPILOT_AI_GENERATIONS_PER_HOUR', 10),
    ],

    /*
    | Growth: referral / affiliate programme and email reminders.
    | Commissions are created only from paid invoices (an admin approved a
    | verified payment) and are held before they can be paid out.
    */
    'referrals' => [
        'enabled' => (bool) env('REFERRALS_ENABLED', true),
        'rate' => env('REFERRAL_COMMISSION_RATE', '20.00'),   // percent of each paid invoice
        'months' => (int) env('REFERRAL_COMMISSION_MONTHS', 12), // invoices within N months of sign-up earn commission
        'hold_days' => (int) env('REFERRAL_HOLD_DAYS', 14),      // before a commission can be approved
        'cookie_days' => 30,
        'min_payout' => env('REFERRAL_MIN_PAYOUT', '10.00'),
    ],

    'notifications' => [
        // Days before a paid plan ends when a renewal reminder is emailed.
        'renewal_reminder_days' => [7, 1],
    ],

    /*
    | Coach analysis thresholds.
    */
    'coach' => [
        // A trade opened within this many minutes after a losing trade closed
        // is checked for revenge trading.
        'revenge_window_minutes' => 30,
        // Without a max-trades-per-day risk rule, a day counts as overtrading
        // above max(this floor, 2 × the median trades per active day).
        'overtrading_floor' => 5,
        // Fewer closed trades than this: findings are flagged as a small sample.
        'min_sample' => 10,
        // A group (session, strategy, symbol) needs this many trades to be
        // named as best or worst.
        'min_group_trades' => 3,
    ],

];
