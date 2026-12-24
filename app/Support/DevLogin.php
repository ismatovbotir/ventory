<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Development-only sign-in. The role switcher in the top bar picks a
 * "persona": the super admin, or the owner or staff of a test company
 * (a retail chain and two suppliers). The switcher shows one entry per player.
 * Never active outside APP_ENV=local (see config/ventory.php).
 */
class DevLogin
{
    public const DEFAULT = 'retail.owner';

    public static function enabled(): bool
    {
        return app()->isLocal() && config('ventory.dev_login');
    }

    /** The switcher: one entry per player, signed in as that company's owner. */
    /** One kind of company (decided 2026-12-22): the super admin and two companies that buy, sell and keep stock alike. */
    public const PLAYERS = ['super_admin', 'retail.owner', 'seller.owner'];

    /** Switcher entries: persona => label ("Company · SavdoMart"). */
    public static function players(): array
    {
        return collect(self::PLAYERS)->mapWithKeys(fn ($persona) => [$persona => $persona === 'super_admin' ? __('Super admin')
            : __('Company').' · '.DevCompanies::COMPANIES[explode('.', $persona)[0]]['holding']])->all();
    }

    /**
     * Every persona that can be signed in (tests and links use the others: TexServis, the staff of each company):
     * super_admin, then <company>.owner and <company>.staff.
     */
    public static function personas(): array
    {
        return collect(DevCompanies::COMPANIES)->keys()->flatMap(fn ($key) => ["{$key}.owner", "{$key}.staff"])->prepend('super_admin')->all();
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

        $persona = in_array($persona, self::personas(), true) ? $persona : self::DEFAULT;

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
