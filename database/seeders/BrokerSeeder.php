<?php

namespace Database\Seeders;

use App\Models\Broker;
use Illuminate\Database\Seeder;

/**
 * Reference broker catalogue. Safe to run in every environment (idempotent).
 * Capabilities follow the product rules: MT5 + CSV for all; the proprietary
 * API flag is set only for Exness; no XM API is assumed.
 */
class BrokerSeeder extends Seeder
{
    public function run(): void
    {
        $brokers = [
            ['slug' => 'exness', 'name' => 'Exness', 'website' => 'https://www.exness.com', 'supports_mt5' => true, 'supports_proprietary_api' => true, 'supports_csv' => true, 'sort_order' => 1],
            ['slug' => 'xm', 'name' => 'XM', 'website' => 'https://www.xm.com', 'supports_mt5' => true, 'supports_proprietary_api' => false, 'supports_csv' => true, 'sort_order' => 2],
            ['slug' => 'other-mt5', 'name' => 'Other MT5 broker', 'website' => null, 'supports_mt5' => true, 'supports_proprietary_api' => false, 'supports_csv' => true, 'sort_order' => 99],
        ];

        foreach ($brokers as $broker) {
            Broker::query()->updateOrCreate(['slug' => $broker['slug']], $broker + ['is_active' => true]);
        }
    }
}
