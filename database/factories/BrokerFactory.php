<?php

namespace Database\Factories;

use App\Models\Broker;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Broker> */
class BrokerFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'name' => $name,
            'website' => fake()->url(),
            'supports_mt5' => true,
            'supports_proprietary_api' => false,
            'supports_csv' => true,
            'is_active' => true,
            'sort_order' => 100,
        ];
    }

    public function exness(): static
    {
        return $this->state(['slug' => 'exness', 'name' => 'Exness', 'website' => 'https://www.exness.com', 'supports_proprietary_api' => true, 'sort_order' => 1]);
    }

    public function xm(): static
    {
        return $this->state(['slug' => 'xm', 'name' => 'XM', 'website' => 'https://www.xm.com', 'sort_order' => 2]);
    }
}
