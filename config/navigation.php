<?php

/*
|--------------------------------------------------------------------------
| Application navigation
|--------------------------------------------------------------------------
|
| Sidebar navigation for the authenticated app shell. An item with a null
| `route` belongs to a later phase: it is rendered as disabled with a
| "Soon" badge so the information architecture is visible without shipping
| fake pages. `phase` documents which delivery phase owns the item.
|
| Icons map to resources/views/components/ui/icon.blade.php.
|
*/

return [

    [
        'heading' => 'Overview',
        'items' => [
            ['label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'home', 'phase' => 1],
            ['label' => 'Analytics', 'route' => null, 'icon' => 'chart-bar', 'phase' => null],
        ],
    ],

    [
        'heading' => 'Trading',
        'items' => [
            ['label' => 'Trading Accounts', 'route' => 'accounts.index', 'icon' => 'wallet', 'phase' => 3],
            ['label' => 'Trade Journal', 'route' => 'journal.index', 'icon' => 'book-open', 'phase' => 4],
            ['label' => 'Market Analysis', 'route' => 'analysis.index', 'icon' => 'arrow-trending-up', 'phase' => 13],
            ['label' => 'Strategies', 'route' => 'strategies.index', 'icon' => 'light-bulb', 'phase' => 7],
            ['label' => 'Screenshots', 'route' => 'screenshots.index', 'icon' => 'photo', 'phase' => 8],
            ['label' => 'Import trades', 'route' => 'imports.create', 'icon' => 'arrow-up-tray', 'phase' => 8],
            ['label' => 'Instruments', 'route' => 'instruments.index', 'icon' => 'scale', 'phase' => 4],
        ],
    ],

    [
        'heading' => 'Performance',
        'items' => [
            ['label' => 'Psychology', 'route' => 'psychology', 'icon' => 'face-smile', 'phase' => 7],
            ['label' => 'Risk Manager', 'route' => null, 'icon' => 'shield-check', 'phase' => null],
            ['label' => 'AI Coach', 'route' => 'coach.index', 'icon' => 'sparkles', 'phase' => 11],
            ['label' => 'Reports', 'route' => 'reports.index', 'icon' => 'document-chart-bar', 'phase' => 8],
        ],
    ],

    [
        'heading' => 'Account',
        'items' => [
            ['label' => 'Plan & billing', 'route' => 'billing.index', 'icon' => 'credit-card', 'phase' => 9],
            ['label' => 'Refer & earn', 'route' => 'referrals.index', 'icon' => 'gift', 'phase' => 12],
            ['label' => 'Support', 'route' => 'support.index', 'icon' => 'lifebuoy', 'phase' => 12],
            ['label' => 'Feedback', 'route' => 'feedback.index', 'icon' => 'chat-bubble', 'phase' => 12],
            ['label' => 'Settings', 'route' => 'settings.profile', 'icon' => 'cog', 'phase' => 1],
        ],
    ],

    // Shown only to administrators (`admin` => true).
    [
        'heading' => 'Admin',
        'admin' => true,
        'items' => [
            ['label' => 'Overview', 'route' => 'admin.dashboard', 'icon' => 'shield-check', 'phase' => 9],
            ['label' => 'Payments', 'route' => 'admin.payments.index', 'icon' => 'banknotes', 'phase' => 9],
            ['label' => 'Users', 'route' => 'admin.users.index', 'icon' => 'users', 'phase' => 9],
            ['label' => 'Subscriptions', 'route' => 'admin.subscriptions.index', 'icon' => 'credit-card', 'phase' => 9],
            ['label' => 'Plans', 'route' => 'admin.plans', 'icon' => 'rectangle-stack', 'phase' => 9],
            ['label' => 'Revenue', 'route' => 'admin.revenue', 'icon' => 'chart-bar', 'phase' => 9],
            ['label' => 'Business analytics', 'route' => 'admin.analytics', 'icon' => 'arrow-trending-up', 'phase' => 12],
            ['label' => 'Coupons', 'route' => 'admin.coupons', 'icon' => 'tag', 'phase' => 12],
            ['label' => 'Referrals', 'route' => 'admin.referrals', 'icon' => 'gift', 'phase' => 12],
            ['label' => 'Support tickets', 'route' => 'admin.support.index', 'icon' => 'lifebuoy', 'phase' => 12],
            ['label' => 'Feedback', 'route' => 'admin.feedback', 'icon' => 'chat-bubble', 'phase' => 12],
            ['label' => 'Platform settings', 'route' => 'admin.settings', 'icon' => 'cog', 'phase' => 9],
        ],
    ],

];
