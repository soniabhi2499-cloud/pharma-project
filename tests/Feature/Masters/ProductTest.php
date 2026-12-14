<?php

namespace Tests\Feature\Masters;

use App\Models\Product;
use Tests\TestCase;

class ProductTest extends TestCase
{
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Amoxil 500', 'composition' => 'Amoxicillin 500 mg', 'unit' => 'Strip', 'pack_size' => '10x10',
            'mrp' => '120', 'stockist_rate' => '82.50', 'retailer_rate' => '96', 'gst_rate' => '5',
        ], $overrides);
    }

    public function test_product_can_be_added_and_edited(): void
    {
        $rep = $this->executive();

        $this->actingAs($rep)->get('/products/create')->assertOk();
        $this->actingAs($rep)->post('/products', $this->payload(['code' => 'amx500']))->assertSessionHasNoErrors();

        $product = Product::firstOrFail();
        $this->assertSame('AMX500', $product->code);
        $this->assertSame('82.50', $product->stockist_rate);
        $this->assertSame('5%', $product->gstLabel());

        $this->actingAs($rep)->get("/products/{$product->id}/edit")->assertOk()->assertSee('value="5" selected', false);
        $this->actingAs($rep)->put("/products/{$product->id}", $this->payload(['code' => 'AMX500', 'mrp' => '130']))
            ->assertSessionHasNoErrors();
        $this->assertSame('130.00', $product->fresh()->mrp);
        $this->actingAs($rep)->get('/products')->assertSee('Amoxil 500')->assertSee('₹130.00');
    }

    public function test_rates_cannot_exceed_mrp_and_gst_must_be_a_slab(): void
    {
        $rep = $this->executive();

        $this->actingAs($rep)->post('/products', $this->payload(['stockist_rate' => '150', 'gst_rate' => '7']))
            ->assertSessionHasErrors(['stockist_rate', 'gst_rate']);
        $this->actingAs($rep)->post('/products', $this->payload(['mrp' => '-1']))->assertSessionHasErrors('mrp');

        $this->assertSame(0, Product::count());
    }

    public function test_other_workspace_product_is_not_found(): void
    {
        $rep = $this->executive();
        $foreign = Product::factory()->create();

        $this->actingAs($rep)->get("/products/{$foreign->id}")->assertNotFound();
        $this->actingAs($rep)->get('/products')->assertDontSee($foreign->name);
    }
}
