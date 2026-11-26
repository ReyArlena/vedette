<?php

namespace App\Providers\Filament;

use App\Filament\Auth\Login;
use App\Filament\Catppuccin;
use App\Filament\Resources\Issues\Pages\ListIssues;
use App\Filament\Resources\Issues\Pages\ViewIssue;
use App\Http\Controllers\ProjectFaviconController;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('')
            ->brandName('Vedette')
            ->brandLogo(fn (): string => asset('images/logo.png'))
            ->favicon(fn (): string => asset('images/favicon.png'))
            // The top bar is 4rem tall, so 1.75rem leaves it as it is. The
            // login page has room for a larger logo above the form.
            ->brandLogoHeight(fn (): string => request()->routeIs('filament.admin.auth.*') ? '2.75rem' : '1.75rem')
            ->spa()
            ->maxContentWidth(Width::Full)
            ->breadcrumbs(false)
            ->sidebarWidth('16rem')
            ->globalSearchKeyBindings(['mod+k'])
            ->globalSearchFieldKeyBindingSuffix()
            ->darkMode(true, isForced: true)
            ->renderHook(PanelsRenderHook::PAGE_START, fn (): View => view('filament.issues.project-line'), scopes: ViewIssue::class)
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn (): View => view('filament.search-escape'))
            ->renderHook(TablesRenderHook::TOOLBAR_SEARCH_AFTER, fn (): View => view('filament.tables.search-shortcut'))
            ->renderHook(TablesRenderHook::TOOLBAR_START, fn (): View => view('filament.issues.toolbar-filters'), scopes: ListIssues::class)
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => '<meta name="robots" content="noindex, nofollow, noarchive">')
            ->viteTheme('resources/css/filament/admin/theme.css')
            // Stored project favicons, behind the panel's sign-in like every page.
            ->authenticatedRoutes(function (): void {
                Route::get('projects/{project}/favicon', ProjectFaviconController::class)
                    ->whereNumber('project')
                    ->name('projects.favicon');
            })
            ->login(Login::class)
            ->colors([
                'primary' => Color::hex('#dc8a78'),
                'danger' => Catppuccin::Red,
                'gray' => Catppuccin::Mocha,
                'info' => Catppuccin::Sapphire,
                'success' => Catppuccin::Green,
                'warning' => Catppuccin::Peach,
            ])
            ->navigationItems([
                NavigationItem::make('Horizon')
                    ->group('Platform')
                    ->icon(Heroicon::OutlinedQueueList)
                    ->url(fn (): string => url(config('horizon.path')), shouldOpenInNewTab: true)
                    ->sort(1),
            ])
            ->navigationGroups(['Monitoring', 'Platform'])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
