<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed roles, system directories and the super admin (credentials from .env:
     * SUPER_ADMIN_NAME, SUPER_ADMIN_EMAIL, SUPER_ADMIN_PASSWORD).
     * Safe to run again: it updates instead of duplicating.
     */
    public function run(): void
    {
        Role::ensureDefaults();
        $this->call(DirectorySeeder::class);
        $this->call(MaintenanceSeeder::class);

        // A ready test company with an owner and staff, for development only.
        if (app()->isLocal()) {
            $this->call(DevCompanySeeder::class);
        }

        $admin = config('ventory.super_admin');

        if (blank($admin['email']) || blank($admin['password'])) {
            $this->command?->warn('SUPER_ADMIN_EMAIL / SUPER_ADMIN_PASSWORD are not set in .env: super admin not created.');

            return;
        }

        User::updateOrCreate(['email' => $admin['email']], [
            'name' => $admin['name'],
            'password' => $admin['password'],
            'role_id' => Role::idFor(Role::SUPER_ADMIN),
            'holding_id' => null,
            'email_verified_at' => now(),
        ]);

        $this->command?->info("Super admin: {$admin['email']}");
    }
}
