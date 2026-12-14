<?php

namespace Database\Factories;

use App\Enums\CustomerType;
use App\Models\Customer;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Customer> */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'type' => CustomerType::Stockist,
            'firm_name' => fake()->company().' Medical',
            'contact_person' => fake()->name(),
            'phone' => '98'.fake()->numerify('########'),
            'city' => fake()->city(),
            'credit_days' => 30,
        ];
    }

    public function chemist(): static
    {
        return $this->state(fn () => ['type' => CustomerType::Chemist]);
    }
}
