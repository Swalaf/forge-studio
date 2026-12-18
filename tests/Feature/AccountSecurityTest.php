<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'customer'): User
    {
        return User::factory()->create(['role' => $role, 'email' => 'old@example.com', 'password' => Hash::make('OldPass123')]);
    }

    public function test_every_role_can_open_login_and_security(): void
    {
        foreach (['customer', 'author', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('security.edit'))->assertOk()
                ->assertSee('Login &amp; security', false)->assertSee($user->email);
        }
        $this->actingAs(User::factory()->create(['role' => 'customer']))->get(route('account.settings.edit'))
            ->assertSee('Change email or password');
    }

    public function test_user_changes_email_with_current_password_and_both_addresses_are_told(): void
    {
        Notification::fake();
        $user = $this->user();

        $this->actingAs($user)->put(route('security.email'), ['email' => ' new@example.com ', 'current_password' => 'OldPass123'])
            ->assertSessionHasNoErrors()->assertSessionHas('status');

        $this->assertSame('new@example.com', $user->fresh()->email);
        Notification::assertSentOnDemand(AccountSecurityChanged::class, fn ($n, $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'old@example.com' && $n->change === 'email');
        Notification::assertSentTo($user, AccountSecurityChanged::class, fn ($n) => $n->change === 'email_new');
        $this->assertSame(1, AuditLog::where('action', 'user.email_changed')->count());

        auth()->logout();
        $this->post(route('login'), ['email' => 'new@example.com', 'password' => 'OldPass123'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_email_change_needs_the_right_password_and_a_free_address(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $user = $this->user();

        $this->actingAs($user)->put(route('security.email'), ['email' => 'fresh@example.com', 'current_password' => 'wrong'])
            ->assertSessionHasErrorsIn('email', 'current_password');
        $this->actingAs($user)->put(route('security.email'), ['email' => 'taken@example.com', 'current_password' => 'OldPass123'])
            ->assertSessionHasErrorsIn('email', 'email');

        $this->assertSame('old@example.com', $user->fresh()->email);
    }

    public function test_user_changes_password_and_can_sign_in_with_it(): void
    {
        Notification::fake();
        $user = $this->user('author');

        $this->actingAs($user)->put(route('security.password'), [
            'current_password' => 'OldPass123', 'password' => 'NewPass456', 'password_confirmation' => 'NewPass456',
        ])->assertSessionHasNoErrors()->assertSessionHas('status');

        $this->assertTrue(Hash::check('NewPass456', $user->fresh()->password));
        Notification::assertSentTo($user, AccountSecurityChanged::class, fn ($n) => $n->change === 'password');
        $this->assertSame(1, AuditLog::where('action', 'user.password_changed')->count());

        auth()->logout();
        $this->post(route('login'), ['email' => 'old@example.com', 'password' => 'OldPass123'])->assertSessionHasErrors();
        $this->post(route('login'), ['email' => 'old@example.com', 'password' => 'NewPass456'])->assertSessionHasNoErrors();
    }

    public function test_password_change_rules(): void
    {
        $user = $this->user();

        $this->actingAs($user)->put(route('security.password'), [
            'current_password' => 'nope', 'password' => 'NewPass456', 'password_confirmation' => 'NewPass456',
        ])->assertSessionHasErrorsIn('password', 'current_password');
        $this->actingAs($user)->put(route('security.password'), [
            'current_password' => 'OldPass123', 'password' => 'short1', 'password_confirmation' => 'short1',
        ])->assertSessionHasErrorsIn('password', 'password');
        $this->actingAs($user)->put(route('security.password'), [
            'current_password' => 'OldPass123', 'password' => 'NewPass456', 'password_confirmation' => 'Different789',
        ])->assertSessionHasErrorsIn('password', 'password');

        $this->assertTrue(Hash::check('OldPass123', $user->fresh()->password));
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get(route('security.edit'))->assertRedirect(route('login'));
    }
}
