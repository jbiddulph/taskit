<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Models\Todo;
use App\Observers\TodoObserver;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;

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
        // Passport 13 migrations are not automatically loaded.
        $this->loadMigrationsFrom(base_path('vendor/laravel/passport/database/migrations'));

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        Todo::observe(TodoObserver::class);

        // Force HTTPS in production only
        if (config('app.force_https', false) && !$this->app->environment('local')) {
            URL::forceScheme('https');
        }
    }
}

