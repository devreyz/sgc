<?php

namespace App\Http\Controllers;

use App\Services\TenantResolver;
use Illuminate\Http\Request;

class TenantController extends Controller
{
    protected TenantResolver $tenantResolver;

    public function __construct(TenantResolver $tenantResolver)
    {
        $this->tenantResolver = $tenantResolver;
    }

    /**
     * Show tenant selection page.
     */
    public function select(Request $request)
    {
        $tenants = $this->tenantResolver->getAvailableTenantModels();

        if (! $request->boolean('switch')
            && $tenants->count() === 1
            && \Illuminate\Support\Facades\Schema::hasTable('roles')
            && \Illuminate\Support\Facades\Schema::hasTable('tenant_user')) {
            $user = $request->user();
            $onlyTenant = $tenants->first();
            if ($user && ! $user->isSuperAdmin() && $onlyTenant instanceof \App\Models\Tenant) {
                $roles = app(\App\Services\PortalDirectory::class)->forUser($user, $onlyTenant);
                if (count($roles) === 1 && ($roles[0]['key'] ?? null) === 'member') {
                    $this->tenantResolver->setTenant($onlyTenant->id);

                    return redirect()->route('associate.dashboard', ['tenant' => $onlyTenant->slug]);
                }
            }
        }

        return view('tenant.select', [
            'tenants' => $tenants,
        ]);
    }

    /**
     * Switch to a different tenant.
     */
    public function switch(Request $request)
    {
        $request->validate([
            'tenant_id' => 'required|integer|exists:tenants,id',
        ]);

        try {
            $this->tenantResolver->setTenant($request->tenant_id);

            if ($request->ajax() || $request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                $tenant = $this->tenantResolver->current();

                return response()->json([
                    'message' => 'Organização alterada com sucesso.',
                    'tenant' => $tenant ? ['id' => $tenant->id, 'name' => $tenant->name, 'slug' => $tenant->slug] : null,
                    'redirect' => route('home'),
                ], 200);
            }

            $request->session()->forget('url.intended');

            return redirect()
                ->route('home')
                ->with('success', 'Organização alterada com sucesso.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
