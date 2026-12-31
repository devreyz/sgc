<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Services\PortalDirectory;
use App\Services\HubActivity;
use App\Services\WeatherService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class HubController extends Controller
{
    public function index(Request $request)
    {
        if (! Auth::check()) {
            if ($identity = app(\App\Services\MemberCardIdentity::class)->resolve($request)) {
                return redirect()->route('associate.dashboard', ['tenant' => $identity->credential->tenant->slug]);
            }
            if ($request->query('apresentacao') !== '1' && str_contains((string) $request->userAgent(), 'SGCAndroid/')) {
                return response()->view('app.portal')->withHeaders([
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
                ]);
            }

            return view('welcome');
        }

        $state = $this->resolveHubState($request);
        if ($state instanceof Response || ! is_array($state)) {
            return $state;
        }

        if ($state['status'] === 'select') {
            return view('tenant.select', [
                'tenants' => $state['userTenants'],
                'user' => $state['user'],
            ])->with(array_filter(['warning' => $state['warning'] ?? null]));
        }

        if ($state['status'] === 'empty_tenants') {
            $response = view('hub', [
                'user' => $state['user'],
                'roles' => [],
                'tenants' => collect(),
                'currentTenant' => null,
                'unreadNotifications' => 0,
            ]);

            return $state['user']->isSuperAdmin()
                ? $response
                : $response->with('error', 'Você não está vinculado a nenhuma organização. Contate o administrador.');
        }

        $user = $state['user'];
        $currentTenant = $state['currentTenant'];
        $roles = $state['roles'];

        if (! $user->isSuperAdmin()
            && count($roles) === 1
            && ($roles[0]['key'] ?? null) === 'member'
            && ! $request->boolean('hub')) {
            return redirect()->route('associate.dashboard', ['tenant' => $currentTenant->slug]);
        }

        if (count($roles) === 0) {
            $notice = 'Seu usuário não possui painéis atribuídos nesta organização. Contate o administrador para atribuir permissões.';

            return view('hub', compact('roles', 'user', 'currentTenant'))->with('error', $notice);
        }

        // Mostrar hub de seleção com tenant context
        $keys = array_column($roles, 'key');
        $activityService = app(HubActivity::class);
        $showBillingTotals = in_array('finance', $keys, true) && $activityService->canViewBillingTotals($user, $currentTenant->id);
        $deliveryScope = $this->resolveDeliveryScope($request, $user, $currentTenant->id, $activityService);
        $agendaScope = $this->resolveAgendaScope($request, $user, $currentTenant->id, $activityService);
        $orgOverview = $activityService->organizationOverview($user, $currentTenant);
        $operationalAlerts = $activityService->operationalAlerts($user, $currentTenant);
        $today = CarbonImmutable::today('America/Sao_Paulo');
        $agendaMonth = $agendaScope['allowed']
            ? $activityService->agendaMonth($user, $currentTenant, $agendaScope['organization'], $today)
            : null;
        $deliveries = $deliveryScope['allowed']
            ? $activityService->deliveries($user, $currentTenant, $deliveryScope['personal'], $today)
            : null;

        return view('hub', compact(
            'roles',
            'user',
            'currentTenant',
            'deliveries',
            'deliveryScope',
            'agendaMonth',
            'agendaScope',
            'orgOverview',
            'operationalAlerts',
            'showBillingTotals',
        ));
    }

    public function tools(Request $request)
    {
        $state = $this->resolveHubState($request);
        if ($state['status'] === 'select') {
            return view('tenant.select', [
                'tenants' => $state['userTenants'],
                'user' => $state['user'],
            ])->with(array_filter(['warning' => $state['warning'] ?? null]));
        }

        if ($state['status'] === 'empty_tenants') {
            $response = view('hub-tools', [
                'user' => $state['user'],
                'roles' => [],
                'tenants' => collect(),
                'currentTenant' => null,
                'unreadNotifications' => 0,
            ]);

            return $state['user']->isSuperAdmin()
                ? $response
                : $response->with('error', 'Você não está vinculado a nenhuma organização. Contate o administrador.');
        }

        $user = $state['user'];
        $currentTenant = $state['currentTenant'];
        $roles = $state['roles'];

        if (! $user->isSuperAdmin()
            && count($roles) === 1
            && ($roles[0]['key'] ?? null) === 'member'
            && ! $request->boolean('hub')) {
            return redirect()->route('associate.dashboard', ['tenant' => $currentTenant->slug]);
        }

        if (count($roles) === 0) {
            $notice = 'Seu usuário não possui painéis atribuídos nesta organização. Contate o administrador para atribuir permissões.';

            return view('hub-tools', compact('roles', 'user', 'currentTenant'))->with('error', $notice);
        }

        return view('hub-tools', compact('roles', 'user', 'currentTenant'));
    }

    private function resolveHubState(Request $request): array
    {
        $user = Auth::user();
        $userTenants = $user->tenants()->where('tenants.active', true)->wherePivot('status', true)->get();

        // Superadministradores são globais e não precisam pertencer a um tenant.
        if ($userTenants->isEmpty()) {
            if (! $user->isSuperAdmin()) {
                session()->forget(['tenant_id', 'tenant_slug']);
            }

            return ['status' => 'empty_tenants', 'user' => $user];
        }

        if (! session('tenant_id')) {
            return ['status' => 'select', 'user' => $user, 'userTenants' => $userTenants];
        }

        $currentTenantId = session('tenant_id');
        if (! $userTenants->contains('id', $currentTenantId)) {
            session()->forget(['tenant_id', 'tenant_slug']);

            return [
                'status' => 'select',
                'user' => $user,
                'userTenants' => $userTenants,
                'warning' => 'Você não tem mais acesso à organização anterior. Selecione outra.',
            ];
        }

        $currentTenant = $userTenants->firstWhere('id', $currentTenantId);
        $roles = app(PortalDirectory::class)->forUser($user, $currentTenant);

        return [
            'status' => 'ready',
            'user' => $user,
            'currentTenant' => $currentTenant,
            'roles' => $roles,
        ];
    }

    public function deliveryMonth(Request $request, int $tenant, HubActivity $activity): Response
    {
        $user = $request->user();
        $currentTenant = $this->activityTenant($request, $tenant);
        $scope = $this->resolveDeliveryScope($request, $user, $tenant, $activity);
        abort_unless($scope['allowed'], 403);

        $input = $request->validate(['month' => ['required', 'string', 'regex:/\A(?!9999)[1-9]\d{3}-(?:0[1-9]|1[0-2])\z/']]);
        $month = CarbonImmutable::createFromFormat('!Y-m', $input['month'], 'America/Sao_Paulo');

        return response()->view('hub.delivery-month', ['month' => $activity->deliveries($user, $currentTenant, $scope['personal'], $month)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function deliveryAnalytics(Request $request, int $tenant, HubActivity $activity): JsonResponse
    {
        $user = $request->user();
        $currentTenant = $this->activityTenant($request, $tenant);
        $scope = $this->resolveDeliveryScope($request, $user, $tenant, $activity);
        abort_unless($scope['allowed'], 403);

        $input = $request->validate([
            'period' => ['nullable', 'string', 'in:30d,90d,6m,year,all'],
        ]);

        return response()
            ->json($activity->deliveryAnalytics($user, $currentTenant, $scope['personal'], $input['period'] ?? '90d'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function deliveryDay(Request $request, int $tenant, HubActivity $activity): JsonResponse
    {
        $user = $request->user();
        $currentTenant = $this->activityTenant($request, $tenant);
        $scope = $this->resolveDeliveryScope($request, $user, $tenant, $activity);
        abort_unless($scope['allowed'], 403);

        $input = $request->validate([
            'date' => ['required', 'string', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9998-12-31'],
        ]);

        return response()
            ->json($activity->deliveryDay($user, $currentTenant, $scope['personal'], $input['date']))
            ->header('Cache-Control', 'private, no-store');
    }

    public function agenda(Request $request, int $tenant, HubActivity $activity): Response
    {
        $user = $request->user();
        $currentTenant = $this->activityTenant($request, $tenant);

        if ($request->has('month')) {
            $scope = $this->resolveAgendaScope($request, $user, $tenant, $activity);
            abort_unless($scope['allowed'], 403);

            $input = $request->validate(['month' => ['required', 'string', 'regex:/\A(?!9999)[1-9]\d{3}-(?:0[1-9]|1[0-2])\z/']]);
            $month = CarbonImmutable::createFromFormat('!Y-m', $input['month'], 'America/Sao_Paulo');

            return response()->view('hub.agenda-month', ['month' => $activity->agendaMonth($user, $currentTenant, $scope['organization'], $month)])
                ->header('Cache-Control', 'private, no-store');
        }

        abort_unless($user->hasRoleInTenant(HubActivity::PROVIDER_ROLES, $tenant), 403);
        $input = $request->validate(['week' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9998-12-25']]);
        $week = CarbonImmutable::createFromFormat('!Y-m-d', $input['week'], 'America/Sao_Paulo');

        return response()->view('hub.agenda', ['activity' => $activity->agenda($user, $currentTenant, $week)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function agendaDay(Request $request, int $tenant, HubActivity $activity): JsonResponse
    {
        $user = $request->user();
        $currentTenant = $this->activityTenant($request, $tenant);
        $scope = $this->resolveAgendaScope($request, $user, $tenant, $activity);
        abort_unless($scope['allowed'], 403);

        $input = $request->validate([
            'date' => ['required', 'string', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9998-12-31'],
        ]);

        return response()
            ->json($activity->agendaDay($user, $currentTenant, $scope['organization'], $input['date']))
            ->header('Cache-Control', 'private, no-store');
    }

    public function agendaAnalytics(Request $request, int $tenant, HubActivity $activity): JsonResponse
    {
        $user = $request->user();
        $currentTenant = $this->activityTenant($request, $tenant);
        $scope = $this->resolveAgendaScope($request, $user, $tenant, $activity);
        abort_unless($scope['allowed'], 403);

        $input = $request->validate([
            'period' => ['nullable', 'string', 'in:30d,90d,6m,year,all'],
        ]);

        return response()
            ->json($activity->agendaAnalytics($user, $currentTenant, $scope['organization'], $input['period'] ?? '90d'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function finances(Request $request, int $tenant, HubActivity $activity): Response
    {
        $currentTenant = $this->activityTenant($request, $tenant);
        $user = $request->user();
        $member = $user->hasRoleInTenant('associado', $tenant);
        $provider = $user->hasRoleInTenant(HubActivity::PROVIDER_ROLES, $tenant);
        $organization = $activity->canViewBillingTotals($user, $tenant);
        abort_unless($member || $provider || $organization, 403);

        if ($request->has('month')) {
            $input = $request->validate(['month' => ['required', 'string', 'regex:/\A(?!9999)[1-9]\d{3}-(?:0[1-9]|1[0-2])\z/']]);
            $month = CarbonImmutable::createFromFormat('!Y-m', $input['month'], 'America/Sao_Paulo');

            return response()->view('hub.finance-month', $activity->financeMonth($user, $currentTenant, $member, $provider, $organization, $month))
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->view('hub.finances', [
            'groups' => $activity->finances($user, $currentTenant, $member, $provider, $organization),
            'month' => $activity->financeMonth($user, $currentTenant, $member, $provider, $organization, CarbonImmutable::today('America/Sao_Paulo')),
        ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function weather(Request $request, int $tenant, WeatherService $weather): JsonResponse
    {
        $currentTenant = $this->activityTenant($request, $tenant);
        $coords = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lon' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $lat = isset($coords['lat']) ? (float) $coords['lat'] : null;
        $lon = isset($coords['lon']) ? (float) $coords['lon'] : null;

        return response()
            ->json($weather->forecastForTenant($currentTenant, $lat, $lon))
            ->header('Cache-Control', 'private, max-age=900');
    }

    private function resolveDeliveryScope(Request $request, User $user, int $tenantId, HubActivity $activity): array
    {
        $canPersonal = $user->hasRoleInTenant('associado', $tenantId);
        $canOrg = $activity->canViewOrgDeliveries($user, $tenantId);
        $allowed = $canPersonal || $canOrg;

        $requested = (string) $request->query('scope', '');
        if ($requested === 'personal' && $canPersonal) {
            $personal = true;
        } elseif ($requested === 'org' && $canOrg) {
            $personal = false;
        } elseif ($canOrg && ($activity->canViewOrgServices($user, $tenantId) || ! $canPersonal)) {
            $personal = false;
        } else {
            $personal = true;
        }

        return [
            'allowed' => $allowed,
            'personal' => $personal,
            'can_org' => $canOrg,
            'can_personal' => $canPersonal,
            'scope' => $personal ? 'personal' : 'org',
        ];
    }

    private function resolveAgendaScope(Request $request, User $user, int $tenantId, HubActivity $activity): array
    {
        $canPersonal = $user->hasRoleInTenant(HubActivity::PROVIDER_ROLES, $tenantId);
        $canOrg = $activity->canViewOrgServices($user, $tenantId);
        $allowed = $canPersonal || $canOrg;

        $requested = (string) $request->query('scope', '');
        if ($requested === 'personal' && $canPersonal) {
            $organization = false;
        } elseif ($requested === 'org' && $canOrg) {
            $organization = true;
        } else {
            $organization = $canOrg;
        }

        return [
            'allowed' => $allowed,
            'organization' => $organization,
            'can_org' => $canOrg,
            'can_personal' => $canPersonal,
            'scope' => $organization ? 'org' : 'personal',
        ];
    }

    private function activityTenant(Request $request, int $tenant): Tenant
    {
        abort_unless((int) $request->session()->get('tenant_id') === $tenant, 403);

        return $request->user()->tenants()->where('tenants.active', true)->wherePivot('status', true)
            ->where('tenants.id', $tenant)->firstOrFail();
    }
}
