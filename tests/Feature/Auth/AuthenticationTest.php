<?php

namespace Tests\Feature\Auth;

use App\Livewire\Auth\Login;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/settings/profile')->assertRedirect('/login');
    }

    public function test_login_screen_renders(): void
    {
        $this->get('/login')->assertOk()->assertSee('Welcome back');
    }

    public function test_users_can_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->create(['password' => 'StrongPass123']);

        Livewire::test(Login::class)
            ->set('email', strtoupper($user->email))
            ->set('password', 'StrongPass123')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertTrue(ActivityLog::ownedBy($user)->where('event', 'auth.login')->exists());
    }

    public function test_users_cannot_log_in_with_wrong_password(): void
    {
        $user = User::factory()->create(['password' => 'StrongPass123']);

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertHasErrors('email')
            ->assertSet('password', '');

        $this->assertGuest();
        $this->assertTrue(ActivityLog::ownedBy($user)->where('event', 'auth.failed')->exists());
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        $user = User::factory()->create(['password' => 'StrongPass123']);
        RateLimiter::clear(strtolower($user->email).'|127.0.0.1');

        for ($i = 0; $i < Login::MAX_ATTEMPTS; $i++) {
            Livewire::test(Login::class)->set('email', $user->email)->set('password', 'nope')->call('login');
        }

        // Even the correct password is refused while locked out.
        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'StrongPass123')
            ->call('login')
            ->assertHasErrors('email');

        $this->assertGuest();
    }

    public function test_unverified_users_are_sent_to_verification_notice(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get('/dashboard')
            ->assertRedirect('/verify-email');
    }

    public function test_authenticated_users_cannot_see_guest_pages(): void
    {
        $this->actingAs(User::factory()->create())->get('/login')->assertRedirect('/dashboard');
    }

    public function test_users_can_log_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertTrue(ActivityLog::ownedBy($user)->where('event', 'auth.logout')->exists());
    }

    public function test_logout_requires_post(): void
    {
        $this->actingAs(User::factory()->create())->get('/logout')->assertMethodNotAllowed();
    }
}
