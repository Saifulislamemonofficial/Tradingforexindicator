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
    | SaaS plans. Prices are DECIMAL strings; limits of null mean unlimited.
    | Every new user starts on the Free plan.
    */
    'plans' => [
        'free' => [
            'name' => 'Free',
            'price' => ['monthly' => '0.00', 'yearly' => '0.00'],
            'limits' => ['trading_accounts' => 1, 'screenshots_per_trade' => 2, 'ai_reviews_per_month' => 0],
        ],
        'pro' => [
            'name' => 'Pro',
            'price' => ['monthly' => '19.00', 'yearly' => '190.00'],
            'limits' => ['trading_accounts' => 5, 'screenshots_per_trade' => 10, 'ai_reviews_per_month' => 50],
        ],
        'elite' => [
            'name' => 'Elite',
            'price' => ['monthly' => '49.00', 'yearly' => '490.00'],
            'limits' => ['trading_accounts' => null, 'screenshots_per_trade' => 25, 'ai_reviews_per_month' => null],
        ],
    ],

    /*
    | AI coach provider (configurable). Implemented in a later phase.
    */
    'ai' => [
        'provider' => env('TRADEPILOT_AI_PROVIDER', 'anthropic'),
        'model' => env('TRADEPILOT_AI_MODEL'),
    ],

];
