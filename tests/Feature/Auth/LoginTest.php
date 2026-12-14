<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Tests\TestCase;

class LoginTest extends TestCase
{
    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Sign in');
    }

    public function test_user_can_log_in_and_it_is_audited(): void
    {
        $user = $this->executive(['email' => 'rep@example.com']);

        $this->post('/login', ['email' => 'rep@example.com', 'password' => 'password1'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertTrue(AuditLog::withoutGlobalScopes()->where('event', 'login')->where('user_id', $user->id)->exists());
        $this->get('/dashboard')->assertOk()->assertSee($user->name);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->executive(['email' => 'rep@example.com']);

        $this->from('/login')->post('/login', ['email' => 'rep@example.com', 'password' => 'wrong'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        User::factory()->executive()->inactive()->create(['email' => 'rep@example.com']);

        $this->post('/login', ['email' => 'rep@example.com', 'password' => 'password1'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_user_deactivated_mid_session_is_signed_out(): void
    {
        $user = $this->executive();
        $this->actingAs($user);
        $user->forceFill(['is_active' => false])->save();

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        $this->executive(['email' => 'rep@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'rep@example.com', 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => 'rep@example.com', 'password' => 'password1'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_user_can_log_out(): void
    {
        $this->actingAs($this->executive())->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }
}
