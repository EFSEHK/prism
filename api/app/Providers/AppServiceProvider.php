<?php

namespace App\Providers;

use App\Checks\ActiveDatabaseConnectionsCheck;
use App\Checks\ApplicationEnvironmentCheck;
use App\Checks\CacheStoreCheck;
use App\Checks\DatabaseSizeCheck;
use App\Checks\OptimizationCheck;
use App\Checks\TableSizesCheck;
use App\Http\Middleware\EnsureDeveloperOrSuperadmin;
use App\Services\FeatureAccess;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Spatie\Health\Facades\Health;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\DebugModeCheck;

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
        // Laravel 12 does not use App\Http\Kernel; register the alias here so
        // cached routes that still reference "dev.portal" keep resolving.
        $this->app['router']->aliasMiddleware(
            'dev.portal',
            EnsureDeveloperOrSuperadmin::class
        );

        Gate::before(function ($user, string $ability) {
            if (! is_object($user) || ! method_exists($user, 'getRoleNames')) {
                return null;
            }

            return app(FeatureAccess::class)->allowsAbility($user, $ability);
        });

        RateLimiter::for('login', function (Request $request) {
            $id = strtolower(trim((string) $request->input('email', '')));

            return [
                Limit::perMinute(5)->by($id.'|'.$request->ip()),
                Limit::perMinute(30)->by($request->ip()),
            ];
        });

        RateLimiter::for('change-password', function (Request $request) {
            $id = strtolower(trim((string) $request->input('email', '')));

            return [
                Limit::perMinute(5)->by($id.'|'.$request->ip()),
                Limit::perMinute(20)->by($request->ip()),
            ];
        });

        Carbon::serializeUsing(function ($date) {
            return $date->copy()->timezone(config('app.timezone'))->format('Y-m-d H:i:s');
        });

        Health::checks([
            DatabaseCheck::new()->label('MySQL Database'),
            DatabaseSizeCheck::new()->label('MySQL Database Size'),
            TableSizesCheck::new()->label('MySQL Table Sizes'),
            ActiveDatabaseConnectionsCheck::new()->label('Currently Active Connections'),
            CacheStoreCheck::new()->label('Laravel Cache'),
            ApplicationEnvironmentCheck::new()->label('Laravel Environment'),
            DebugModeCheck::new()
                ->label('Laravel Debug Mode')
                ->expectedToBe(app()->environment(['local', 'development'])),
            OptimizationCheck::new()->label('Laravel Optimization'),
        ]);
    }
}
