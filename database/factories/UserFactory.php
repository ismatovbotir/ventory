<?php

namespace Database\Factories;

use App\Models\Holding;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state: the owner of an approved company, also approved to sell and to give
     * service (tests of the approval itself use notApprovedToSupply()).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'role_id' => fn () => Role::idFor(Role::OWNER),
            'holding_id' => fn () => Holding::create([
                'name' => fake()->company(),
                'types' => ['retail'],
                'status' => Holding::ACTIVE,
                'approved_at' => now(),
                'sells' => Holding::ACTIVE,
                'services' => Holding::ACTIVE,
            ])->id,
            'name' => fake()->name(),
            'phone' => null,
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** A company user with this role (admin, warehouse, branch, technician, viewer). */
    public function role(string $key): static
    {
        return $this->state(fn () => ['role_id' => Role::idFor($key)]);
    }

    /** A company user who is not the owner (a viewer). */
    public function staff(): static
    {
        return $this->role(Role::VIEWER);
    }

    /** The platform super admin (no company). */
    public function superAdmin(): static
    {
        return $this->state(fn () => ['role_id' => Role::idFor(Role::SUPER_ADMIN), 'holding_id' => null]);
    }

    /** Owner of an approved company that has not been approved to sell or to give service. */
    public function notApprovedToSupply(): static
    {
        return $this->state(fn () => [
            'holding_id' => Holding::create(['name' => fake()->company(), 'types' => ['retail'], 'status' => Holding::ACTIVE, 'approved_at' => now()])->id,
        ]);
    }

    /** Owner of a company with the given status (draft, pending, rejected…). */
    public function withCompanyStatus(string $status): static
    {
        return $this->state(fn () => [
            'holding_id' => Holding::create(['types' => ['retail'], 'status' => $status])->id,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
