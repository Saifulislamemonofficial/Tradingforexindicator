<?php

namespace Tests\Feature\Auth;

use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\ResetPassword;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_link_can_be_requested(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->get('/forgot-password')->assertOk();

        Livewire::test(ForgotPassword::class)->set('email', $user->email)->call('sendResetLink')->assertSet('sent', true);

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_unknown_email_gets_the_same_response(): void
    {
        Notification::fake();

        Livewire::test(ForgotPassword::class)
            ->set('email', 'nobody@example.com')
            ->call('sendResetLink')
            ->assertHasNoErrors()
            ->assertSet('sent', true);

        Notification::assertNothingSent();
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        Livewire::test(ForgotPassword::class)->set('email', $user->email)->call('sendResetLink');

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
            $this->get('/reset-password/'.$notification->token.'?email='.$user->email)->assertOk();

            Livewire::test(ResetPassword::class, ['token' => $notification->token])
                ->set('email', $user->email)
                ->set('password', 'BrandNewPass123')
                ->set('password_confirmation', 'BrandNewPass123')
                ->call('resetPassword')
                ->assertHasNoErrors()
                ->assertRedirect(route('login', absolute: false));

            $this->assertTrue(Hash::check('BrandNewPass123', $user->fresh()->password));

            return true;
        });
    }

    public function test_password_is_not_reset_with_invalid_token(): void
    {
        $user = User::factory()->create(['password' => 'StrongPass123']);

        Livewire::test(ResetPassword::class, ['token' => 'invalid-token'])
            ->set('email', $user->email)
            ->set('password', 'BrandNewPass123')
            ->set('password_confirmation', 'BrandNewPass123')
            ->call('resetPassword')
            ->assertHasErrors('email');

        $this->assertTrue(Hash::check('StrongPass123', $user->fresh()->password));
    }
}
