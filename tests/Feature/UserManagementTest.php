<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    public function test_executive_cannot_manage_users(): void
    {
        $executive = $this->executive();

        $this->actingAs($executive)->get('/users')->assertForbidden();
        $this->actingAs($executive)->get('/users/create')->assertForbidden();
        $this->actingAs($executive)->get('/settings')->assertForbidden();
        $this->actingAs($executive)->get('/audit-logs')->assertForbidden();
    }

    public function test_admin_can_create_user_in_own_workspace(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/users', [
            'name' => 'New Rep',
            'email' => 'newrep@example.com',
            'phone' => '9876543210',
            'role' => 'executive',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertRedirect('/users')->assertSessionHasNoErrors();

        $user = User::where('email', 'newrep@example.com')->firstOrFail();
        $this->assertSame($admin->workspace_id, $user->workspace_id);
        $this->assertTrue($user->hasRole('executive'));
    }

    public function test_admin_list_shows_only_own_workspace(): void
    {
        $admin = $this->admin();
        $colleague = $this->executive(['workspace_id' => $admin->workspace_id]);
        $stranger = $this->executive();

        $this->actingAs($admin)->get('/users')
            ->assertOk()
            ->assertSee($colleague->email)
            ->assertDontSee($stranger->email);
    }

    public function test_admin_cannot_touch_user_of_another_workspace(): void
    {
        $admin = $this->admin();
        $stranger = $this->executive();

        $this->actingAs($admin)->get("/users/{$stranger->id}/edit")->assertNotFound();
        $this->actingAs($admin)->put("/users/{$stranger->id}", [
            'name' => 'Hacked', 'email' => $stranger->email, 'role' => 'admin',
        ])->assertNotFound();
        $this->actingAs($admin)->patch("/users/{$stranger->id}/status")->assertNotFound();

        $this->assertNotSame('Hacked', $stranger->fresh()->name);
        $this->assertTrue($stranger->fresh()->is_active);
    }

    public function test_admin_can_change_role_and_deactivate_colleague(): void
    {
        $admin = $this->admin();
        $rep = $this->executive(['workspace_id' => $admin->workspace_id]);

        $this->actingAs($admin)->put("/users/{$rep->id}", [
            'name' => $rep->name, 'email' => $rep->email, 'role' => 'back_office',
        ])->assertSessionHasNoErrors();
        $this->assertTrue($rep->fresh()->hasRole('back_office'));

        $this->actingAs($admin)->patch("/users/{$rep->id}/status")->assertRedirect();
        $this->assertFalse($rep->fresh()->is_active);
    }

    public function test_admin_cannot_deactivate_self_or_change_own_role(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch("/users/{$admin->id}/status")->assertForbidden();

        $this->actingAs($admin)->put("/users/{$admin->id}", [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'executive',
        ])->assertSessionHasNoErrors();

        $admin->refresh();
        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->hasRole('admin'));
    }
}
