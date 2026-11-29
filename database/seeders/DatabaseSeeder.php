<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Reference data always; demo users and trades only outside production.
     */
    public function run(): void
    {
        $this->call([BrokerSeeder::class, InstrumentSeeder::class]);

        if (! app()->isProduction()) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
