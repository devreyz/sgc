<?php

require __DIR__.'/contributions.php';
require __DIR__.'/lume.php';

Route::middleware([\App\Http\Middleware\InvitationSecurityHeaders::class])->group(function () {
    Route::get('/c/{compact}', [\App\Http\Controllers\Auth\MemberCardAccessController::class, 'compact'])
        ->where('compact', '[A-Za-z0-9_-]{43}')->name('member-card.compact');
    Route::get('/member-access/{identifier?}', [\App\Http\Controllers\Auth\MemberCardAccessController::class, 'show'])
        ->where('identifier', '[a-f0-9]{64}')->name('member-card.access');
    Route::get('/member-access/{identifier}/scan', [\App\Http\Controllers\Auth\MemberCardAccessController::class, 'show'])
        ->where('identifier', '[a-f0-9]{64}')->name('member-card.scan');
    Route::post('/member-access', [\App\Http\Controllers\Auth\MemberCardAccessController::class, 'login'])
        ->middleware('throttle:20,15,member-card.login:')->name('member-card.login');
    Route::prefix('/{tenant:slug}/member-cards')->middleware(['auth:web', 'tenant.slug'])->group(function () {
        Route::get('/', [\App\Http\Controllers\MemberCardAdminController::class, 'index'])->name('member-card.index');
        Route::get('/{associate}', [\App\Http\Controllers\MemberCardAdminController::class, 'show'])->whereNumber('associate')->name('member-card.admin');
        Route::patch('/{associate}', [\App\Http\Controllers\MemberCardAdminController::class, 'update'])->whereNumber('associate')->name('member-card.update');
        Route::get('/{associate}/preview', [\App\Http\Controllers\MemberCardAdminController::class, 'preview'])
            ->whereNumber('associate')->middleware('throttle.operations:30,1')->name('member-card.preview');
        Route::get('/{associate}/booklet', [\App\Http\Controllers\MemberCardAdminController::class, 'booklet'])
            ->whereNumber('associate')->middleware('throttle.operations:30,1')->name('member-card.booklet');
        Route::get('/{associate}/issued/{credential}/pdf', [\App\Http\Controllers\MemberCardAdminController::class, 'pdf'])
            ->whereNumber('credential')->middleware('throttle.operations:30,1')->name('member-card.issued.pdf');
        Route::post('/{associate}/issue', [\App\Http\Controllers\MemberCardAdminController::class, 'issue'])->middleware('throttle.operations:10,1')->name('member-card.issue');
        Route::post('/{associate}/revoke', [\App\Http\Controllers\MemberCardAdminController::class, 'revoke'])->middleware('auth.recent')->name('member-card.revoke');
        Route::post('/{associate}/photo', [\App\Http\Controllers\MemberCardAdminController::class, 'photo'])->middleware('throttle.operations:10,1')->name('member-card.photo');
    });
    Route::middleware(\App\Http\Middleware\MemberCardContext::class)->group(function () {
        Route::get('/member-portal', [\App\Http\Controllers\Auth\MemberCardAccessController::class, 'portal'])->name('member-card.portal');
        Route::get('/member-portal/own-card', [\App\Http\Controllers\Auth\MemberCardAccessController::class, 'confirmOwnCard'])->name('member-card.confirm-own');
    });
    Route::post('/member-portal/logout', [\App\Http\Controllers\Auth\MemberCardAccessController::class, 'logout'])->name('member-card.logout');
});

use App\Http\Controllers\Accounting\AccountingAccessController;
use App\Http\Controllers\Accounting\AccountingBillingController;
use App\Http\Controllers\Accounting\AccountingFiscalController;
use App\Http\Controllers\Accounting\AccountingPortalController;
use App\Http\Controllers\Associate\AssociateDashboardController;
use App\Http\Controllers\Associate\AssociatePortalDataController;
use App\Http\Controllers\Associate\AssociateProjectPortalController;
use App\Http\Controllers\Auth\AccessInvitationAdminController;
use App\Http\Controllers\Auth\AccessInvitationController;
use App\Http\Controllers\Auth\AuthenticationStateController;
use App\Http\Controllers\Auth\CsrfTokenController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\YahooAuthController;
use App\Http\Controllers\Auth\GoogleDriveOAuthController;
use App\Http\Controllers\Auth\InvitationPasskeyController;
use App\Http\Controllers\Auth\NativeGoogleAuthController;
use App\Http\Controllers\Auth\PasskeyAuthenticationController;
use App\Http\Controllers\Auth\PasskeyManagementController;
use App\Http\Controllers\Auth\SecurityController;
use App\Http\Controllers\Buyer\BuyerBillingAuthorizationController;
use App\Http\Controllers\Buyer\BuyerPortalController;
use App\Http\Controllers\Buyer\BuyerUnitCheckinController;
use App\Http\Controllers\ClientDiagnosticController;
use App\Http\Controllers\Delivery\AssociateProjectController;
use App\Http\Controllers\Delivery\DeliveryConferenceSheetController;
use App\Http\Controllers\Delivery\DeliveryRegistrationController;
use App\Http\Controllers\Delivery\DeliveryReportController;
use App\Http\Controllers\Delivery\DeliverySheetController;
use App\Http\Controllers\Delivery\DeliveryViewerController;
use App\Http\Controllers\DocumentVerificationController;
use App\Http\Controllers\DocumentQuickVerificationController;
use App\Http\Controllers\Finance\FinanceManagementController;
use App\Http\Controllers\Finance\FinancialPortalController;
use App\Http\Controllers\FinancialDocumentController;
use App\Http\Controllers\FinancialReceiptController;
use App\Http\Controllers\HubController;
use App\Http\Controllers\MemberCardValidationController;
use App\Http\Controllers\NotificationCenterController;
use App\Http\Controllers\NotificationPreferenceController;
use App\Http\Controllers\Pdv\PdvController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Provider\ServiceProviderPortalController;
use App\Http\Controllers\PublicFormController;
use App\Http\Controllers\PushDeviceController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Secretary\SecretaryPortalController;
use App\Http\Controllers\Services\ServiceCatalogController;
use App\Http\Controllers\Services\ServiceManagementController;
use App\Http\Controllers\Services\ServiceProviderManagementController;
use App\Http\Controllers\Services\ServiceSimulationController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\WalletController;
use App\Models\Document;
use App\Models\ProviderPaymentRequest;
use App\Models\ServiceExecution;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderPayment;
use App\Models\TenantUser;
use App\Services\AuthenticationRedirector;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

Route::get('/storage/{path}', function (string $path) {
    $path = ltrim(str_replace('\\', '/', $path), '/');

    abort_if($path === '' || str_contains($path, '..') || Str::startsWith($path, '/'), 404);

    $disk = Storage::disk('public');

    abort_unless($disk->exists($path), 404);

    $record = Document::withoutGlobalScopes()->where('disk', 'public')->where('path', $path)
        ->whereIn('documentable_type', [ServiceOrder::class, ServiceOrderPayment::class, ProviderPaymentRequest::class, ServiceExecution::class])
        ->first()
        ?? ServiceOrderPayment::withoutGlobalScopes()->where('receipt_path', $path)->first()
        ?? ProviderPaymentRequest::withoutGlobalScopes()->where('receipt_path', $path)->first()
        ?? ServiceOrder::withoutGlobalScopes()->where('receipt_path', $path)->first();

    if ($record) {
        $user = auth()->user();
        $tenantId = (int) $record->tenant_id;
        abort_unless($user && (int) session('tenant_id') === $tenantId, 403);
        abort_unless($user->hasRole('super_admin') || TenantUser::query()
            ->where('tenant_id', $tenantId)->where('user_id', $user->id)->where('status', true)->exists(), 403);
        $providerOwnsRecord = ServiceOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('service_provider_id', function ($query) use ($tenantId, $user) {
                $query->select('id')->from('service_providers')->where('tenant_id', $tenantId)->where('user_id', $user->id)->limit(1);
            })
            ->where(function ($query) use ($record) {
                if ($record instanceof ServiceOrder) {
                    $query->whereKey($record->id);
                } elseif ($record instanceof ServiceOrderPayment) {
                    $query->whereKey($record->service_order_id);
                } elseif ($record instanceof ProviderPaymentRequest) {
                    $query->whereKey($record->service_order_id);
                } else {
                    $query->whereRaw('1 = 0');
                }
            })->exists();
        abort_unless($providerOwnsRecord || $user->checkPermissionTo('view_service_management'), 403);
    }

    return response()->file($disk->path($path), [
        'Cache-Control' => $record ? 'private, no-store' : 'public, max-age=86400',
    ]);
})->where('path', '.*')->name('storage.public');

// Home route - mostra welcome ou hub se logado
Route::get('/', [HubController::class, 'index'])->middleware('public.headers')->name('home');
Route::get('/hub/ferramentas', [HubController::class, 'tools'])->middleware('auth')->name('hub.tools');
Route::get('/hub/deliveries/{tenant}', [HubController::class, 'deliveryMonth'])->whereNumber('tenant')
    ->middleware(['auth', 'throttle:60,1,hub-delivery-month'])->name('hub.deliveries.month');
Route::get('/hub/deliveries/{tenant}/analytics', [HubController::class, 'deliveryAnalytics'])->whereNumber('tenant')
    ->middleware(['auth', 'throttle:60,1,hub-delivery-analytics'])->name('hub.deliveries.analytics');
Route::get('/hub/deliveries/{tenant}/day', [HubController::class, 'deliveryDay'])->whereNumber('tenant')
    ->middleware(['auth', 'throttle:60,1,hub-delivery-day'])->name('hub.deliveries.day');
Route::get('/hub/agenda/{tenant}', [HubController::class, 'agenda'])->whereNumber('tenant')
    ->middleware(['auth', 'throttle:60,1,hub-agenda'])->name('hub.agenda');
Route::get('/hub/agenda/{tenant}/day', [HubController::class, 'agendaDay'])->whereNumber('tenant')
    ->middleware(['auth', 'throttle:60,1,hub-agenda-day'])->name('hub.agenda.day');
Route::get('/hub/agenda/{tenant}/analytics', [HubController::class, 'agendaAnalytics'])->whereNumber('tenant')
    ->middleware(['auth', 'throttle:60,1,hub-agenda-analytics'])->name('hub.agenda.analytics');
Route::get('/hub/finances/{tenant}', [HubController::class, 'finances'])->whereNumber('tenant')
    ->middleware(['auth', 'throttle:60,1,hub-finances'])->name('hub.finances');
Route::get('/hub/weather/{tenant}', [HubController::class, 'weather'])->whereNumber('tenant')
    ->middleware(['auth', 'throttle:60,1,hub-weather'])->name('hub.weather');
Route::get('/app', function () {
    if ($user = auth()->user()) {
        if (\App\Services\IdentityConfirmation::isAdministrator($user)) {
            if (! \App\Services\IdentityConfirmation::fresh(request(), 60)) {
                session()->forget('identity.confirmation');
            }
        }
        return redirect()->route('home');
    }

    if ($identity = app(\App\Services\MemberCardIdentity::class)->resolve(request())) {
        return redirect()->route('associate.dashboard', ['tenant' => $identity->credential->tenant->slug]);
    }

    return response()->view('app.portal')->withHeaders([
        'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
    ]);
})->middleware('public.headers')->name('app.portal');
Route::get('/sitemap.xml', function () {
    $pages = [
        '/',
        '/legal/',
        '/legal/privacidade.html',
        '/legal/termos.html',
        '/legal/cookies.html',
        '/legal/direitos.html',
        '/legal/exclusao.html',
        '/legal/uso-aceitavel.html',
        '/legal/seguranca.html',
        '/legal/subprocessadores.html',
        '/legal/acessibilidade.html',
    ];

    $urls = collect($pages)->map(fn (string $path) => '<url><loc>'.e(url($path)).'</loc></url>')->implode('');

    return response('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$urls.'</urlset>', 200, [
        'Content-Type' => 'application/xml; charset=UTF-8',
    ]);
})->middleware('public.headers')->name('sitemap');
Route::post('/contato', [PublicFormController::class, 'contact'])
    ->middleware('throttle:5,10')
    ->name('public.contact');
Route::post('/solicitacoes-privacidade', [PublicFormController::class, 'privacy'])
    ->middleware('throttle:3,10')
    ->name('public.privacy');

