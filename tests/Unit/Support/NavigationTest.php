<?php

namespace Tests\Unit\Support;

use App\Support\Navigation;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    public function test_items_with_registered_routes_are_available_and_others_are_disabled(): void
    {
        $nav = new Navigation([
            ['heading' => 'Main', 'items' => [
                ['label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'home'],
                ['label' => 'Future', 'route' => null, 'icon' => 'sparkles'],
                ['label' => 'Missing', 'route' => 'does.not.exist', 'icon' => 'cog'],
            ]],
        ]);

        $items = $nav->sections('dashboard')[0]['items'];

        $this->assertTrue($items[0]['available']);
        $this->assertTrue($items[0]['active']);
        $this->assertSame(route('dashboard'), $items[0]['url']);

        $this->assertFalse($items[1]['available']);
        $this->assertNull($items[1]['url']);

        $this->assertFalse($items[2]['available'], 'Unknown route names must not break rendering.');
    }

    public function test_parent_route_is_active_for_child_routes(): void
    {
        Route::get('/_test/settings/profile', fn () => 'ok')->name('settings.appearance.profile');
        Route::getRoutes()->refreshNameLookups();

        $nav = new Navigation([
            ['heading' => 'Account', 'items' => [
                ['label' => 'Settings', 'route' => 'settings.appearance', 'icon' => 'cog'],
                ['label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'home'],
            ]],
        ]);

        $items = $nav->sections('settings.appearance.profile')[0]['items'];

        $this->assertTrue($items[0]['active']);
        $this->assertFalse($items[1]['active']);
    }

    public function test_every_configured_route_exists(): void
    {
        foreach (config('navigation') as $section) {
            foreach ($section['items'] as $item) {
                if ($item['route'] !== null) {
                    $this->assertTrue(Route::has($item['route']), "Navigation route [{$item['route']}] is not registered.");
                }
            }
        }
    }
}
