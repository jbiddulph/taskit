<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Models\Todo;
use App\Observers\TodoObserver;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Passport::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Passport 13 migrations are not automatically loaded.
        $this->loadMigrationsFrom(base_path('vendor/laravel/passport/database/migrations'));

        // Explicit least-privilege scopes; no default write access.
        Passport::authorizationView('oauth.mcp');
        Passport::tokensCan([
            'tasks.read' => 'Read tasks',
            'projects.read' => 'Read projects',
            'tasks.write' => 'Create and update tasks',
            'tasks.delete' => 'Delete tasks',
            'projects.write' => 'Create and update projects',
        ]);
        Passport::setDefaultScope(['tasks.read', 'projects.read']);
        Passport::tokensExpireIn(now()->addMinutes(30));
        Passport::refreshTokensExpireIn(now()->addDays(30));

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        Todo::observe(TodoObserver::class);

        // Force HTTPS in production only
        if (config('app.force_https', false) && !$this->app->environment('local')) {
            URL::forceScheme('https');
        }
    }
}

