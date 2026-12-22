<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withProviders([
        SocialiteProviders\Manager\ServiceProvider::class,
        App\Providers\AppServiceProvider::class,
        App\Providers\Filament\AdminPanelProvider::class,
        App\Providers\Filament\SuperAdminPanelProvider::class,
        App\Providers\ShieldCustomizationServiceProvider::class,
    ])
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: static function (): void {
            require __DIR__.'/../routes/mcp-sandbox.php';
            require __DIR__.'/../routes/mcp.php';
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(\App\Http\Middleware\EncodeDocumentHeaders::class);
        $middleware->append(\App\Http\Middleware\InjectGlobalLoadingOverlay::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\ConfirmAppIdentity::class);

        $middleware->validateCsrfTokens(except: [
            'contato',
            'solicitacoes-privacidade',
        ]);

        $middleware->alias([
            'role' => \App\Http\Middleware\CheckUserRole::class,
            'any.role' => \App\Http\Middleware\CheckAnyRole::class,
            'tenant.slug' => \App\Http\Middleware\TenantFromSlugMiddleware::class,
            'buyer.organization' => \App\Http\Middleware\EnsureBuyerOrganizationAccess::class,
            'auth.recent' => \App\Http\Middleware\EnsureRecentAuthentication::class,
            'webauthn.config' => \App\Http\Middleware\EnsureWebAuthnConfiguration::class,
            'invitation.headers' => \App\Http\Middleware\InvitationSecurityHeaders::class,
            'public.headers' => \App\Http\Middleware\PublicPageSecurityHeaders::class,
            'financial.headers' => \App\Http\Middleware\FinancialDocumentSecurityHeaders::class,
            'auth.failures' => \App\Http\Middleware\AuditAuthenticationFailures::class,
            'throttle.operations' => \App\Http\Middleware\ThrottleOperations::class,
            'associate.portal' => \App\Http\Middleware\AssociatePortalAccess::class,
            'identity.recent' => \App\Http\Middleware\ConfirmAppIdentity::class,
        ]);

        $middleware->prependToPriorityList(
            [
                \Illuminate\Routing\Middleware\ThrottleRequests::class,
                \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
            ],
            \App\Http\Middleware\AuditAuthenticationFailures::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['code', 'identifier', 'url_hash']);
    })->create();
