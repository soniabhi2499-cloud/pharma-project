<?php

namespace Database\Factories;

use App\Models\Doctor;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Doctor> */
class DoctorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'name' => 'Dr. '.fake()->name(),
            'speciality' => fake()->randomElement(Doctor::SPECIALITIES),
            'clinic_name' => fake()->lastName().' Clinic',
            'city' => fake()->city(),
            'category' => 'B',
        ];
    }
}
