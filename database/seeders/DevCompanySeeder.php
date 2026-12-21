<?php

namespace Database\Seeders;

use App\Support\DevCompanies;
use Illuminate\Database\Seeder;

/**
 * Test companies for local development (run by db:seed only when
 * APP_ENV=local), one per company type, each with an owner and a staff
 * member. See App\Support\DevCompanies. Safe to run again.
 */
class DevCompanySeeder extends Seeder
{
    public function run(): void
    {
        foreach (array_keys(DevCompanies::COMPANIES) as $type) {
            $holding = DevCompanies::ensure($type);
            $data = DevCompanies::COMPANIES[$type];

            $this->command?->info("{$holding->name} ({$type}): {$data['owner']['email']} / {$data['staff']['email']}, password \"".DevCompanies::PASSWORD.'"');
        }

        DevCompanies::serviceDemo();
        DevCompanies::saleDemo();
    }
}
