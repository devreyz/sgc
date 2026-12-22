<?php

namespace App\Providers\Filament;

use App\Filament\SuperAdmin\Resources\TenantResource;
use App\Filament\SuperAdmin\Resources\UserResource;
use App\Http\Middleware\TenantMiddleware;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Illuminate\Support\Facades\Auth;

class SuperAdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('super-admin')
            ->path('super-admin')
            ->colors([
                'primary' => Color::hex('#12644f'),
                'danger' => Color::Rose,
                'gray' => Color::Slate,
                'info' => Color::Blue,
                'success' => Color::Green,
                'warning' => Color::Amber,
            ])
            ->font('Inter')
            ->brandName(config('brand.name') . ' · Super Admin')
            ->renderHook(\Filament\View\PanelsRenderHook::HEAD_END, fn () => view('partials.campo-lume'))
            ->brandLogo(fn () => view('filament.logo'))
            ->favicon(asset('assets/favicon.ico'))
            ->discoverResources(in: app_path('Filament/SuperAdmin/Resources'), for: 'App\\Filament\\SuperAdmin\\Resources')
            ->discoverPages(in: app_path('Filament/SuperAdmin/Pages'), for: 'App\\Filament\\SuperAdmin\\Pages')
            ->pages([
                \App\Filament\Pages\McpIntegrationsPage::class,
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
                \App\Http\Middleware\ConfirmAppIdentity::class,
                \App\Http\Middleware\EnsureSuperAdmin::class,
            ])
            ->renderHook(\Filament\View\PanelsRenderHook::BODY_END, fn () => view('auth._app-identity'))
            ->renderHook(\Filament\View\PanelsRenderHook::BODY_END, fn () => view('errors.filament-dialog'))
            ->authGuard('web')
            ->plugins([
                \BezhanSalleh\FilamentShield\FilamentShieldPlugin::make(),
            ])
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth('full')
            ->navigationGroups([
                'Gestão de Organizações',
                'Usuários',
                'Segurança',
                'Sistema',
            ]);
    }

    /**
     * Verify if user can access this panel.
     */
    public function canAccess(): bool
    {
        return Auth::check() && Auth::user()->isSuperAdmin();
    }
}
