<?php

namespace App\Providers;

use App\Models\User;
use App\Support\TranslationLoader;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Interface texts edited by the super admin override lang/*.json.
        $this->app->extend('translation.loader', fn ($loader) => new TranslationLoader($loader));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Company permissions from config/ventory.php → permissions. The owner
        // may do everything in their company; the super admin has no company.
        foreach (config('ventory.permissions') as $ability => $roles) {
            Gate::define($ability, fn (User $user) => $user->holding_id !== null
                && ($user->isOwner() || in_array($user->role?->key, $roles, true)));
        }
    }
}