// Login route (named) — used by authentication redirects
Route::get('/login', function (\Illuminate\Http\Request $request, \App\Services\MemberCardIdentity $cards) {
    if (auth()->check()) {
        return redirect()->to(app(AuthenticationRedirector::class)->pathFor(auth()->user()));
    }

    if (! $request->boolean('account') && ($card = $cards->resolve($request))) {
        return redirect()->route('associate.dashboard', ['tenant' => $card->credential->tenant->slug])->header('Cache-Control', 'no-store, private');
    }

    $mcpAuthorizeTarget = app(AuthenticationRedirector::class)->safeMcpAuthorizeTarget();
    if ($mcpAuthorizeTarget !== null) {
        $request->session()->put('mcp.oauth.pending_authorize_url', $mcpAuthorizeTarget);
    }

    return response()->view('auth.login', [
        'mcpAuthorizePending' => $mcpAuthorizeTarget !== null,
    ])->withHeaders([
        'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        'Pragma' => 'no-cache',
        'Expires' => '0',
    ]);
})->name('login');

Route::get('/auth/state', AuthenticationStateController::class)
    ->middleware('throttle:auth-state')
    ->name('auth.state');

Route::post('/diagnostics/client', ClientDiagnosticController::class)
    ->middleware('throttle:20,1')
    ->name('diagnostics.client');

Route::get('/offline', function () {
    return view('offline');
})->name('offline');

Route::get('/app/version', \App\Http\Controllers\AppVersionController::class)
    ->middleware('throttle:120,1')
    ->name('app.version');

// Google OAuth Routes
Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
    ->middleware('throttle:google-callback')
    ->name('auth.google.callback');
Route::middleware('guest')->group(function () {
    Route::get('/auth/yahoo/redirect', [YahooAuthController::class, 'redirect'])
        ->middleware('throttle:15,1')->name('auth.yahoo.redirect');

    Route::get('/auth/google/native/challenge', [NativeGoogleAuthController::class, 'challenge'])
        ->middleware(['auth.failures:google_native_challenge', 'throttle:google-native'])
        ->name('auth.google.native.challenge');
    Route::post('/auth/google/native', [NativeGoogleAuthController::class, 'login'])
        ->middleware(['auth.failures:google_native', 'throttle:google-native'])
        ->name('auth.google.native');
});
Route::get('/auth/yahoo/callback', [YahooAuthController::class, 'callback'])
    ->middleware('throttle:15,1')->name('auth.yahoo.callback');
Route::get('/auth/google-drive/callback', [GoogleDriveOAuthController::class, 'callback'])
    ->middleware(['auth', 'throttle:google-drive-oauth'])
    ->name('auth.google-drive.callback');
Route::post('/logout', [GoogleAuthController::class, 'logout'])->name('logout');

Route::middleware(['guest', 'webauthn.config'])->group(function () {
    Route::get('/auth/passkey/options', [PasskeyAuthenticationController::class, 'options'])
        ->middleware('throttle:passkey-options')->name('auth.passkey.options');
    Route::post('/auth/passkey/verify', [PasskeyAuthenticationController::class, 'verify'])
        ->middleware(['auth.failures:passkey', 'throttle:passkey-verify'])
        ->name('auth.passkey.verify');
});

Route::middleware('invitation.headers')->group(function () {
    Route::get('/acesso/verificar', [AccessInvitationController::class, 'show'])
        ->name('access.invitation.verify');
    Route::post('/acesso/verificar-codigo', [AccessInvitationController::class, 'verifyCode'])
        ->middleware('throttle:invitation-code')->name('access.invitation.code');
    Route::get('/acesso/criar-passkey', [InvitationPasskeyController::class, 'show'])
        ->name('access.invitation.passkey');
    Route::get('/acesso/passkey/options', [InvitationPasskeyController::class, 'options'])
        ->middleware(['webauthn.config', 'throttle:passkey-options'])->name('access.invitation.passkey.options');
    Route::post('/acesso/passkey', [InvitationPasskeyController::class, 'store'])
        ->middleware(['webauthn.config', 'throttle:passkey-verify'])->name('access.invitation.passkey.store');
    Route::get('/acesso/{token}', [AccessInvitationController::class, 'consume'])
        ->middleware('throttle:invitation-token')->name('access.invitation.consume');
});

Route::get('/session/csrf-token', CsrfTokenController::class)
    ->middleware('throttle:60,1')
    ->name('session.csrf-token');

// Tenant Selection Routes (authenticated users)
Route::middleware('auth')->group(function () {
    Route::get('/mcp/oauth/authorize', [\App\Http\Controllers\Mcp\McpOAuthController::class, 'authorizeForm'])
        ->name('mcp.oauth.authorize');
    Route::post('/mcp/oauth/authorize', [\App\Http\Controllers\Mcp\McpOAuthController::class, 'approveAuthorization'])
        ->middleware('throttle:30,1,mcp-oauth-consent:')
        ->name('mcp.oauth.authorize.store');
    Route::get('/admin/mcp-integrations', fn () => redirect()->route('filament.admin.pages.mcp-integrations-page'));
    Route::get('/super-admin/mcp-integrations', fn () => redirect()->route('filament.super-admin.pages.mcp-integrations-page'));
    Route::get('/identity/confirm', [\App\Http\Controllers\Auth\IdentityConfirmationController::class, 'show'])->name('identity.confirm');
    Route::get('/identity/status', [\App\Http\Controllers\Auth\IdentityConfirmationController::class, 'status'])
        ->middleware('throttle:30,1,identity-status:')->name('identity.status');
    Route::get('/identity/google/native/challenge', [NativeGoogleAuthController::class, 'challenge'])
        ->middleware(['auth.failures:google_native_challenge', 'throttle:google-native'])->name('identity.google.native.challenge');
    Route::post('/identity/google/native', [NativeGoogleAuthController::class, 'login'])
        ->middleware(['auth.failures:google_native', 'throttle:google-native'])->name('identity.google.native.verify');
    Route::post('/identity/lock', [\App\Http\Controllers\Auth\IdentityConfirmationController::class, 'lock'])
        ->middleware('throttle:10,1,identity-lock:')->name('identity.lock');
    Route::post('/identity/device-lock/register', [\App\Http\Controllers\Auth\DeviceBiometricLockController::class, 'register'])
        ->middleware('throttle:15,1,identity-device-lock-register:')->name('identity.device-lock.register');
    Route::post('/identity/device-lock/challenge', [\App\Http\Controllers\Auth\DeviceBiometricLockController::class, 'challenge'])
        ->middleware('throttle:20,1,identity-device-lock-challenge:')->name('identity.device-lock.challenge');
    Route::post('/identity/device-lock/verify', [\App\Http\Controllers\Auth\DeviceBiometricLockController::class, 'verify'])
        ->middleware('throttle:15,1,identity-device-lock-verify:')->name('identity.device-lock.verify');
    Route::delete('/security/device-locks/{deviceBiometricKey}', [\App\Http\Controllers\Auth\DeviceBiometricLockController::class, 'destroy'])
        ->middleware('throttle:15,1,security-device-lock-delete:')->name('security.device-locks.destroy');
    Route::get('/identity/yahoo', [YahooAuthController::class, 'confirm'])
        ->middleware('throttle:10,1,identity-yahoo:')->name('identity.yahoo');
    Route::get('/financial-receipts/{financialReceipt}/print', [FinancialReceiptController::class, 'print'])
        ->name('financial-receipts.print');
    Route::get('/tenant/select', [TenantController::class, 'select'])->name('tenant.select');
    Route::post('/tenant/switch', [TenantController::class, 'switch'])->name('tenant.switch');
    Route::get('/security', [SecurityController::class, 'index'])->name('security.index');
    Route::post('/security/yahoo/link', [YahooAuthController::class, 'link'])
        ->middleware('throttle:10,1')->name('security.yahoo.link');
    Route::post('/notifications/push/devices', [PushDeviceController::class, 'store'])
        ->middleware('throttle:20,1')->name('notifications.push.devices.store');
    Route::delete('/notifications/push/devices', [PushDeviceController::class, 'destroy'])
        ->middleware('throttle:20,1')->name('notifications.push.devices.destroy');
    Route::get('/notifications/push/browser', [\App\Http\Controllers\PushSubscriptionController::class, 'status'])
        ->middleware('throttle:20,1')->name('notifications.push.browser.status');
    Route::post('/notifications/push/browser', [\App\Http\Controllers\PushSubscriptionController::class, 'store'])
        ->middleware('throttle:20,1')->name('notifications.push.browser.store');
    Route::delete('/notifications/push/browser', [\App\Http\Controllers\PushSubscriptionController::class, 'destroy'])
        ->middleware('throttle:20,1')->name('notifications.push.browser.destroy');
    Route::get('/security/reauth/passkey/options', [PasskeyManagementController::class, 'reauthenticationOptions'])
        ->middleware(['webauthn.config', 'throttle:passkey-options'])->name('security.reauth.passkey.options');
    Route::post('/security/reauth/passkey', [PasskeyManagementController::class, 'reauthenticate'])
        ->middleware(['webauthn.config', 'throttle:passkey-verify'])->name('security.reauth.passkey.store');
    Route::middleware(['auth.recent', 'webauthn.config'])->group(function () {
        Route::get('/security/passkeys/options', [PasskeyManagementController::class, 'options'])
            ->middleware('throttle:passkey-options')->name('security.passkeys.options');
        Route::post('/security/passkeys', [PasskeyManagementController::class, 'store'])
            ->middleware('throttle:passkey-verify')->name('security.passkeys.store');
        Route::delete('/security/passkeys/{passkeyId}', [PasskeyManagementController::class, 'revoke'])
            ->name('security.passkeys.revoke');
        Route::delete('/security/passkeys/{passkeyId}/destroy', [PasskeyManagementController::class, 'destroy'])
            ->name('security.passkeys.destroy');
    });
});

// Public Document Verification Routes (no authentication required)
Route::get('/verify/{hash}', [DocumentVerificationController::class, 'verify'])->middleware('throttle.operations:30,1')->name('document.verify');
Route::get('/qrcode/{hash}', [DocumentVerificationController::class, 'qrcode'])->middleware('throttle.operations:60,1')->name('document.qrcode');
Route::get('/receipt/{publicId}', [FinancialDocumentController::class, 'show'])
    ->middleware(['throttle.operations:30,1', 'financial.headers'])->whereUuid('publicId')->name('financial-documents.show');
Route::get('/receipt/{publicId}/qr.svg', [FinancialDocumentController::class, 'qr'])
    ->middleware(['throttle.operations:60,1', 'financial.headers'])->whereUuid('publicId')->name('financial-documents.qr');
Route::get('/comprovante/{publicId}/pdf', [FinancialDocumentController::class, 'pdf'])
    ->middleware(['auth', 'throttle.operations:30,1', 'financial.headers'])->whereUuid('publicId')->name('financial-documents.pdf');
Route::middleware(['auth', 'throttle.operations:10,1'])->group(function (): void {
    Route::post('/receipt/{publicId}/payments', [FinancialDocumentController::class, 'pay'])
        ->whereUuid('publicId')->name('financial-documents.pay');
    Route::post('/receipt/{publicId}/checks', [FinancialDocumentController::class, 'issueCheck'])
        ->whereUuid('publicId')->name('financial-documents.checks.issue');
    Route::post('/receipt/{publicId}/checks/{check}/deliver', [FinancialDocumentController::class, 'deliverCheck'])
        ->whereUuid('publicId')->whereNumber('check')->name('financial-documents.checks.deliver');
    Route::post('/receipt/{publicId}/checks/{check}/cancel', [FinancialDocumentController::class, 'cancelCheck'])
        ->whereUuid('publicId')->whereNumber('check')->name('financial-documents.checks.cancel');
});

// Public Member Card Validation Route (no authentication required)
Route::get('/validate-card/{token}', [MemberCardValidationController::class, 'verifyCard'])
    ->middleware('throttle:20,1')->name('member-card.validate');

// ===========================================================================================
// ROTAS COM PREFIXO DE TENANT (SLUG) - Portais Legados (Associate, Provider, Delivery)
// ===========================================================================================

Route::prefix('{tenant:slug}/notifications')->name('notifications.')->middleware('associate.portal:membership')->group(function () {
    Route::get('/', [NotificationCenterController::class, 'index'])->name('index');
    Route::get('/unread-count', [NotificationCenterController::class, 'unreadCount'])->name('unread-count');
    Route::post('/read-all', [NotificationCenterController::class, 'markAllRead'])->name('read-all');
    Route::post('/{notification}/read', [NotificationCenterController::class, 'markRead'])->name('read');
    Route::get('/{notification}/open', [NotificationCenterController::class, 'open'])->name('open');
});

