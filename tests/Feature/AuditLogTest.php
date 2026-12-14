<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    public function test_changes_are_recorded_without_secrets(): void
    {
        $admin = $this->admin();
        $rep = $this->executive(['workspace_id' => $admin->workspace_id, 'name' => 'Old Name']);

        $this->actingAs($admin)->put("/users/{$rep->id}", [
            'name' => 'New Name',
            'email' => $rep->email,
            'role' => 'executive',
            'password' => 'another123',
            'password_confirmation' => 'another123',
        ])->assertSessionHasNoErrors();

        $log = AuditLog::where('event', 'updated')->where('auditable_id', $rep->id)->latest('id')->firstOrFail();

        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($admin->workspace_id, $log->workspace_id);
        $this->assertSame('Old Name', $log->old_values['name']);
        $this->assertSame('New Name', $log->new_values['name']);
        $this->assertArrayNotHasKey('password', $log->new_values);
        $this->assertArrayNotHasKey('remember_token', $log->new_values);
    }

    public function test_audit_log_is_limited_to_own_workspace(): void
    {
        $admin = $this->admin();
        $otherAdmin = $this->admin(['name' => 'Other Workspace Admin']);

        $this->actingAs($otherAdmin)->put('/profile', ['name' => 'Renamed Elsewhere', 'email' => $otherAdmin->email]);
        $foreignLog = AuditLog::withoutGlobalScopes()->where('workspace_id', $otherAdmin->workspace_id)->latest('id')->firstOrFail();

        $this->actingAs($admin)->get('/audit-logs')->assertOk()->assertDontSee('Renamed Elsewhere');
        $this->actingAs($admin)->get("/audit-logs/{$foreignLog->id}")->assertNotFound();
        $this->actingAs($otherAdmin)->get("/audit-logs/{$foreignLog->id}")->assertOk()->assertSee('Renamed Elsewhere');
    }

    public function test_audit_entries_cannot_be_changed(): void
    {
        $admin = $this->admin();
        $log = AuditLog::withoutGlobalScopes()->where('auditable_id', $admin->id)->firstOrFail();

        $this->expectException(LogicException::class);
        $log->update(['description' => 'tampered']);
    }
}
