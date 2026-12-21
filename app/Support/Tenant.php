<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;

/**
 * The current tenant (company): the holding of the signed-in user.
 * Null for guests, the super admin, the console and queued jobs: code
 * running there must pick the tenant explicitly.
 */
class Tenant
{
    private static int $system = 0;

    public static function id(): ?string
    {
        if (self::$system > 0) {
            return null;
        }

        $user = Auth::user();

        return $user && ! $user->isSuperAdmin() ? $user->holding_id : null;
    }

    /**
     * Run code across companies (seeders, the dev login, platform jobs),
     * with no tenant scope. Never wrap code that handles user input.
     */
    public static function asSystem(callable $callback): mixed
    {
        self::$system++;

        try {
            return $callback();
        } finally {
            self::$system--;
        }
    }
}
