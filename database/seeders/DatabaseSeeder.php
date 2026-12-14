<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Sets up roles, the pilot workspace and its first admin.
     * Admin login comes from SEED_ADMIN_EMAIL / SEED_ADMIN_PASSWORD in .env.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        $email = env('SEED_ADMIN_EMAIL', 'admin@rxroute.local');

        if (User::where('email', $email)->exists()) {
            $this->command?->info("Admin {$email} already exists; skipped.");

            return;
        }

        $workspace = Workspace::create([
            'name' => env('SEED_WORKSPACE_NAME', 'RxRoute Pilot'),
            'default_credit_days' => 30,
        ]);

        $admin = new User([
            'name' => env('SEED_ADMIN_NAME', 'Administrator'),
            'email' => $email,
            'password' => env('SEED_ADMIN_PASSWORD', 'ChangeMe123'),
        ]);
        $admin->workspace_id = $workspace->id;
        $admin->email_verified_at = now();
        $admin->save();
        $admin->assignRole(UserRole::Admin->value);

        $this->command?->warn("Admin created: {$email}. Change the password after first login.");
    }
}
