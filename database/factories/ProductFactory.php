<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $mrp = fake()->randomFloat(2, 50, 500);

        return [
            'workspace_id' => Workspace::factory(),
            'name' => ucfirst(fake()->unique()->word()).' '.fake()->randomElement(['250', '500', 'Forte', 'Plus']),
            'composition' => fake()->words(3, true),
            'category' => fake()->randomElement(['Tablet', 'Capsule', 'Syrup']),
            'pack_size' => '10x10',
            'unit' => 'Strip',
            'mrp' => $mrp,
            'stockist_rate' => round($mrp * 0.7, 2),
            'retailer_rate' => round($mrp * 0.8, 2),
            'gst_rate' => 5,
        ];
    }
}
