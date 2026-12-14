<?php

namespace Tests;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function admin(array $attributes = []): User
    {
        return User::factory()->admin()->create($attributes);
    }

    protected function executive(array $attributes = []): User
    {
        return User::factory()->executive()->create($attributes);
    }

    protected function backOffice(array $attributes = []): User
    {
        return User::factory()->role(UserRole::BackOffice)->create($attributes);
    }

    /** A CSV upload built from rows; the first row is the heading. */
    protected function csv(array $rows, string $name = 'import.csv'): UploadedFile
    {
        $handle = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);

        return UploadedFile::fake()->createWithContent($name, stream_get_contents($handle));
    }
}
