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
        ],
        'csv' => [
            'label' => 'CSV import',
            'description' => 'Manual statement import. Available for every broker as a fallback.',
        ],
    ],

    /*
    | Supported brokers and the connectors each one may use.
    */
    'brokers' => [
        'exness' => [
            'name' => 'Exness',
            'connectors' => ['mt5', 'exness_api', 'csv'],
        ],
        'xm' => [
            'name' => 'XM',
            'connectors' => ['mt5', 'csv'],
        ],
        'other_mt5' => [
            'name' => 'Other MT5 broker',
            'connectors' => ['mt5', 'csv'],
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
