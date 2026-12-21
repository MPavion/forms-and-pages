<?php

namespace App\Providers\Filament;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use MarcelWeidum\Passkeys\PasskeysPlugin;

class AdminPanelProvider extends PanelProvider
{
    /** Page, sidebar and top bar tints copied from the brain's Work space (pastel #f4f5ff, soft #e8ebfd, edge #b4bdf5, ink #3730a3). */
    private const BRAIN_TINTS = 'html:not(.dark) .fi-body,html:not(.dark) .fi-layout,html:not(.dark) .fi-main-ctn{background-color:#f4f5ff}'
        .'html:not(.dark) .fi-sidebar,html:not(.dark) .fi-sidebar-header{background-color:#e8ebfd}'
        .'html:not(.dark) .fi-topbar>nav,html:not(.dark) .fi-topbar{background-color:#f4f5ff;box-shadow:inset 0 -2px 0 #b4bdf5}'
        .'html:not(.dark) .fi-sidebar-item.fi-active>a .fi-sidebar-item-label,html:not(.dark) .fi-sidebar-item.fi-active>a .fi-icon{color:#3730a3!important}'
        .'html:not(.dark) .fi-sidebar-item.fi-active>a{background-color:color-mix(in oklab,#b4bdf5 45%,white)!important}';

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->domain(config('forms.admin_domain') ?: null)
            ->login()
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: fn () => (bool) config('auth.admin_two_step', true))
            // Passkeys (Martin, 2026-12-21): "Sign in with a passkey" on the login page, and a Passkeys box on
            // the profile page (top right menu) to add one for each PC and phone. A passkey needs the device's
            // fingerprint, face or PIN, so it skips the authenticator code. Password + code still work.
            ->profile(isSimple: false)
            ->plugins([PasskeysPlugin::make()])
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->brandName('Forms and Pages')
            // The same look as Martin's brain (Martin, 2026-12-18): indigo, with the brain's periwinkle page, sidebar and
            // top bar tints (business-brain App\Support\SpaceTheme, "business"). Cards and fields stay white.
            // The hand-drawn look is now an optional form style.
            ->colors([
                'primary' => Color::Indigo,
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString('<style>'.self::BRAIN_TINTS.'</style>'))
            ->darkMode(false)
            // A narrow menu that folds away to icons, so the builder has room (Martin, 2026-12-18).
            ->sidebarWidth('14rem')
            ->sidebarCollapsibleOnDesktop()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
