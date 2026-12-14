<?php

namespace Tests\Feature\Masters;

use App\Models\Territory;
use Tests\TestCase;

class TerritoryTest extends TestCase
{
    public function test_territory_crud_and_unique_name(): void
    {
        $rep = $this->executive();

        $this->actingAs($rep)->post('/territories', ['name' => 'Indore Central'])->assertRedirect('/territories');
        $this->actingAs($rep)->post('/territories', ['name' => 'Indore Central'])->assertSessionHasErrors('name');

        $territory = Territory::firstOrFail();
        $this->actingAs($rep)->put("/territories/{$territory->id}", ['name' => 'Indore East'])->assertSessionHasNoErrors();
        $this->actingAs($rep)->patch("/territories/{$territory->id}/status");

        $this->assertSame('Indore East', $territory->fresh()->name);
        $this->assertFalse($territory->fresh()->is_active);
        $this->actingAs($rep)->get('/territories?status=all')->assertSee('Indore East');
    }

    public function test_same_name_allowed_in_another_workspace(): void
    {
        Territory::factory()->create(['name' => 'Indore Central']);

        $this->actingAs($this->executive())->post('/territories', ['name' => 'Indore Central'])->assertSessionHasNoErrors();
    }

    public function test_user_can_set_own_territory(): void
    {
        $rep = $this->executive();
        $territory = Territory::factory()->create(['workspace_id' => $rep->workspace_id]);
        $foreign = Territory::factory()->create();

        $this->actingAs($rep)->get('/profile')->assertSee($territory->name);
        $this->actingAs($rep)->put('/profile', ['name' => $rep->name, 'email' => $rep->email, 'territory_id' => $foreign->id])
            ->assertSessionHasErrors('territory_id');
        $this->actingAs($rep)->put('/profile', ['name' => $rep->name, 'email' => $rep->email, 'territory_id' => $territory->id])
            ->assertSessionHasNoErrors();

        $this->assertSame($territory->id, $rep->fresh()->territory_id);
    }
}
