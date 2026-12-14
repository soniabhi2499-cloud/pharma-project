<?php

namespace Tests\Feature;

use Tests\TestCase;

class SettingsTest extends TestCase
{
    public function test_admin_can_update_workspace_settings(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/settings')->assertOk();

        $this->actingAs($admin)->put('/settings', [
            'name' => 'Sharma Pharma',
            'gstin' => '23aaicg5510g1zz',
            'pincode' => '452001',
            'default_credit_days' => 45,
            'order_prefix' => 'ord',
        ])->assertRedirect('/settings')->assertSessionHasNoErrors();

        $workspace = $admin->workspace->fresh();
        $this->assertSame('Sharma Pharma', $workspace->name);
        $this->assertSame('23AAICG5510G1ZZ', $workspace->gstin);
        $this->assertSame(45, $workspace->default_credit_days);
        $this->assertSame('ORD', $workspace->order_prefix);
    }

    public function test_invalid_gstin_is_rejected(): void
    {
        $this->actingAs($this->admin())->put('/settings', [
            'name' => 'Sharma Pharma',
            'gstin' => 'NOTAGSTIN',
            'default_credit_days' => 30,
            'order_prefix' => 'S/O',
        ])->assertSessionHasErrors(['gstin', 'order_prefix']);
    }
}
