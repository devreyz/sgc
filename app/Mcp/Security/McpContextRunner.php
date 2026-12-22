<?php

namespace App\Mcp\Security;

use App\Mcp\McpContext;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;

final class McpContextRunner
{
    /**
     * Execute a callback under the exact authenticated user and tenant context
     * required by BelongsToTenant, TenantResolver, User::checkPermissionTo(),
     * and existing domain services (DeliveryCommands, AccountingBillingService, etc.).
     *
     * Restores prior Auth/session state unconditionally in finally to prevent leakage.
     *
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(McpContext $context, callable $callback): mixed
    {
        $guard = Auth::guard('web');
        $previousUser = $guard->hasUser() ? $guard->user() : null;
        $previousDefaultGuard = Auth::getDefaultDriver();
        $sessionManager = app('session');
        $request = app()->bound('request') ? request() : null;
        $hadSession = $request?->hasSession() ?? false;
        $previousSession = $hadSession ? $request->session() : null;
        $previousSessionValues = null;

        if ($previousSession !== null) {
            $previousSessionValues = [
                'tenant_id' => $previousSession->get('tenant_id'),
                'tenant_slug' => $previousSession->get('tenant_slug'),
            ];
            $previousSession->put('tenant_id', (int) $context->tenant->id);
            $previousSession->put('tenant_slug', (string) $context->tenant->slug);
        } else {
            $ephemeral = new Store('mcp_ephemeral', new ArraySessionHandler(5));
            $ephemeral->start();
            $ephemeral->put('tenant_id', (int) $context->tenant->id);
            $ephemeral->put('tenant_slug', (string) $context->tenant->slug);

            if ($request !== null) {
                $request->setLaravelSession($ephemeral);
            }
            $sessionManager->put('tenant_id', (int) $context->tenant->id);
            $sessionManager->put('tenant_slug', (string) $context->tenant->slug);
        }

        Auth::shouldUse('web');
        $guard->setUser($context->user);

        try {
            return $callback();
        } finally {
            if ($previousUser !== null) {
                $guard->setUser($previousUser);
            } else {
                $guard->forgetUser();
            }

            if ($previousDefaultGuard && $previousDefaultGuard !== 'web') {
                Auth::shouldUse($previousDefaultGuard);
            }

            if ($previousSession !== null) {
                if ($previousSessionValues['tenant_id'] !== null) {
                    $previousSession->put('tenant_id', $previousSessionValues['tenant_id']);
                } else {
                    $previousSession->forget('tenant_id');
                }
                if ($previousSessionValues['tenant_slug'] !== null) {
                    $previousSession->put('tenant_slug', $previousSessionValues['tenant_slug']);
                } else {
                    $previousSession->forget('tenant_slug');
                }
            } else {
                $sessionManager->forget(['tenant_id', 'tenant_slug']);
            }
        }
    }
}
