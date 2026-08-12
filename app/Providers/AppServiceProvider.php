<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Director/IT Officer bypass every policy check — see app/Policies for
        // the restricted-role rules each ability falls through to otherwise.
        Gate::before(function (User $user, string $ability) {
            if (in_array($user->role, ['director', 'it_officer'])) {
                return true;
            }

            return null;
        });
    }
}
