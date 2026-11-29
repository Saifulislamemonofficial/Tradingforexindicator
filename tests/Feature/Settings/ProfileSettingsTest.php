<?php

namespace Tests\Feature\Settings;

use App\Livewire\Pages\Settings\Password;
use App\Livewire\Pages\Settings\Profile;
use App\Models\ActivityLog;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_pages_render(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/settings/profile')->assertOk()->assertSee('Delete account');
        $this->get('/settings/password')->assertOk()->assertSee('Update password');
        $this->get('/settings/appearance')->assertOk();
    }

    public function test_profile_can_be_updated(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(Profile::class)
            ->set('name', 'Karim Uddin')
            ->set('timezone', 'Asia/Dhaka')
            ->set('base_currency', 'BDT')
            ->call('updateProfile')
            ->assertHasNoErrors()
            ->assertDispatched('profile-saved');

        $user->refresh();
        $this->assertSame('Karim Uddin', $user->name);
        $this->assertSame('Asia/Dhaka', $user->timezone);
        $this->assertSame('BDT', $user->base_currency);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(ActivityLog::ownedBy($user)->where('event', 'profile.updated')->exists());
    }

    public function test_changing_email_requires_reverification(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(Profile::class)
            ->set('email', 'new@example.com')
            ->call('updateProfile')
            ->assertRedirect(route('verification.notice', absolute: false));

        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_profile_rejects_invalid_values_and_taken_email(): void
    {
        $other = User::factory()->create();
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(Profile::class)
            ->set('email', $other->email)
            ->set('timezone', 'Mars/Olympus')
            ->set('base_currency', 'XXX')
            ->call('updateProfile')
            ->assertHasErrors(['email', 'timezone', 'base_currency']);
    }

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create(['password' => 'StrongPass123']);

        Livewire::actingAs($user)->test(Password::class)
            ->set('current_password', 'StrongPass123')
            ->set('password', 'EvenStronger456')
            ->set('password_confirmation', 'EvenStronger456')
            ->call('updatePassword')
            ->assertHasNoErrors()
            ->assertDispatched('password-saved');

        $this->assertTrue(Hash::check('EvenStronger456', $user->fresh()->password));
        $this->assertTrue(ActivityLog::ownedBy($user)->where('event', 'auth.password_changed')->exists());
        $this->assertFalse(ActivityLog::ownedBy($user)->where('properties', 'like', '%EvenStronger456%')->exists());
    }

    public function test_correct_current_password_is_required(): void
    {
        $user = User::factory()->create(['password' => 'StrongPass123']);

        Livewire::actingAs($user)->test(Password::class)
            ->set('current_password', 'wrong')
            ->set('password', 'EvenStronger456')
            ->set('password_confirmation', 'EvenStronger456')
            ->call('updatePassword')
            ->assertHasErrors('current_password');

        $this->assertTrue(Hash::check('StrongPass123', $user->fresh()->password));
    }

    public function test_account_deletion_removes_all_tenant_data(): void
    {
        $user = User::factory()->create(['password' => 'StrongPass123']);
        $other = User::factory()->create();
        Trade::factory()->count(3)->create(['user_id' => $user->id]);
        Trade::factory()->create(['user_id' => $other->id]);

        Livewire::actingAs($user)->test(Profile::class)
            ->set('delete_password', 'StrongPass123')
            ->call('deleteAccount')
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull(User::find($user->id));
        $this->assertSame(0, DB::table('trades')->where('user_id', $user->id)->count());
        $this->assertSame(0, DB::table('trading_accounts')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('trades')->where('user_id', $other->id)->count(), 'Other tenants must be untouched.');
        $this->assertSame(1, TradingAccount::ownedBy($other)->count());
    }

    public function test_account_deletion_requires_password(): void
    {
        $user = User::factory()->create(['password' => 'StrongPass123']);

        Livewire::actingAs($user)->test(Profile::class)
            ->set('delete_password', 'wrong')
            ->call('deleteAccount')
            ->assertHasErrors('delete_password');

        $this->assertNotNull($user->fresh());
    }
}
