<?php

namespace App\Providers\Filament;

use App\Filament\Widgets\AdminOverview;
use App\Filament\Widgets\CashflowChart;
use App\Filament\Widgets\ExpenseBreakdownChart;
use App\Filament\Widgets\ProfitLossReport;
use App\Filament\Widgets\RecentTransactions;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->brandName('BalanceBook Admin')
            ->font('Inter')
            ->login()
            ->darkMode()
            ->defaultThemeMode(ThemeMode::Dark)
            ->colors([
                'primary' => Color::Teal,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AdminOverview::class,
                CashflowChart::class,
                ExpenseBreakdownChart::class,
                ProfitLossReport::class,
                RecentTransactions::class,
            ])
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
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): ?HtmlString => request()->routeIs('filament.admin.pages.dashboard')
                    ? new HtmlString(
                        '<style>'.
                        '.fi-page > .fi-header, .fi-header { display: none !important; }'.
                        '.fi-page-header-main-ctn { padding-block: 0 !important; min-height: 0 !important; }'.
                        '</style>'
                    )
                    : null,
            );
    }
}
