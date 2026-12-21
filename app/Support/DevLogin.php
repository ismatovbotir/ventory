<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Development-only sign-in. The role switcher in the top bar picks a
 * "persona": the super admin, or the owner or staff of a test company
 * (retail chain, service center, equipment seller that also repairs).
 * Never active outside APP_ENV=local (see config/ventory.php).
 */
class DevLogin
{
    public const DEFAULT = 'retail.owner';

    public static function enabled(): bool
    {
        return app()->isLocal() && config('ventory.dev_login');
    }

    /**
     * Personas for the switcher, grouped: group label => [persona => label].
     * Group labels are the company and its types (translated here).
     */
    public static function personas(): array
    {
        $groups = [__('Platform') => ['super_admin' => 'Super admin']];

        foreach (DevCompanies::COMPANIES as $key => $data) {
            $types = collect($data['types'])->map(fn ($type) => __(config('ventory.company_types.'.$type)))->implode(' + ');

            $staffRole = config('ventory.roles');
            $staffRole = collect($staffRole)->firstWhere('key', $data['staff']['role'])['en'] ?? 'Staff';

            $groups["{$data['holding']} · {$types}"] = [
                "{$key}.owner" => 'Owner',
                "{$key}.staff" => $staffRole,
            ];
        }

        return $groups;
    }

    /** The persona of a signed-in user, to mark it in the switcher. */
    public static function personaOf(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        if ($user->isSuperAdmin()) {
            return 'super_admin';
        }

        $key = DevCompanies::keyOf($user->holding);

        return $key ? $key.'.'.($user->isOwner() ? 'owner' : 'staff') : null;
    }

    /** The development user for a persona (the retail owner when unknown). */
    public static function userFor(?string $persona = null): User
    {
        if (Role::count() === 0) {
            Role::ensureDefaults();
        }

        $known = collect(self::personas())->flatMap(fn ($items) => array_keys($items))->all();
        $persona = in_array($persona, $known, true) ? $persona : self::DEFAULT;

        if ($persona === 'super_admin') {
            return self::superAdmin();
        }

        [$key, $role] = explode('.', $persona);

        return DevCompanies::userFor($key, $role);
    }

    /** The real super admin (from the seeder) or a development one. */
    private static function superAdmin(): User
    {
        $roleId = Role::idFor(Role::SUPER_ADMIN);

        return User::where('role_id', $roleId)->orderBy('created_at')->first()
            ?? User::forceCreate([
                'role_id' => $roleId,
                'holding_id' => null,
                'name' => 'Dev Super admin',
                'phone' => null,
                'email' => 'dev-admin@ventory.local',
                'password' => Hash::make(Str::random(32)),
            ]);
    }
}
