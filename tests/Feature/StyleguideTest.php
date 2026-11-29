<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StyleguideTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['name' => 'Ada Lovelace']));
    }

    public function test_styleguide_renders_components_and_charts_in_testing(): void
    {
        $this->get('/styleguide')
            ->assertOk()
            ->assertSee('Sample data')
            ->assertSee('x-data="chart(', false)
            ->assertSee('data-chart="line"', false)
            ->assertSee('data-chart="doughnut"', false)
            ->assertSee('data-chart="bar"', false)
            ->assertSee('+$1,520.46')
            ->assertSee('−$84.10');
    }
}
