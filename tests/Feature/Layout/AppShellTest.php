<?php

namespace Tests\Feature\Layout;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppShellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['name' => 'Ada Lovelace']));
    }

    public function test_root_shows_the_landing_page_with_a_dashboard_link(): void
    {
        $this->get('/')->assertOk()->assertSee('Open dashboard');
    }

    public function test_dashboard_renders_app_shell(): void
    {
        $response = $this->get('/dashboard');

        $response->assertOk()
            ->assertSee('<title>Dashboard · TradePilot</title>', false)
            ->assertSee('data-sidebar', false)
            ->assertSee('aria-label="Main navigation"', false)
            ->assertSee('aria-label="Open navigation"', false)
            ->assertSee('data-theme-toggle', false)
            ->assertSee('id="main"', false)
            ->assertSee('Read-only integrations')
            ->assertSee('Ada Lovelace')
            ->assertSee('data-logout', false);
    }

    public function test_theme_is_applied_before_first_paint(): void
    {
        $this->get('/dashboard')
            ->assertSee("localStorage.getItem('tradepilot.theme')", false)
            ->assertSee('<meta name="color-scheme" content="light dark">', false);
    }

    public function test_sidebar_marks_current_page_and_disables_future_features(): void
    {
        $html = $this->get('/dashboard')->getContent();

        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*<svg[^>]*data-icon="home"/s', $html);
        $this->assertStringContainsString('aria-disabled="true"', $html);
        $this->assertStringContainsString('Trade Journal', $html);
        $this->assertStringContainsString('Soon', $html);
    }

    public function test_security_headers_are_sent(): void
    {
        $this->get('/dashboard')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_settings_redirects_to_appearance_and_lists_theme_options(): void
    {
        $this->get('/settings')->assertRedirect('/settings/profile');

        $this->get('/settings/appearance')
            ->assertOk()
            ->assertSee('data-theme-option="light"', false)
            ->assertSee('data-theme-option="dark"', false)
            ->assertSee('data-theme-option="system"', false);
    }

    public function test_health_endpoint_is_up(): void
    {
        $this->get('/up')->assertOk();
    }
}