Route::prefix('{tenant:slug}/associate')->name('associate.')->middleware('associate.portal')->group(function () {
    Route::get('/', [AssociateDashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard', [AssociateDashboardController::class, 'index']);
    Route::get('/weather', [AssociateDashboardController::class, 'weather'])
        ->middleware('throttle:60,1,associate-weather')
        ->name('weather');
    Route::get('/activity/deliveries/month', [AssociateDashboardController::class, 'deliveryMonth'])
        ->middleware('throttle:60,1,associate-delivery-month')
        ->name('activity.deliveries.month');
    Route::get('/activity/deliveries/analytics', [AssociateDashboardController::class, 'deliveryAnalytics'])
        ->middleware('throttle:60,1,associate-delivery-analytics')
        ->name('activity.deliveries.analytics');
    Route::get('/activity/deliveries/day', [AssociateDashboardController::class, 'deliveryDay'])
        ->middleware('throttle:60,1,associate-delivery-day')
        ->name('activity.deliveries.day');
    Route::get('/activity/finances', [AssociateDashboardController::class, 'activityFinances'])
        ->middleware('throttle:60,1,associate-finances')
        ->name('activity.finances');
    Route::get('/data/dashboard', [AssociatePortalDataController::class, 'dashboard'])->name('data.dashboard');
    Route::get('/data/projects', [AssociatePortalDataController::class, 'projects'])->name('data.projects');
    Route::get('/data/deliveries', [AssociatePortalDataController::class, 'deliveries'])->name('data.deliveries');
    Route::get('/data/ledger/{section}', [AssociatePortalDataController::class, 'ledger'])
        ->whereIn('section', ['summary', 'receipts', 'payments', 'transactions'])
        ->name('data.ledger');
    Route::get('/projects', [AssociateDashboardController::class, 'projects'])->name('projects');
    Route::get('/projects/{project}', [AssociateProjectPortalController::class, 'show'])->name('projects.show');
    Route::get('/projects/{project}/simulate', [AssociateProjectPortalController::class, 'simulatorPage'])->name('projects.simulator');
    Route::get('/projects/{project}/data/{section}', [AssociateProjectPortalController::class, 'data'])->name('projects.data');
    Route::get('/projects/{project}/receipts/{receipt}/download', [AssociateProjectPortalController::class, 'downloadReceipt'])->name('projects.receipts.download');
    Route::get('/opportunities', [\App\Http\Controllers\Associate\AssociateOpportunitiesController::class, 'index'])->name('opportunities.index');
    Route::post('/opportunities/{item}/claim', [\App\Http\Controllers\Associate\AssociateOpportunitiesController::class, 'claim'])->whereNumber('item')->middleware('throttle.operations:20,1')->name('opportunities.claim');
    Route::post('/opportunities/allocations/{allocation}/update', [\App\Http\Controllers\Associate\AssociateOpportunitiesController::class, 'updateAllocation'])->whereNumber('allocation')->middleware('throttle.operations:20,1')->name('opportunities.update');
    Route::post('/opportunities/{item}/negotiate', [\App\Http\Controllers\Associate\AssociateOpportunitiesController::class, 'proposeNegotiation'])->whereNumber('item')->middleware('throttle.operations:20,1')->name('opportunities.negotiate');
    Route::post('/opportunities/negotiations/{negotiation}/respond', [\App\Http\Controllers\Associate\AssociateOpportunitiesController::class, 'respondNegotiation'])->whereNumber('negotiation')->middleware('throttle.operations:20,1')->name('opportunities.negotiation.respond');
    Route::get('/deliveries', [AssociateDashboardController::class, 'deliveries'])->name('deliveries');
    Route::get('/services', [AssociateDashboardController::class, 'services'])->name('services');
    Route::get('/ledger', [AssociateDashboardController::class, 'ledger'])->name('ledger');
});

Route::prefix('{tenant:slug}/receiving-unit')->name('buyer.unit-checkin.')->middleware(['public.headers'])->group(function () {
    Route::get('/{token}', [BuyerUnitCheckinController::class, 'show'])
        ->middleware('throttle.operations:60,1')
        ->where('token', '[A-Za-z0-9]{32,64}')
        ->name('show');
    Route::post('/{token}', [BuyerUnitCheckinController::class, 'store'])
        ->middleware('throttle.operations:20,1')
        ->where('token', '[A-Za-z0-9]{32,64}')
        ->name('store');
});

Route::prefix('{tenant:slug}')->middleware(['auth', 'tenant.slug'])->group(function () {
    Route::get('/sgc-keyboard/suggestions', [\App\Http\Controllers\KeyboardSuggestionController::class, 'index'])
        ->middleware('throttle.operations:120,1')
        ->name('sgc-keyboard.suggestions');

    Route::prefix('product-prices')->name('product-prices.')->controller(\App\Http\Controllers\ProductPriceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::prefix('catalog/{entry}/fiscal')->whereNumber('entry')->controller(\App\Http\Controllers\ProductFiscalController::class)->group(function () {
            Route::get('/', 'index')->name('fiscal');
            Route::post('/', 'store')->name('fiscal.store');
            Route::post('/{rule}/close', 'close')->whereNumber('rule')->name('fiscal.close');
        });
        Route::get('/catalog/search', 'searchCatalog')->name('catalog.search');
        Route::get('/catalog', 'catalog')->name('catalog');
        Route::post('/catalog/requests', 'requestCatalog')->name('catalog.request');
        Route::post('/catalog/requests/{proposal}', 'reviewCatalog')->whereNumber('proposal')->name('catalog.review');
        Route::post('/catalog', 'storeCatalog')->name('catalog.store');
        Route::post('/catalog/{entry}/icon', 'updateCatalogIcon')->whereNumber('entry')->name('catalog.icon');
        Route::post('/catalog/{entry}/defaults', 'updateCatalogDefaults')->whereNumber('entry')->name('catalog.defaults');
        Route::post('/products/{product?}', 'saveProduct')->whereNumber('product')->name('product');
        Route::get('/products/{product}', 'productDetail')->whereNumber('product')->name('product.show');
        Route::post('/products/{product}/catalog', 'linkCatalog')->whereNumber('product')->name('product.catalog');
        Route::post('/tables/{table?}', 'saveTable')->whereNumber('table')->name('table');
        Route::get('/tables/{table}', 'show')->whereNumber('table')->name('show');
        Route::post('/tables/{table}/duplicate', 'duplicate')->whereNumber('table')->name('duplicate');
        Route::post('/tables/{table}/revise', 'revise')->whereNumber('table')->name('revise');
        Route::post('/tables/{table}/publish', 'publish')->whereNumber('table')->name('publish');
        Route::post('/tables/{table}/default', 'setDefault')->whereNumber('table')->name('default');
        Route::post('/tables/{table}/adjustment', 'adjustment')->whereNumber('table')->name('adjustment');
        Route::get('/tables/{table}/compare', 'compare')->whereNumber('table')->name('compare');
        Route::post('/tables/{table}/import/preview', 'importPreview')->whereNumber('table')->name('import.preview');
        Route::post('/tables/{table}/import/apply', 'importApply')->whereNumber('table')->name('import.apply');
        Route::get('/tables/{table}/research-pdf', 'research')->whereNumber('table')->name('research');
        Route::post('/tables/{table}/research-pdf', 'downloadResearch')->whereNumber('table')->name('research.download');
        Route::post('/tables/{table}/price', 'savePrice')->whereNumber('table')->name('price');
        Route::post('/tables/{table}/items/{item}/toggle', 'togglePriceItem')->whereNumber(['table', 'item'])->name('toggle-item');
        Route::delete('/tables/{table}/items/{item}', 'removePrice')->whereNumber(['table', 'item'])->name('remove');
        Route::get('/tables/{table}/export/{format}', 'export')->whereNumber('table')->whereIn('format', ['pdf', 'xlsx', 'csv'])->name('export');
    });
    Route::prefix('price-studies')->name('price-studies.')->controller(\App\Http\Controllers\PriceResearchController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{study}', 'show')->whereNumber('study')->name('show');
        Route::get('/{study}/export/{format?}', 'export')->whereNumber('study')->where('format', 'csv|pdf|xlsx')->name('export');
        Route::post('/{study}/quotes', 'quote')->whereNumber('study')->name('quote');
        Route::post('/{study}/approve', 'approve')->whereNumber('study')->name('approve');
    });

    // Isolated operational API. Services fail closed while the rollout flag is disabled.
    Route::prefix('pre-distributions')->name('pre-distributions.')->middleware(\App\Http\Middleware\AuditPreDistributionFailures::class)->group(function () {
        $controller = \App\Http\Controllers\Delivery\PreDistributionController::class;
        Route::get('/', [$controller, 'index'])->name('index');
        Route::get('/catalog', [$controller, 'catalog'])->name('catalog');
        Route::get('/reference-price', [$controller, 'referencePrice'])->name('reference-price');
        Route::post('/', [$controller, 'store'])->middleware('throttle.operations:30,1')->name('store');
        Route::get('/consolidated', [$controller, 'consolidate'])->name('consolidated');
        Route::get('/origins', [$controller, 'origins'])->name('origins');
        Route::get('/snippets', [$controller, 'snippets'])->name('snippets');
        Route::post('/links', [$controller, 'linkExisting'])->middleware('throttle.operations:30,1')->name('links.store');
        Route::post('/reports', [$controller, 'createReport'])->middleware('throttle.operations:10,1')->name('reports.store');
        Route::get('/reports', [$controller, 'reports'])->name('reports.index');
        Route::get('/reports/{report}/pdf', [$controller, 'reportPdf'])->whereNumber('report')->name('reports.pdf');
        Route::get('/reports/{report}', [$controller, 'reportSource'])->whereNumber('report')->name('reports.source');
        Route::post('/links/{link}/reverse', [$controller, 'reverseLink'])->whereNumber('link')->middleware('throttle.operations:30,1')->name('links.reverse');
        Route::get('/{sheet}', [$controller, 'show'])->whereNumber('sheet')->name('show');
        Route::get('/{sheet}/pdf', [$controller, 'sheetPdf'])->whereNumber('sheet')->middleware('throttle.operations:30,1')->name('sheets.pdf');
        Route::get('/{sheet}/table', [$controller, 'sheetTable'])->whereNumber('sheet')->name('sheets.table');
        Route::put('/{sheet}', [$controller, 'update'])->whereNumber('sheet')->middleware('throttle.operations:60,1')->name('update');
        Route::put('/{sheet}/details', [$controller, 'updateDetails'])->whereNumber('sheet')->name('details');
        Route::post('/{sheet}/duplicate', [$controller, 'duplicate'])->whereNumber('sheet')->middleware('throttle.operations:30,1')->name('duplicate');
        Route::post('/{sheet}/transition', [$controller, 'transition'])->whereNumber('sheet')->middleware('throttle.operations:30,1')->name('transition');
        Route::post('/{sheet}/items/{item}/cancel', [$controller, 'cancelItem'])->whereNumber('sheet')->whereNumber('item')->name('items.cancel');
        Route::get('/{sheet}/history', [$controller, 'history'])->whereNumber('sheet')->name('history');
        Route::get('/{sheet}/reconciliation', [$controller, 'reconciliation'])->whereNumber('sheet')->name('reconciliation');
        Route::get('/{sheet}/items/{item}/officials', [$controller, 'officialCandidates'])->whereNumber('sheet')->whereNumber('item')->name('items.officials');
    });

    Route::get('/settings/notifications', [NotificationPreferenceController::class, 'index'])
        ->name('notifications.settings');
    Route::put('/settings/notifications', [NotificationPreferenceController::class, 'update'])
        ->name('notifications.settings.update');

    Route::get('/settings/google-drive/connect', [GoogleDriveOAuthController::class, 'connect'])
        ->middleware(['auth.recent', 'throttle:google-drive-oauth'])
        ->name('settings.google-drive.connect');
    Route::get('/settings/google-drive/destination', [GoogleDriveOAuthController::class, 'destination'])
        ->middleware('throttle.operations:20,1')->name('settings.google-drive.destination');
    Route::post('/settings/google-drive/destination', [GoogleDriveOAuthController::class, 'saveDestination'])
        ->middleware('throttle.operations:10,1')->name('settings.google-drive.destination.save');

    Route::prefix('drive')->name('drive.')->controller(\App\Http\Controllers\DrivePortalController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/files', 'files')->middleware('throttle.operations:120,1')->name('files');
        Route::post('/files', 'store')->middleware('throttle.operations:40,1')->name('store');
        Route::patch('/files/{file}', 'update')->where('file', '[A-Za-z0-9_-]{1,200}')
            ->middleware('throttle.operations:40,1')->name('update');
        Route::get('/files/{file}/download', 'download')->where('file', '[A-Za-z0-9_-]{1,200}')
            ->middleware('throttle.operations:60,1')->name('download');
    });

    Route::prefix('security/associates/{associate}/access')->name('security.associates.access.')->group(function () {
        Route::get('/', [AccessInvitationAdminController::class, 'index'])->name('index');
        Route::post('/invitations', [AccessInvitationAdminController::class, 'store'])
            ->middleware('throttle:invitation-create')->name('store');
        Route::post('/invitations/{invitation}/sent', [AccessInvitationAdminController::class, 'sent'])
            ->middleware('throttle:invitation-send')->name('sent');
        Route::delete('/invitations', [AccessInvitationAdminController::class, 'revokeAll'])
            ->middleware('throttle:10,1,invite-revoke-all')->name('revoke-all');
        Route::delete('/invitations/{invitation}', [AccessInvitationAdminController::class, 'revoke'])
            ->name('revoke');
    });

    Route::prefix('security/members/{membership}/access')->name('security.members.access.')->group(function () {
        Route::get('/', [AccessInvitationAdminController::class, 'memberIndex'])->name('index');
        Route::post('/invitations', [AccessInvitationAdminController::class, 'memberStore'])
            ->middleware('throttle:invitation-create')->name('store');
        Route::post('/invitations/{invitation}/sent', [AccessInvitationAdminController::class, 'memberSent'])
            ->middleware('throttle:invitation-send')->name('sent');
        Route::delete('/invitations', [AccessInvitationAdminController::class, 'memberRevokeAll'])
            ->middleware('throttle:10,1,invite-revoke-all')->name('revoke-all');
        Route::delete('/invitations/{invitation}', [AccessInvitationAdminController::class, 'memberRevoke'])
            ->name('revoke');
    });

    // Profile Routes (Available for all authenticated users)
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile/avatar', [ProfileController::class, 'removeAvatar'])->name('profile.remove-avatar');

    Route::prefix('finance')->name('finance.')->middleware(['any.role:financeiro,tesoureiro,operador_caixa'])->group(function () {
        Route::get('/', [FinancialPortalController::class, 'index'])->name('index');
        Route::get('/document-verification', [DocumentQuickVerificationController::class, 'index'])->name('documents.verify');
        Route::post('/document-verification', [DocumentQuickVerificationController::class, 'verify'])->middleware('throttle.operations:90,1')->name('documents.verify.run');
        Route::get('/receipts', [FinancialPortalController::class, 'receipts'])->name('receipts.index');
        Route::get('/receipts/create', [FinancialPortalController::class, 'create'])->name('receipts.create');
        Route::post('/receipts', [FinancialPortalController::class, 'store'])->middleware('throttle.operations:30,1')->name('receipts.store');
        Route::get('/receipts/{financialReceipt}', [FinancialPortalController::class, 'show'])->name('receipts.show');
        Route::get('/receipts/{financialReceipt}/edit', [FinancialPortalController::class, 'edit'])->name('receipts.edit');
        Route::put('/receipts/{financialReceipt}', [FinancialPortalController::class, 'update'])->middleware('throttle.operations:30,1')->name('receipts.update');
        Route::post('/receipts/{financialReceipt}/issue', [FinancialPortalController::class, 'issue'])->middleware('throttle.operations:15,1')->name('receipts.issue');
        Route::post('/receipts/{financialReceipt}/cancel', [FinancialPortalController::class, 'cancel'])->middleware('throttle.operations:10,1')->name('receipts.cancel');
        Route::get('/receipts/{financialReceipt}/print', [FinancialPortalController::class, 'print'])->name('receipts.print');
        Route::get('/management/{module}', [FinanceManagementController::class, 'index'])->name('management.index');
        Route::get('/management/{module}/data', [FinanceManagementController::class, 'data'])->name('management.data');
        Route::get('/management/{module}/{record}', [FinanceManagementController::class, 'show'])->whereNumber('record')->name('management.show');
        Route::get('/management/{module}/{record}/print', [FinanceManagementController::class, 'print'])->whereNumber('record')->name('management.print');
        Route::post('/management/{module}/data', [FinanceManagementController::class, 'store'])->middleware('throttle.operations:30,1')->name('management.store');
        Route::put('/management/{module}/data/{record}', [FinanceManagementController::class, 'update'])->middleware('throttle.operations:30,1')->name('management.update');
        Route::delete('/management/{module}/data/{record}', [FinanceManagementController::class, 'destroy'])->middleware('throttle.operations:20,1')->name('management.destroy');
    });

    Route::prefix('accounting')
        ->name('accounting.')
        ->group(function () {
            Route::get('/', [AccountingPortalController::class, 'index'])->name('index');
            Route::get('/document-verification', [DocumentQuickVerificationController::class, 'index'])->name('documents.verify');
            Route::post('/document-verification', [DocumentQuickVerificationController::class, 'verify'])->middleware('throttle.operations:90,1')->name('documents.verify.run');
            Route::get('/data/queue', [AccountingPortalController::class, 'queue'])->name('data.queue');
            Route::get('/processes', [AccountingPortalController::class, 'processes'])->name('processes.index');
            Route::get('/reports/analytical-deliveries', [\App\Http\Controllers\Accounting\AnalyticalDeliveryReportController::class, 'index'])
                ->name('reports.analytical-deliveries');
            Route::post('/reports/analytical-deliveries', [\App\Http\Controllers\Accounting\AnalyticalDeliveryReportController::class, 'export'])
                ->middleware('throttle.operations:10,1')->name('reports.analytical-deliveries.export');
            Route::controller(\App\Http\Controllers\Accounting\ProgramDocumentsController::class)
                ->prefix('program-documents')->name('program-documents.')->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('/report', 'generate')->middleware('throttle.operations:10,1')->name('generate');
                    Route::post('/cpr', 'import')->middleware('throttle.operations:6,1')->name('import');
                    Route::post('/invoice', 'importInvoice')->middleware('throttle.operations:6,1')->name('invoice');
                    Route::post('/dossier', 'dossier')->middleware('throttle.operations:6,1')->name('dossier');
                    Route::get('/{record}/file', 'file')->whereNumber('record')->name('file');
                    Route::get('/{record}/review', 'review')->whereNumber('record')->name('review');
                    Route::post('/{record}/approve', 'approve')->whereNumber('record')->middleware('throttle.operations:15,1')->name('approve');
                    Route::post('/{record}/cancel', 'cancel')->whereNumber('record')->middleware('throttle.operations:15,1')->name('cancel');
                    Route::post('/{record}/product-mappings', 'mapProduct')->whereNumber('record')->middleware('throttle.operations:15,1')->name('map-product');
                });
            Route::get('/access', [AccountingAccessController::class, 'index'])->name('access.index');
            Route::post('/access', [AccountingAccessController::class, 'store'])->middleware('throttle.operations:20,1')->name('access.store');
            Route::delete('/access/{scope}', [AccountingAccessController::class, 'destroy'])->middleware('throttle.operations:20,1')->whereNumber('scope')->name('access.destroy');
            Route::get('/billings/create', [AccountingBillingController::class, 'create'])->name('billings.create');
            Route::get('/billings/{receipt}/member-receipts', [\App\Http\Controllers\Accounting\AccountingAssociateReceiptController::class, 'index'])
                ->whereNumber('receipt')->name('billings.member-receipts');
            Route::post('/billings/{receipt}/member-receipts', [\App\Http\Controllers\Accounting\AccountingAssociateReceiptController::class, 'store'])
                ->middleware('throttle.operations:10,1')->whereNumber('receipt')->name('billings.member-receipts.store');
            Route::get('/billings/{receipt}/member-receipts/{associateReceipt}/print', [\App\Http\Controllers\Accounting\AccountingAssociateReceiptController::class, 'print'])
                ->whereNumber('receipt')->whereNumber('associateReceipt')->name('billings.member-receipts.print');
            Route::get('/billings/context', [AccountingBillingController::class, 'context'])->name('billings.context');
            Route::get('/billings/manual', [AccountingBillingController::class, 'manual'])->name('billings.manual');
            Route::post('/billings/select', [AccountingBillingController::class, 'select'])->middleware('throttle.operations:60,1')->name('billings.select');
            Route::post('/billings/preview', [AccountingBillingController::class, 'preview'])->middleware('throttle.operations:60,1')->name('billings.preview');
            Route::post('/billings', [AccountingBillingController::class, 'store'])->middleware('throttle.operations:20,1')->name('billings.store');
            Route::get('/billings/{receipt}/edit', [AccountingBillingController::class, 'edit'])->whereNumber('receipt')->name('billings.edit');
            Route::get('/billings/{receipt}/context', [AccountingBillingController::class, 'context'])->whereNumber('receipt')->name('billings.context.edit');
            Route::get('/billings/{receipt}/manual', [AccountingBillingController::class, 'manual'])->whereNumber('receipt')->name('billings.manual.edit');
            Route::post('/billings/{receipt}/select', [AccountingBillingController::class, 'select'])->middleware('throttle.operations:60,1')->whereNumber('receipt')->name('billings.select.edit');
            Route::post('/billings/{receipt}/preview', [AccountingBillingController::class, 'preview'])->middleware('throttle.operations:60,1')->whereNumber('receipt')->name('billings.preview.edit');
            Route::put('/billings/{receipt}', [AccountingBillingController::class, 'update'])->middleware('throttle.operations:20,1')->whereNumber('receipt')->name('billings.update');
            Route::post('/billings/{receipt}/freeze', [AccountingBillingController::class, 'freeze'])->middleware('throttle.operations:10,1')->whereNumber('receipt')->name('billings.freeze');
            Route::post('/billings/{receipt}/reopen', [AccountingBillingController::class, 'reopen'])->middleware('throttle.operations:10,1')->whereNumber('receipt')->name('billings.reopen');
            Route::post('/billings/{receipt}/payments', [AccountingBillingController::class, 'payment'])->middleware('throttle.operations:20,1')->whereNumber('receipt')->name('billings.payments.store');
            Route::get('/data/processes', [AccountingPortalController::class, 'processesData'])->name('data.processes');
            Route::get('/source-receipts', [AccountingPortalController::class, 'sourceReceipts'])->name('source-receipts.index');
            Route::get('/data/source-receipts', [AccountingPortalController::class, 'sourceReceiptsData'])->name('data.source-receipts');
            Route::get('/data/source-receipts/{associateReceipt}', [AccountingPortalController::class, 'sourceReceiptData'])
                ->whereNumber('associateReceipt')->name('data.source-receipts.show');
            Route::get('/source-receipts/{associateReceipt}/document', [AccountingPortalController::class, 'sourceDocument'])
                ->whereNumber('associateReceipt')->name('source-receipts.document');
            Route::post('/source-receipts/{associateReceipt}/document/refresh', [AccountingPortalController::class, 'refreshSourceDocument'])
                ->middleware('throttle.operations:10,1')->whereNumber('associateReceipt')->name('source-receipts.document.refresh');
            Route::get('/source-receipts/{associateReceipt}/document/status', [AccountingPortalController::class, 'sourceDocumentStatus'])
                ->whereNumber('associateReceipt')->name('source-receipts.document.status');
            Route::post('/processes/{receipt}/document/refresh', [AccountingPortalController::class, 'refreshBillingDocument'])
                ->middleware('throttle.operations:10,1')->whereNumber('receipt')->name('processes.document.refresh');
            Route::get('/processes/{receipt}/document/status', [AccountingPortalController::class, 'billingDocumentStatus'])
                ->whereNumber('receipt')->name('processes.document.status');
            Route::get('/processes/{receipt}', [AccountingPortalController::class, 'show'])
                ->whereNumber('receipt')
                ->name('processes.show');
            Route::get('/processes/{receipt}/reports/{reportType}', [\App\Http\Controllers\Accounting\AccountingDossierReportController::class, 'export'])
                ->middleware('throttle.operations:20,1')->whereNumber('receipt')->whereIn('reportType', ['members', 'acceptance', 'documents'])->name('processes.reports.export');
            Route::get('/data/processes/{receipt}', [AccountingPortalController::class, 'processData'])
                ->whereNumber('receipt')
                ->name('data.processes.show');
            Route::post('/data/processes/{receipt}/integrity/repair', [AccountingPortalController::class, 'repairIntegrity'])
                ->middleware('throttle.operations:10,1')->whereNumber('receipt')->name('data.processes.integrity.repair');
            Route::post('/data/processes/{receipt}/documents', [AccountingPortalController::class, 'storeDocument'])
                ->middleware('throttle.operations:20,1')->whereNumber('receipt')->name('data.processes.documents.store');
            Route::get('/processes/{receipt}/documents/{document}', [AccountingPortalController::class, 'downloadDocument'])
                ->whereNumber(['receipt', 'document'])->name('processes.documents.download');
            Route::delete('/data/processes/{receipt}/documents/{document}', [AccountingPortalController::class, 'destroyDocument'])
                ->middleware('throttle.operations:20,1')->whereNumber(['receipt', 'document'])->name('data.processes.documents.destroy');
            Route::post('/data/processes/{receipt}/conferences/{conference}/review', [AccountingPortalController::class, 'reviewBuyerConference'])
                ->middleware('throttle.operations:20,1')->whereNumber(['receipt', 'conference'])->name('data.processes.conferences.review');
            Route::post('/data/processes/{receipt}/authorization/send', [AccountingPortalController::class, 'sendAuthorization'])
                ->middleware('throttle.operations:20,1')->whereNumber('receipt')->name('data.processes.authorization.send');
            Route::post('/data/processes/{receipt}/authorization/access', [AccountingPortalController::class, 'storeAuthorizationAccess'])
                ->middleware('throttle.operations:10,1')->whereNumber('receipt')->name('data.processes.authorization.access');
            Route::post('/data/processes/{receipt}/authorizations/{billingAuthorization}/cancel', [AccountingPortalController::class, 'cancelAuthorization'])
                ->middleware('throttle.operations:10,1')->whereNumber('receipt')->whereNumber('billingAuthorization')->name('data.processes.authorization.cancel');
            Route::get('/fiscal', [AccountingFiscalController::class, 'index'])->name('fiscal.index');
            Route::get('/data/fiscal', [AccountingFiscalController::class, 'data'])->name('fiscal.data');
            Route::get('/fiscal/settings', [AccountingFiscalController::class, 'settings'])->name('fiscal.settings');
            Route::post('/fiscal/settings', [AccountingFiscalController::class, 'storeSettings'])->middleware('throttle.operations:20,1')->name('fiscal.settings.store');
            Route::get('/fiscal/{receipt}/billing-sheet', [AccountingFiscalController::class, 'billingSheet'])->whereNumber('receipt')->name('fiscal.billing-sheet');
            Route::get('/fiscal/{receipt}', [AccountingFiscalController::class, 'show'])->whereNumber('receipt')->name('fiscal.show');
            Route::post('/fiscal/{receipt}/prepare', [AccountingFiscalController::class, 'prepare'])->middleware('throttle.operations:20,1')->whereNumber('receipt')->name('fiscal.prepare');
        });

    Route::prefix('delivery/conference-sheets')->name('delivery.conference-sheets.')->group(function () {
        Route::get('/', [DeliveryConferenceSheetController::class, 'index'])->name('index');
        Route::post('/', [DeliveryConferenceSheetController::class, 'store'])->middleware('throttle.operations:30,1')->name('store');
        Route::get('/eligible', [DeliveryConferenceSheetController::class, 'eligible'])->middleware('throttle.operations:60,1')->name('eligible');
        Route::post('/prepare-billing', [DeliveryConferenceSheetController::class, 'prepareBilling'])->middleware('throttle.operations:10,1')->name('prepare-billing');
        Route::get('/{sheet}', [DeliveryConferenceSheetController::class, 'show'])->whereNumber('sheet')->name('show');
        Route::get('/{sheet}/preview', [DeliveryConferenceSheetController::class, 'preview'])->whereNumber('sheet')->name('preview');
        Route::get('/{sheet}/pdf', [DeliveryConferenceSheetController::class, 'download'])->whereNumber('sheet')->name('pdf');
        Route::put('/{sheet}', [DeliveryConferenceSheetController::class, 'update'])->middleware('throttle.operations:20,1')->whereNumber('sheet')->name('update');
        Route::post('/{sheet}/issue', [DeliveryConferenceSheetController::class, 'issue'])->middleware('throttle.operations:10,1')->whereNumber('sheet')->name('issue');
        Route::post('/{sheet}/review', [DeliveryConferenceSheetController::class, 'review'])->middleware('throttle.operations:20,1')->whereNumber('sheet')->name('review');
        Route::post('/{sheet}/documents', [DeliveryConferenceSheetController::class, 'upload'])->middleware('throttle.operations:20,1')->whereNumber('sheet')->name('documents.store');
        Route::get('/{sheet}/documents/{document}', [DeliveryConferenceSheetController::class, 'document'])->whereNumber(['sheet', 'document'])->name('documents.download');
        Route::post('/{sheet}/revision', [DeliveryConferenceSheetController::class, 'revision'])->middleware('throttle.operations:10,1')->whereNumber('sheet')->name('revision');
        Route::post('/{sheet}/cancel', [DeliveryConferenceSheetController::class, 'cancel'])->middleware('throttle.operations:10,1')->whereNumber('sheet')->name('cancel');
    });

    Route::prefix('secretary')->name('secretary.')->group(function () {
        Route::get('/', [SecretaryPortalController::class, 'index'])->name('index');
        Route::controller(\App\Http\Controllers\Secretary\DocumentLibraryController::class)->prefix('library')->name('library.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{preset}/preview', 'preview')->whereNumber('preset')->middleware('throttle.operations:20,1')->name('preview');
            Route::post('/{preset}', 'activate')->whereNumber('preset')->middleware('throttle.operations:30,1')->name('activate');
            Route::delete('/activations/{activation}', 'deactivate')->whereNumber('activation')->middleware('throttle.operations:30,1')->name('deactivate');
        });
        Route::get('/data', [SecretaryPortalController::class, 'data'])->name('data');
        Route::get('/system-pdfs', [SecretaryPortalController::class, 'systemIndex'])->name('system.index');
        Route::get('/system-pdfs/{key}/edit', [SecretaryPortalController::class, 'editSystemDefault'])->name('system.edit');
        Route::post('/system-pdfs/{key}/preview', [SecretaryPortalController::class, 'previewSystem'])->middleware('throttle.operations:20,1')->name('system.preview');
        Route::post('/system-pdfs/{key}', [SecretaryPortalController::class, 'storeSystemDefault'])->middleware('throttle.operations:30,1')->name('system.store');
        Route::get('/templates/create', [SecretaryPortalController::class, 'createTemplate'])->name('templates.create');
        Route::post('/templates', [SecretaryPortalController::class, 'storeTemplate'])->middleware('throttle.operations:30,1')->name('templates.store');
        Route::get('/templates/{template}/edit', [SecretaryPortalController::class, 'editTemplate'])->name('templates.edit');
        Route::put('/templates/{template}', [SecretaryPortalController::class, 'updateTemplate'])->middleware('throttle.operations:30,1')->name('templates.update');
        Route::delete('/templates/{template}', [SecretaryPortalController::class, 'destroyTemplate'])->middleware('throttle.operations:12,1')->name('templates.destroy');
        Route::get('/templates/{template}/preview', [SecretaryPortalController::class, 'previewTemplate'])->name('templates.preview');
        Route::get('/models/{base}/preview', [SecretaryPortalController::class, 'previewModel'])->middleware('throttle.operations:20,1')->name('models.preview');
        Route::get('/layouts/create', [SecretaryPortalController::class, 'createLayout'])->name('layouts.create');
        Route::post('/layouts/preview', [SecretaryPortalController::class, 'previewLayout'])->middleware('throttle.operations:20,1')->name('layouts.preview');
        Route::match(['get','post'], '/report-table', [SecretaryPortalController::class, 'reportTable'])->middleware(['any.role:registrador_entregas','throttle.operations:15,1'])->name('report-table');
        Route::post('/layouts', [SecretaryPortalController::class, 'storeLayout'])->middleware('throttle.operations:30,1')->name('layouts.store');
        Route::get('/layouts/{layout}/edit', [SecretaryPortalController::class, 'editLayout'])->name('layouts.edit');
        Route::get('/layouts/{layout}/fragment', [SecretaryPortalController::class, 'layoutFragment'])->whereNumber('layout')->name('layouts.fragment');
        Route::put('/layouts/{layout}', [SecretaryPortalController::class, 'updateLayout'])->middleware('throttle.operations:30,1')->name('layouts.update');
        Route::delete('/layouts/{layout}', [SecretaryPortalController::class, 'destroyLayout'])->middleware('throttle.operations:12,1')->name('layouts.destroy');
        Route::get('/documents/create', [SecretaryPortalController::class, 'createDocument'])->name('documents.create');
        Route::post('/documents', [SecretaryPortalController::class, 'storeDocument'])->middleware('throttle.operations:30,1')->name('documents.store');
        Route::post('/documents/letter-preview', [SecretaryPortalController::class, 'previewLetterContents'])->middleware('throttle.operations:20,1')->name('documents.letter-preview');
        Route::get('/documents/{document}/edit', [SecretaryPortalController::class, 'editDocument'])->name('documents.edit');
        Route::put('/documents/{document}', [SecretaryPortalController::class, 'updateDocument'])->middleware('throttle.operations:30,1')->name('documents.update');
        Route::delete('/documents/{document}', [SecretaryPortalController::class, 'destroyDocument'])->middleware('throttle.operations:12,1')->name('documents.destroy');
        Route::get('/documents/{document}/preview', [SecretaryPortalController::class, 'previewDocument'])->name('documents.preview');
        Route::get('/documents/{document}/revisions/{revision}', [SecretaryPortalController::class, 'previewRevision'])->whereNumber('revision')->name('documents.revisions.preview');
        Route::post('/documents/{document}/issue', [SecretaryPortalController::class, 'issueDocument'])->middleware('throttle.operations:12,1')->name('documents.issue');
        Route::post('/documents/{document}/cancel', [SecretaryPortalController::class, 'cancelDocument'])->middleware('throttle.operations:12,1')->name('documents.cancel');
        Route::get('/images', [SecretaryPortalController::class, 'listImages'])->name('images.index');
        Route::get('/images/{image}', [SecretaryPortalController::class, 'showImage'])->whereNumber('image')->name('images.show');
        Route::post('/images', [SecretaryPortalController::class, 'uploadImage'])->middleware('throttle.operations:20,1')->name('images.store');
        Route::delete('/images/{image}', [SecretaryPortalController::class, 'removeImage'])->whereNumber('image')->middleware('throttle.operations:15,1')->name('images.destroy');
        Route::post('/markdown', [SecretaryPortalController::class, 'importMarkdown'])->middleware('throttle.operations:30,1')->name('markdown');
        Route::post('/snippets', [SecretaryPortalController::class, 'storeSnippet'])->middleware('throttle.operations:20,1')->name('snippets.store');
    });

    // Report Routes (Authenticated — relying on session tenant_id)
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/associate-deliveries/{associate}', [ReportController::class, 'associateDeliveries'])
            ->name('associate-deliveries');
    });

    // Wallet / Digital Card Routes (Available for all authenticated users)
    Route::get('/wallet', [WalletController::class, 'show'])->name('wallet.show');
    Route::get('/wallet/print-card', [WalletController::class, 'printCard'])->name('wallet.print-card');
    Route::get('/wallet/credential', [WalletController::class, 'show'])->middleware('identity.recent:recent')->name('wallet.credential');
    Route::get('/wallet/credential/pdf', [WalletController::class, 'printCard'])->middleware('identity.recent:recent')->name('wallet.credential.pdf');

    // Explicit prefixes keep automatic requests from consuming the quota of another action.
    Route::prefix('services-management')->name('services.')->group(function () {
        Route::get('/simulations', [ServiceSimulationController::class, 'index'])->name('simulations.index');
        Route::post('/simulations', [ServiceSimulationController::class, 'store'])->middleware('throttle.operations:30,1')->name('simulations.store');
        Route::get('/simulations/{simulation}', [ServiceSimulationController::class, 'show'])->whereNumber('simulation')->name('simulations.show');
        Route::delete('/simulations/{simulation}', [ServiceSimulationController::class, 'destroy'])->middleware('throttle.operations:30,1')->whereNumber('simulation')->name('simulations.destroy');
        Route::get('/', [ServiceManagementController::class, 'index'])->name('management.index');
        Route::get('/orders/create', [ServiceManagementController::class, 'create'])->name('management.create');
        Route::post('/orders', [ServiceManagementController::class, 'store'])->middleware('throttle.operations:30,1')->name('management.store');
        Route::post('/orders/batch', [ServiceManagementController::class, 'batch'])->middleware('throttle.operations:15,1')->name('management.batch');
        Route::get('/orders/{order}/edit', [ServiceManagementController::class, 'edit'])->whereNumber('order')->name('management.edit');
        Route::patch('/orders/{order}/execution', [ServiceManagementController::class, 'updateExecutionRow'])->whereNumber('order')->middleware('throttle.operations:40,1')->name('management.execution.row');
        Route::put('/orders/{order}', [ServiceManagementController::class, 'update'])->whereNumber('order')->middleware('throttle.operations:30,1')->name('management.update');
        Route::delete('/orders/{order}', [ServiceManagementController::class, 'remove'])->whereNumber('order')->middleware('throttle.operations:20,1')->name('management.remove');
        Route::post('/orders/{order}/bill', [ServiceManagementController::class, 'bill'])->whereNumber('order')->middleware('throttle.operations:20,1')->name('management.bill');
        Route::get('/expenses', [ServiceProviderPortalController::class, 'expenses'])->name('management.expenses');
        Route::post('/expenses', [ServiceProviderPortalController::class, 'storeExpense'])->middleware('throttle.operations:20,1')->name('management.expenses.store');
        Route::post('/expenses/link', [ServiceProviderPortalController::class, 'linkExpense'])->middleware('throttle.operations:20,1')->name('management.expenses.link');
        Route::get('/expenses/{expense}', [ServiceProviderPortalController::class, 'showExpense'])->whereNumber('expense')->name('management.expenses.show');
        Route::patch('/expenses/{expense}', [ServiceProviderPortalController::class, 'manageExpense'])->whereNumber('expense')->middleware('throttle.operations:20,1')->name('management.expenses.manage');
        Route::get('/expenses/documents/{document}', [ServiceProviderPortalController::class, 'expenseDocument'])->whereNumber('document')->name('management.expenses.documents.show');
        Route::get('/orders/{order}', [ServiceManagementController::class, 'show'])->whereNumber('order')->name('management.show');
        Route::get('/orders/{order}/execute', [ServiceManagementController::class, 'execute'])->whereNumber('order')->name('management.execute');
        Route::post('/orders/{order}/execute/preview', [ServiceManagementController::class, 'previewExecution'])->middleware('throttle.operations:60,1')->whereNumber('order')->name('management.execute.preview');
        Route::post('/orders/{order}/execute/start', [ServiceManagementController::class, 'startExecution'])->middleware('throttle.operations:20,1')->whereNumber('order')->name('management.execute.start');
        Route::put('/orders/{order}/execute/draft', [ServiceManagementController::class, 'draftExecution'])->middleware('throttle.operations:60,1')->whereNumber('order')->name('management.execute.draft');
        Route::post('/orders/{order}/execute/submit', [ServiceManagementController::class, 'submitExecution'])->middleware('throttle.operations:20,1')->whereNumber('order')->name('management.execute.submit');
        Route::post('/orders/{order}/execute/approve', [ServiceManagementController::class, 'approveExecution'])->middleware('throttle.operations:20,1')->whereNumber('order')->name('management.execute.approve');
        Route::post('/orders/{order}/approve', [ServiceManagementController::class, 'approve'])->middleware('throttle.operations:20,1')->whereNumber('order')->name('management.approve');
        Route::post('/orders/{order}/correction', [ServiceManagementController::class, 'correction'])->middleware('throttle.operations:20,1')->whereNumber('order')->name('management.correction');
        Route::post('/obligations/{obligation}/payments', [ServiceManagementController::class, 'payment'])->middleware('throttle.operations:20,1')->whereNumber('obligation')->name('management.payments.store');
        Route::post('/payments/{payment}/reverse', [ServiceManagementController::class, 'reverse'])->middleware('throttle.operations:10,1')->whereNumber('payment')->name('management.payments.reverse');
        Route::post('/payments/{payment}/correct-account', [ServiceManagementController::class, 'correctReceiptAccount'])->middleware('throttle.operations:10,1')->whereNumber('payment')->name('management.payments.correct-account');
        Route::post('/orders/{order}/resources', [ServiceManagementController::class, 'resource'])->middleware('throttle.operations:20,1')->whereNumber('order')->name('management.resources.store');
        Route::patch('/orders/{order}/beneficiary', [ServiceManagementController::class, 'updateBeneficiary'])->middleware('throttle.operations:30,1')->whereNumber('order')->name('management.beneficiary.update');
        Route::post('/obligations/{obligation}/provider-rate', [ServiceManagementController::class, 'updateProviderRate'])->middleware('throttle.operations:20,1')->whereNumber('obligation')->name('management.provider-rate.update');
        Route::post('/obligations/{obligation}/customer-rate', [ServiceManagementController::class, 'updateCustomerRate'])->middleware('throttle.operations:20,1')->whereNumber('obligation')->name('management.customer-rate.update');
        Route::post('/obligations/{obligation}/adjustments', [ServiceManagementController::class, 'adjustment'])->middleware('throttle.operations:20,1')->whereNumber('obligation')->name('management.adjustments.store');
        Route::get('/reports', [ServiceManagementController::class, 'reports'])->name('management.reports');
        Route::post('/reports/document', [ServiceManagementController::class, 'generateReport'])->middleware('throttle.operations:10,1')->name('management.reports.document');
        Route::get('/agreements', [ServiceManagementController::class, 'agreements'])->name('management.agreements');
        Route::get('/agreements/create', [ServiceManagementController::class, 'agreements'])->name('management.agreements.create');
        Route::post('/agreements', [ServiceManagementController::class, 'negotiate'])->middleware('throttle.operations:10,1')->name('management.agreements.store');
        Route::get('/agreements/{agreement}', [ServiceManagementController::class, 'agreements'])->whereNumber('agreement')->name('management.agreements.show');
        Route::post('/agreements/{agreement}/payments', [ServiceManagementController::class, 'payAgreement'])->middleware('throttle.operations:20,1')->whereNumber('agreement')->name('management.agreements.payments');
        Route::patch('/agreements/{agreement}/installments/{installment}', [ServiceManagementController::class, 'rescheduleAgreementInstallment'])->middleware('throttle.operations:20,1')->whereNumber(['agreement', 'installment'])->name('management.agreements.installments.update');
        Route::get('/payments/{payment}/receipt', [ServiceManagementController::class, 'paymentReceipt'])->whereNumber('payment')->name('management.payments.receipt');
        Route::get('/payments/{payment}/proof', [ServiceManagementController::class, 'paymentProof'])->whereNumber('payment')->name('management.payments.proof');
        Route::delete('/agreements/{agreement}', [ServiceManagementController::class, 'cancelAgreement'])->middleware('throttle.operations:10,1')->whereNumber('agreement')->name('management.agreements.cancel');
        Route::post('/agreements/{agreement}/document', [ServiceManagementController::class, 'regenerateAgreementDocument'])->middleware('throttle.operations:10,1')->whereNumber('agreement')->name('management.agreements.document');
        Route::post('/agreements/{agreement}/installments/{installment}/payment', [ServiceManagementController::class, 'payAgreementInstallment'])->middleware('throttle.operations:20,1')->whereNumber('agreement')->whereNumber('installment')->name('management.agreements.installments.payment');
        Route::post('/orders/{order}/documents', [ServiceManagementController::class, 'generateOrderDocument'])->middleware('throttle.operations:10,1')->whereNumber('order')->name('management.documents.generate');
        Route::get('/orders/{order}/documents', [ServiceManagementController::class, 'generateOrderDocument'])->middleware('throttle.operations:30,1')->whereNumber('order')->name('management.orders.documents');
        Route::get('/documents/{document}', [ServiceManagementController::class, 'document'])->whereNumber('document')->name('management.documents.download');
        Route::get('/evidences/{evidence}', [ServiceManagementController::class, 'evidence'])->whereNumber('evidence')->name('management.evidences.download');
        Route::get('/catalog', [ServiceCatalogController::class, 'index'])->name('catalog.index');
        Route::get('/catalog/create', [ServiceCatalogController::class, 'create'])->name('catalog.create');
        Route::post('/catalog', [ServiceCatalogController::class, 'store'])->middleware('throttle.operations:20,1')->name('catalog.store');
        Route::delete('/catalog/{service}', [ServiceCatalogController::class, 'remove'])->middleware('throttle.operations:10,1')->whereNumber('service')->name('catalog.remove');
        Route::get('/catalog/versions/{version}', [ServiceCatalogController::class, 'show'])->whereNumber('version')->name('catalog.show');
        Route::patch('/catalog/{service}/name', [ServiceCatalogController::class, 'rename'])->middleware('throttle.operations:20,1')->whereNumber('service')->name('catalog.rename');
        Route::post('/catalog/versions/{version}/edit', [ServiceCatalogController::class, 'edit'])->middleware('throttle.operations:20,1')->whereNumber('version')->name('catalog.edit');
        Route::put('/catalog/versions/{version}', [ServiceCatalogController::class, 'update'])->middleware('throttle.operations:20,1')->whereNumber('version')->name('catalog.update');
        Route::patch('/catalog/versions/{version}/prices', [ServiceCatalogController::class, 'updatePrices'])->middleware('throttle.operations:20,1')->whereNumber('version')->name('catalog.prices.update');
        Route::post('/catalog/versions/{version}/fields', [ServiceCatalogController::class, 'field'])->middleware('throttle.operations:30,1')->whereNumber('version')->name('catalog.fields.store');
        Route::put('/catalog/versions/{version}/fields/{field}', [ServiceCatalogController::class, 'updateField'])->middleware('throttle.operations:30,1')->whereNumber(['version', 'field'])->name('catalog.fields.update');
        Route::delete('/catalog/versions/{version}/fields/{field}', [ServiceCatalogController::class, 'deleteField'])->middleware('throttle.operations:20,1')->whereNumber(['version', 'field'])->name('catalog.fields.delete');
        Route::post('/catalog/versions/{version}/publish', [ServiceCatalogController::class, 'publish'])->middleware('throttle.operations:10,1')->whereNumber('version')->name('catalog.publish');
        Route::post('/catalog/versions/{version}/active', [ServiceCatalogController::class, 'active'])->middleware('throttle.operations:10,1')->whereNumber('version')->name('catalog.active');
        Route::post('/catalog/versions/{version}/clone', [ServiceCatalogController::class, 'clone'])->middleware('throttle.operations:10,1')->whereNumber('version')->name('catalog.clone');
        Route::post('/catalog/versions/{version}/rates', [ServiceCatalogController::class, 'rate'])->middleware('throttle.operations:20,1')->whereNumber('version')->name('catalog.rates.store');
        Route::get('/catalog/versions/{version}/preview', [ServiceCatalogController::class, 'preview'])->whereNumber('version')->name('catalog.preview');
        Route::get('/providers', [ServiceProviderManagementController::class, 'index'])->name('providers.index');
        Route::get('/providers/create', [ServiceProviderManagementController::class, 'create'])->name('providers.create');
        Route::post('/providers', [ServiceProviderManagementController::class, 'store'])->middleware('throttle.operations:20,1')->name('providers.store');
        Route::get('/providers/{provider}/edit', [ServiceProviderManagementController::class, 'edit'])->whereNumber('provider')->name('providers.edit');
        Route::put('/providers/{provider}', [ServiceProviderManagementController::class, 'update'])->middleware('throttle.operations:20,1')->whereNumber('provider')->name('providers.update');
    });

    Route::prefix('provider')->name('provider.')->group(function () {
        Route::get('/offline/data', [ServiceProviderPortalController::class, 'offlineData'])->middleware('throttle.operations:24,1')->name('offline.data');
        Route::post('/offline/sync', [ServiceProviderPortalController::class, 'offlineSync'])->middleware('throttle.operations:30,1')->name('offline.sync');
        Route::get('/dashboard', [ServiceProviderPortalController::class, 'index'])->name('dashboard');
        Route::get('/orders', [ServiceProviderPortalController::class, 'orders'])->name('orders');
        Route::get('/orders/create', [ServiceProviderPortalController::class, 'create'])->name('orders.create');
        Route::post('/orders', [ServiceProviderPortalController::class, 'store'])->middleware('throttle.operations:30,1')->name('orders.store');
        Route::get('/orders/{order}', [ServiceProviderPortalController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::get('/orders/{order}/beneficiary-copy', [ServiceProviderPortalController::class, 'beneficiaryOrderPdf'])->middleware('throttle.operations:30,1')->whereNumber('order')->name('orders.beneficiary-copy');
        Route::post('/orders/{order}/start', [ServiceProviderPortalController::class, 'start'])->middleware('throttle.operations:20,1')->whereNumber('order')->name('orders.start');
        Route::put('/orders/{order}/draft', [ServiceProviderPortalController::class, 'draft'])->middleware('throttle.operations:60,1')->whereNumber('order')->name('orders.draft');
        Route::post('/orders/{order}/submit', [ServiceProviderPortalController::class, 'submit'])->middleware('throttle.operations:20,1')->whereNumber('order')->name('orders.submit');
        Route::post('/orders/{order}/preview', [ServiceProviderPortalController::class, 'previewExecution'])->middleware('throttle.operations:60,1')->whereNumber('order')->name('orders.preview');
        Route::post('/orders/{order}/approve', [ServiceProviderPortalController::class, 'approve'])->middleware('throttle.operations:20,1')->whereNumber('order')->name('orders.approve');
        Route::post('/orders/{order}/evidences', [ServiceProviderPortalController::class, 'upload'])->middleware('throttle.operations:20,1')->whereNumber('order')->name('orders.evidences.store');
        Route::post('/orders/{order}/resources', [ServiceProviderPortalController::class, 'resource'])->middleware('throttle.operations:20,1')->whereNumber('order')->name('orders.resources.store');
        Route::get('/evidences/{evidence}', [ServiceProviderPortalController::class, 'evidence'])->whereNumber('evidence')->name('evidences.download');
        Route::get('/financial', [ServiceProviderPortalController::class, 'financial'])->name('financial');
        Route::post('/financial/payout-requests', [ServiceProviderPortalController::class, 'payout'])->middleware('throttle.operations:10,1')->name('financial.payout');
        Route::get('/expenses', [ServiceProviderPortalController::class, 'expenses'])->name('expenses');
        Route::post('/expenses', [ServiceProviderPortalController::class, 'storeExpense'])->middleware('throttle.operations:20,1')->name('expenses.store');
        Route::get('/expenses/{expense}', [ServiceProviderPortalController::class, 'showExpense'])->whereNumber('expense')->name('expenses.show');
        Route::patch('/expenses/{expense}', [ServiceProviderPortalController::class, 'manageExpense'])->whereNumber('expense')->middleware('throttle.operations:20,1')->name('expenses.manage');
        Route::get('/expenses/documents/{document}', [ServiceProviderPortalController::class, 'expenseDocument'])->whereNumber('document')->name('expenses.documents.show');
    });

    // Delivery Registration Routes (Mobile-friendly for delivery recorders)
    Route::prefix('delivery')->name('delivery.')->middleware(['any.role:registrador_entregas'])->group(function () {
        Route::get('/', [DeliveryRegistrationController::class, 'index'])->name('dashboard');
        Route::get('/projects/{project}/register', [DeliveryRegistrationController::class, 'register'])->name('register');
        Route::post('/projects/{project}/register', [DeliveryRegistrationController::class, 'store'])->name('store');
        Route::post('/projects/{project}/register-batch', [DeliveryRegistrationController::class, 'storeBatch'])->name('store-batch');
        Route::get('/customers', [DeliveryRegistrationController::class, 'getCustomers'])->name('customers');
        Route::delete('/deliveries/{delivery}', [DeliveryRegistrationController::class, 'deleteDelivery'])->name('deliveries.delete');
        Route::post('/deliveries/{delivery}/confirmation', [DeliveryRegistrationController::class, 'issueDeliveryDeleteConfirmation'])
            ->middleware('throttle.operations:10,1')->name('deliveries.confirmation');
        Route::get('/projects/{project}/demands', [DeliveryRegistrationController::class, 'getProjectDemands'])->name('projects.demands');
        Route::get('/projects/{project}/deliveries-json', [DeliveryRegistrationController::class, 'getProjectDeliveries'])->name('projects.deliveries-json');
        Route::get('/projects/{project}/deliveries-data', [DeliveryRegistrationController::class, 'projectDeliveriesData'])->name('projects.deliveries-data');
        Route::get('/projects/{project}/integrity', [DeliveryRegistrationController::class, 'getProjectIntegrity'])->name('projects.integrity');
        Route::post('/projects/{project}/integrity/resolve', [DeliveryRegistrationController::class, 'resolveIntegrityIssue'])->name('projects.integrity.resolve');
        Route::get('/projects/{project}/distributions/deleted', [DeliveryRegistrationController::class, 'deletedDistributions'])->name('projects.distributions.deleted');
        Route::post('/projects/{project}/distributions/{distribution}/restore', [DeliveryRegistrationController::class, 'restoreDeletedDistribution'])->name('projects.distributions.restore');
        Route::get('/projects/{project}/stock-summary', [DeliveryRegistrationController::class, 'getProjectStockSummary'])->name('projects.stock-summary');
        Route::get('/projects/{project}/associates/{associate}/deliveries', [DeliveryRegistrationController::class, 'getAssociateDeliveries'])->name('associates.deliveries');
        Route::get('/projects/{project}/associates/{associate}/simulate', [DeliveryRegistrationController::class, 'simulateAssociate'])->name('projects.associates.simulator');
        Route::get('/projects/{project}/associates/{associate}/simulate-data', [DeliveryRegistrationController::class, 'simulateAssociateData'])->name('projects.associates.simulator.data');
        Route::get('/projects/{project}/deliveries', [DeliveryRegistrationController::class, 'projectDeliveries'])->name('projects.deliveries');
        Route::post('/deliveries/{delivery}/approve', [DeliveryRegistrationController::class, 'approveDelivery'])->name('deliveries.approve');
        Route::post('/deliveries/{delivery}/reject', [DeliveryRegistrationController::class, 'rejectDelivery'])->name('deliveries.reject');
        Route::post('/deliveries/{delivery}/return', [DeliveryRegistrationController::class, 'returnDelivery'])->name('deliveries.return');
        Route::post('/deliveries/{delivery}/distribute', [DeliveryRegistrationController::class, 'distribute'])->name('deliveries.distribute');
        Route::get('/deliveries/{delivery}/customers/{customer}/price', [DeliveryRegistrationController::class, 'distributionPrice'])->name('deliveries.customers.price');
        Route::put('/deliveries/{delivery}/customers/{customer}/price', [DeliveryRegistrationController::class, 'updateDistributionPrice'])->name('deliveries.customers.price.update');
        Route::delete('/distributions/{distribution}', [DeliveryRegistrationController::class, 'deleteDistribution'])->name('distributions.delete');
        Route::post('/distributions/{distribution}/confirmation', [DeliveryRegistrationController::class, 'issueDistributionDeleteConfirmation'])
            ->middleware('throttle.operations:10,1')->name('distributions.confirmation');
        Route::put('/distributions/{distribution}', [DeliveryRegistrationController::class, 'updateDistribution'])->name('distributions.update');
        Route::put('/deliveries/{delivery}', [DeliveryRegistrationController::class, 'updateDelivery'])->name('deliveries.update');
        Route::post('/projects/{project}/start', [DeliveryRegistrationController::class, 'startProject'])->name('projects.start');
        Route::post('/projects/{project}/finalize', [DeliveryRegistrationController::class, 'finalizeProject'])->name('projects.finalize');
        Route::post('/projects/{project}/deliver-to-client', [DeliveryRegistrationController::class, 'deliverToClient'])->name('projects.deliver-to-client');

        // Relatórios operacionais (filtros e dados resolvidos no backend do projeto)
        Route::get('/projects/{project}/reports/options', [DeliveryReportController::class, 'options'])->name('projects.reports.options');
        Route::get('/projects/{project}/planning', [\App\Http\Controllers\Delivery\ProjectPlanningController::class, 'index'])->name('projects.planning');
        Route::post('/projects/{project}/planning/{action}', [\App\Http\Controllers\Delivery\ProjectPlanningController::class, 'store'])
            ->whereIn('action', ['settings', 'groups', 'population', 'products', 'rules', 'consumption', 'nutrients', 'food-profiles', 'nutrition-targets', 'recipes', 'menus'])->name('projects.planning.store');
        Route::get('/projects/{project}/planning/menus/{menu}', [\App\Http\Controllers\Delivery\ProjectMenuController::class, 'show'])->name('projects.menus.show');
        Route::post('/projects/{project}/planning/menus/{menu}/{action}', [\App\Http\Controllers\Delivery\ProjectMenuController::class, 'store'])
            ->whereIn('action', ['meal', 'remove-meal', 'transition', 'clone'])->name('projects.menus.store');
        Route::get('/projects/{project}/planning/snapshots/{snapshot}', [\App\Http\Controllers\Delivery\ProjectPlanningController::class, 'snapshot'])->name('projects.planning.snapshot');
        Route::put('/projects/{project}/reports/preferences', [DeliveryReportController::class, 'updatePreferences'])->name('projects.reports.preferences');
        Route::get('/projects/{project}/reports/export', [DeliveryReportController::class, 'export'])->name('projects.reports.export');

        // Lista pública (autenticada) de produtores por projeto
        Route::get('/projects', [DeliveryRegistrationController::class, 'projectsList'])->name('projects-list');
        Route::get('/projects/{project}/producers', [DeliveryRegistrationController::class, 'projectProducers'])->name('projects.producers');
        Route::get('/projects/{project}/producers-data', [DeliveryRegistrationController::class, 'projectProducersData'])->name('projects.producers-data');
        Route::get('/projects/{project}/associates', [AssociateProjectController::class, 'index'])->name('projects.associates.index');
        Route::get('/projects/{project}/associates-data', [AssociateProjectController::class, 'associatesData'])->name('projects.associates.list');
        Route::get('/projects/{project}/product-limits', [AssociateProjectController::class, 'productLimitsIndex'])->name('projects.product-limits.index');
        Route::get('/projects/{project}/product-limits/products', [AssociateProjectController::class, 'productLimitsProducts'])->name('projects.product-limits.products');
        Route::get('/projects/{project}/product-limits/{product}', [AssociateProjectController::class, 'productLimitsBoard'])->name('projects.product-limits.board');
        Route::put('/projects/{project}/product-limits/{product}', [AssociateProjectController::class, 'updateProductLimitsBatch'])->name('projects.product-limits.batch');
        Route::get('/projects/{project}/associates/{associate}', [AssociateProjectController::class, 'show'])->name('projects.associates.show');
        Route::get('/projects/{project}/associates/{associate}/limits', [AssociateProjectController::class, 'associateLimits'])->name('projects.associates.limits.index');
        Route::get('/projects/{project}/associates/{associate}/data/{section}', [AssociateProjectController::class, 'data'])->name('projects.associates.data');
        Route::put('/projects/{project}/associates/{associate}/participation', [AssociateProjectController::class, 'updateParticipation'])->name('projects.associates.participation');
        Route::put('/projects/{project}/associates/{associate}/limits/financial', [AssociateProjectController::class, 'updateFinancialLimit'])->name('projects.associates.limits.financial');
        Route::put('/projects/{project}/associates/{associate}/limits/product', [AssociateProjectController::class, 'updateProductLimit'])->name('projects.associates.limits.product');
        Route::put('/projects/{project}/associates/{associate}/limits/products', [AssociateProjectController::class, 'updateAssociateProductLimitsBatch'])->name('projects.associates.limits.products');
        Route::delete('/projects/{project}/associates/{associate}/limits/product/{product}', [AssociateProjectController::class, 'destroyProductLimit'])->name('projects.associates.limits.product.destroy');
        Route::get('/projects/{project}/associates/{associate}/receipt-check', [DeliveryRegistrationController::class, 'checkAssociateReceipt'])->name('projects.associate-receipt-check');
        Route::get('/projects/{project}/associates/{associate}/receipt', [DeliveryRegistrationController::class, 'generateAssociateReceiptPdf'])->name('projects.associate-receipt');
        Route::post('/projects/{project}/associates/{associate}/receipt', [DeliveryRegistrationController::class, 'generateAssociateReceiptPdf'])->name('projects.associate-receipt.issue');
        Route::post('/projects/{project}/receipt-selected', [DeliveryRegistrationController::class, 'generateSelectedDeliveriesReceipt'])->name('projects.receipt-selected');
        Route::put('/projects/{project}/receipt-print-preferences', [DeliveryRegistrationController::class, 'updateAssociateReceiptPrintPreferences'])->name('projects.receipt-print-preferences.update');
        Route::post('/projects/{project}/receipts/{receipt}/regenerate', [DeliveryRegistrationController::class, 'regenerateReceipt'])->name('projects.receipt-regenerate');
        Route::post('/projects/{project}/receipts/{receipt}/refresh-document', [DeliveryRegistrationController::class, 'refreshReceiptDocument'])
            ->middleware('throttle.operations:10,1')
            ->name('projects.receipt-document.refresh');
        Route::put('/projects/{project}/receipts/{receipt}/distributions', [DeliveryRegistrationController::class, 'updateReceiptDistributions'])->name('projects.receipt-distributions.update');
        Route::get('/projects/{project}/receipts/{receipt}/reprint', [DeliveryRegistrationController::class, 'reprintReceipt'])->name('projects.receipt-reprint');
        Route::get('/projects/{project}/receipts', [DeliveryRegistrationController::class, 'projectReceiptsList'])->name('projects.receipts-list');
    });

    // Read-only delivery monitoring portal. The only write operation is an audited note.
    Route::prefix('delivery-viewer')
        ->name('delivery-viewer.')
        ->middleware(['any.role:visualizador_entregas'])
        ->group(function () {
            Route::get('/', [DeliveryViewerController::class, 'index'])->name('index');
            Route::get('/projects-data', [DeliveryViewerController::class, 'projectsData'])->name('projects.data-list');
            Route::get('/projects/{project}', [DeliveryViewerController::class, 'show'])->name('projects.show');
            Route::get('/projects/{project}/data', [DeliveryViewerController::class, 'projectData'])
                ->name('projects.data');
            Route::get('/projects/{project}/deliveries', [DeliveryViewerController::class, 'deliveriesData'])
                ->name('projects.deliveries');
            Route::get('/projects/{project}/products/{productToken}', [DeliveryViewerController::class, 'product'])
                ->name('products.show');
            Route::get('/projects/{project}/products/{productToken}/data', [DeliveryViewerController::class, 'productData'])
                ->name('products.data');
            Route::get('/projects/{project}/products/{productToken}/associates', [DeliveryViewerController::class, 'productAssociatesData'])
                ->name('products.associates');
            Route::get('/projects/{project}/associates/{associateToken}', [DeliveryViewerController::class, 'associate'])
                ->name('associates.show');
            Route::get('/projects/{project}/associates/{associateToken}/data', [DeliveryViewerController::class, 'associateData'])
                ->name('associates.data');
            Route::get('/projects/{project}/notes', [DeliveryViewerController::class, 'notesData'])
                ->name('notes.index');
            Route::post('/projects/{project}/notes', [DeliveryViewerController::class, 'storeNote'])
                ->middleware('throttle.operations:30,1')
                ->name('notes.store');
            Route::delete('/projects/{project}/notes/{note}', [DeliveryViewerController::class, 'destroyNote'])
                ->middleware('throttle.operations:30,1')
                ->name('notes.destroy');
        });

    // Buyer Organization Portal Routes
    Route::prefix('buyer')->name('buyer.')->middleware(['buyer.organization'])->group(function () {
        Route::get('/', [BuyerPortalController::class, 'dashboard'])->name('dashboard');
        Route::get('/projects', [BuyerPortalController::class, 'projects'])->name('projects');
        Route::get('/projects/{project}', [BuyerPortalController::class, 'showProject'])->name('projects.show');
        Route::post('/projects/{project}/limit-requests', [BuyerPortalController::class, 'storeLimitRequest'])->middleware('throttle.operations:20,1')->name('limit-requests.store');
        Route::get('/projects/{project}/requests/create', [BuyerPortalController::class, 'createRequest'])->name('requests.create');
        Route::post('/projects/{project}/requests', [BuyerPortalController::class, 'storeRequest'])->name('requests.store');
        Route::get('/requests/{buyerRequest}', [BuyerPortalController::class, 'showRequest'])->name('requests.show');
        Route::post('/requests/{buyerRequest}/cancel', [BuyerPortalController::class, 'cancelRequest'])->middleware('throttle.operations:20,1')->name('requests.cancel');
        Route::get('/projects/{project}/reports/distribution', [BuyerPortalController::class, 'reports'])->name('reports.distribution');
        Route::get('/projects/{project}/reports/distribution/pdf', [BuyerPortalController::class, 'exportReportPdf'])->name('reports.pdf');
        Route::get('/projects/{project}/reports/distribution/export', [BuyerPortalController::class, 'exportReport'])->name('reports.export');
        Route::get('/billings', [BuyerPortalController::class, 'billings'])->name('billings.index');
        Route::get('/billings/{receipt}', [BuyerPortalController::class, 'showBilling'])->whereNumber('receipt')->name('billings.show');
        Route::post('/billings/{receipt}/documents', [BuyerPortalController::class, 'storeBillingDocument'])->middleware('throttle.operations:20,1')->whereNumber('receipt')->name('billings.documents.store');
        Route::get('/billings/{receipt}/documents/{document}', [BuyerPortalController::class, 'downloadBillingDocument'])->whereNumber(['receipt', 'document'])->name('billings.document');
        Route::post('/units/authorizations', [BuyerPortalController::class, 'storeUnitAuthorization'])->middleware('throttle.operations:20,1')->name('unit-authorizations.store');
        Route::post('/units/authorizations/{unitAuthorization}/revoke', [BuyerPortalController::class, 'revokeUnitAuthorization'])->middleware('throttle.operations:20,1')->whereNumber('unitAuthorization')->name('unit-authorizations.revoke');
        Route::post('/conferences', [BuyerPortalController::class, 'storeDeliveryConference'])->middleware('throttle.operations:20,1')->name('conferences.store');
        Route::get('/notifications', [BuyerPortalController::class, 'notifications'])->name('notifications.index');
        Route::post('/notifications/{id}/read', [BuyerPortalController::class, 'markNotificationRead'])->name('notifications.read');
        Route::post('/notifications/read-all', [BuyerPortalController::class, 'markAllNotificationsRead'])->name('notifications.read-all');
        Route::get('/authorizations', [BuyerBillingAuthorizationController::class, 'index'])->name('authorizations.index');
        Route::get('/authorizations/{billingAuthorization}', [BuyerBillingAuthorizationController::class, 'show'])->whereNumber('billingAuthorization')->name('authorizations.show');
        Route::get('/authorizations/{billingAuthorization}/attachments/{document}', [BuyerBillingAuthorizationController::class, 'downloadAttachment'])->whereNumber(['billingAuthorization', 'document'])->name('authorizations.attachments.download');
        Route::post('/authorizations/{billingAuthorization}/authorize', [BuyerBillingAuthorizationController::class, 'authorizeBilling'])->middleware('throttle.operations:20,1')->whereNumber('billingAuthorization')->name('authorizations.authorize');
        Route::post('/authorizations/{billingAuthorization}/request-correction', [BuyerBillingAuthorizationController::class, 'requestCorrection'])->middleware('throttle.operations:20,1')->whereNumber('billingAuthorization')->name('authorizations.request-correction');
    });

    // Aprovação de propostas de limites e gestão/encaminhamento de solicitações de compras
    Route::middleware(['any.role:admin,tesoureiro,financeiro,registrador_entregas'])->prefix('delivery')->name('delivery.')->group(function () {
        Route::get('/buyer-requests', [\App\Http\Controllers\Delivery\BuyerRequestManagementController::class, 'index'])->name('buyer-requests.index');
        Route::get('/buyer-requests/{buyerRequest}', [\App\Http\Controllers\Delivery\BuyerRequestManagementController::class, 'show'])->whereNumber('buyerRequest')->name('buyer-requests.show');
        Route::post('/buyer-requests/{buyerRequest}/forward', [\App\Http\Controllers\Delivery\BuyerRequestManagementController::class, 'forward'])->whereNumber('buyerRequest')->middleware('throttle.operations:20,1')->name('buyer-requests.forward');
        Route::post('/buyer-requests/{buyerRequest}/workflow', [\App\Http\Controllers\Delivery\BuyerRequestManagementController::class, 'updateWorkflow'])->whereNumber('buyerRequest')->middleware('throttle.operations:20,1')->name('buyer-requests.workflow');
        Route::post('/buyer-requests/{buyerRequest}/toggle-open-members', [\App\Http\Controllers\Delivery\BuyerRequestManagementController::class, 'toggleOpenForMembers'])->whereNumber('buyerRequest')->middleware('throttle.operations:20,1')->name('buyer-requests.toggle-members');
        Route::post('/buyer-requests/{buyerRequest}/allocations', [\App\Http\Controllers\Delivery\BuyerRequestManagementController::class, 'storeAllocation'])->whereNumber('buyerRequest')->middleware('throttle.operations:30,1')->name('buyer-requests.allocations.store');
        Route::post('/buyer-requests/{buyerRequest}/allocations/{allocation}/review', [\App\Http\Controllers\Delivery\BuyerRequestManagementController::class, 'reviewAllocation'])->whereNumber(['buyerRequest', 'allocation'])->middleware('throttle.operations:30,1')->name('buyer-requests.allocations.review');
        Route::post('/buyer-requests/{buyerRequest}/confirm-delivery', [\App\Http\Controllers\Delivery\BuyerRequestManagementController::class, 'confirmDelivery'])->whereNumber('buyerRequest')->middleware('throttle.operations:20,1')->name('buyer-requests.confirm-delivery');
        Route::get('/buyer-limit-requests', [\App\Http\Controllers\Delivery\BuyerLimitApprovalController::class, 'index'])->name('buyer-limit-requests.index');
        Route::post('/buyer-limit-requests/{limitRequest}/review', [\App\Http\Controllers\Delivery\BuyerLimitApprovalController::class, 'review'])->whereNumber('limitRequest')->name('buyer-limit-requests.review');
        Route::post('/projects/{project}/organizations/{organization}/limit-permission', [\App\Http\Controllers\Delivery\BuyerLimitApprovalController::class, 'togglePermission'])->whereNumber(['project', 'organization'])->name('buyer-limit-requests.permission');
        Route::post('/buyer-conferences/{conference}/review', [\App\Http\Controllers\Delivery\BuyerLimitApprovalController::class, 'reviewConference'])->whereNumber('conference')->name('buyer-conferences.review');
    });

    // Delivery Sheet (Fichas de Entrega) Routes — accessible to registrador, financeiro and admin
    Route::prefix('delivery/sheet')->name('delivery.sheet.')->middleware(['any.role:registrador_entregas,financeiro,admin'])->group(function () {
        Route::get('/', [DeliverySheetController::class, 'index'])->name('index');
        Route::get('/products/{customer}', [DeliverySheetController::class, 'productsForCustomer'])->name('products');
        Route::post('/generate', [DeliverySheetController::class, 'generate'])->name('generate');
    });

    // PDV (Point of Sale) Routes
    Route::prefix('pdv')->name('pdv.')->middleware(['any.role:operador_caixa,financeiro'])->group(function () {
        Route::get('/', [PdvController::class, 'index'])->name('index');
        Route::get('/history', [PdvController::class, 'history'])->name('history');

        // API endpoints (JSON)
        Route::get('/products', [PdvController::class, 'products'])->name('products');
        Route::get('/search', [PdvController::class, 'searchProducts'])->name('search');
        Route::post('/sale', [PdvController::class, 'completeSale'])->name('sale');
        Route::post('/sale/{sale}/cancel', [PdvController::class, 'cancelSale'])->name('sale.cancel');
        Route::get('/stats', [PdvController::class, 'stats'])->name('stats');
        Route::get('/customers', [PdvController::class, 'customers'])->name('customers');
        Route::post('/customers', [PdvController::class, 'storeCustomer'])->name('customers.store');
        Route::get('/fiado', [PdvController::class, 'fiadoPending'])->name('fiado');
        Route::post('/fiado/{sale}/pay', [PdvController::class, 'payFiado'])->name('fiado.pay');
        Route::get('/history-api', [PdvController::class, 'historyApi'])->name('history.api');
        Route::get('/sale/{sale}/receipt', [PdvController::class, 'receipt'])->name('sale.receipt');
        Route::get('/sale/{sale}/detail', [PdvController::class, 'saleDetail'])->name('sale.detail');
        Route::get('/customers/{customer}', [PdvController::class, 'getCustomer'])->name('customers.get');
        Route::put('/customers/{customer}', [PdvController::class, 'updateCustomer'])->name('customers.update');
    });

});
