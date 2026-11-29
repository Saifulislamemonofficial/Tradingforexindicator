<?php

namespace Tests\Feature\Auth;

use App\Enums\SubscriptionPlan;
use App\Livewire\Auth\Register;
use App\Models\ActivityLog;
use App\Models\RiskSetting;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_renders_for_guests(): void
    {
        $this->get('/register')->assertOk()->assertSee('Create your account');
    }

    public function test_new_user_can_register_and_is_provisioned(): void
    {
        Notification::fake();

        Livewire::test(Register::class)
            ->set('name', 'Rahim Ahmed')
            ->set('email', 'Rahim@Example.com')
            ->set('password', 'StrongPass123')
            ->set('password_confirmation', 'StrongPass123')
            ->set('timezone', 'Asia/Dhaka')
            ->set('terms', true)
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('verification.notice', absolute: false));

        $user = User::where('email', 'rahim@example.com')->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('StrongPass123', $user->password));
        $this->assertNotSame('StrongPass123', $user->password);
        $this->assertSame('Asia/Dhaka', $user->timezone);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertFalse($user->is_admin);

        Notification::assertSentTo($user, VerifyEmail::class);

        $subscription = Subscription::ownedBy($user)->sole();
        $this->assertSame(SubscriptionPlan::Free, $subscription->plan);
        $this->assertTrue(RiskSetting::ownedBy($user)->whereNull('trading_account_id')->exists());
        $this->assertTrue(ActivityLog::ownedBy($user)->where('event', 'auth.registered')->exists());
    }

    public function test_registration_validates_input(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        Livewire::test(Register::class)
            ->set('name', '')
            ->set('email', 'taken@example.com')
            ->set('password', 'weak')
            ->set('password_confirmation', 'different')
            ->set('terms', false)
            ->call('register')
            ->assertHasErrors(['name', 'email', 'password', 'terms']);

        $this->assertGuest();
    }

    public function test_password_must_meet_complexity_rules(): void
    {
        Livewire::test(Register::class)
            ->set('name', 'Test')
            ->set('email', 'new@example.com')
            ->set('password', 'alllowercase1')
            ->set('password_confirmation', 'alllowercase1')
            ->set('terms', true)
            ->call('register')
            ->assertHasErrors(['password']);
    }

    public function test_is_admin_cannot_be_mass_assigned(): void
    {
        // Strict mode (non-production) throws; production silently discards it.
        $this->expectException(MassAssignmentException::class);

        User::create(['name' => 'X', 'email' => 'x@example.com', 'password' => 'StrongPass123', 'is_admin' => true]);
    }
}
