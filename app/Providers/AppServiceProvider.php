<?php

namespace App\Providers;

use App\Support\Settings;
use Filament\Tables\Table;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        // Throw on lazy loading (N+1), silently discarded attributes and
        // missing attributes everywhere except production.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Always generate https URLs (DSNs, magic links, redirects), even
        // when a proxy hands the request over as plain http.
        URL::forceScheme('https');

        // Every table loads its rows after the page has rendered, and lists
        // show 100 rows a page unless the table says otherwise.
        Table::configureUsing(function (Table $table): void {
            $table
                ->deferLoading()
                ->paginationPageOptions([25, 50, 100])
                ->defaultPaginationPageOption(100);
        });

        // /api/v1 rate limit from the Settings page; 0 means unlimited.
        RateLimiter::for('api', function (Request $request): Limit {
            $perMinute = app(Settings::class)->apiRateLimitPerMinute();

            return $perMinute > 0
                ? Limit::perMinute($perMinute)->by($request->user()?->getAuthIdentifier() ?? $request->ip())
                : Limit::none();
        });
    }
}
