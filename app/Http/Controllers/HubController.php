<?php

namespace App\Http\Controllers;

use App\Models\OrganizationAuthorizedEmail;
use App\Models\Tenant;
use App\Services\DrivePortalAccess;
use App\Services\HubActivity;
use App\Services\TenantSecurityAuthorization;
use Carbon\CarbonImmutable;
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

        $user = Auth::user();

        // Verificar se usuário tem tenants antes de mostrar hub
        $userTenants = $user->tenants()->where('tenants.active', true)->wherePivot('status', true)->get();

        // Superadministradores são globais e não precisam pertencer a um tenant.
        if ($userTenants->isEmpty()) {
            if (! $user->isSuperAdmin()) {
                session()->forget(['tenant_id', 'tenant_slug']);
            }
            $response = view('hub', [
                'user' => $user,
                'roles' => [],
                'tenants' => collect(),
                'currentTenant' => null,
                'unreadNotifications' => 0,
            ]);

            return $user->isSuperAdmin()
                ? $response
                : $response->with('error', 'Você não está vinculado a nenhuma organização. Contate o administrador.');
        }

        // Se não há tenant na sessão, mostrar seleção de tenant
        if (! session('tenant_id')) {
            return view('tenant.select', [
                'tenants' => $userTenants,
                'user' => $user,
            ]);
        }

        // Verificar se o tenant da sessão ainda é válido para o usuário
        $currentTenantId = session('tenant_id');
        if (! $userTenants->contains('id', $currentTenantId)) {
            session()->forget(['tenant_id', 'tenant_slug']);

            return view('tenant.select', [
                'tenants' => $userTenants,
                'user' => $user,
            ])->with('warning', 'Você não tem mais acesso à organização anterior. Selecione outra.');
        }

        $currentTenant = $userTenants->firstWhere('id', $currentTenantId);
        // Detectar as roles disponíveis do usuário no tenant atual
        $roles = [];

        $hasAdministration = $user->hasRoleInTenant(['super_admin', 'admin'], $currentTenant->id);

        if ($hasAdministration) {
            $roles[] = [
                'name' => 'Administração',
                'description' => 'Gerenciar sistema completo',
                'icon' => 'shield',
                'key' => 'administration',
                'url' => '/admin',
                'color' => 'primary',
            ];
        }

        if ($hasAdministration || $user->hasRoleInTenant(['financeiro', 'tesoureiro'], $currentTenant->id)) {
            $roles[] = [
                'name' => 'Gestão Financeira',
                'description' => 'Recebimentos, pagamentos, contas, caixa e comprovantes',
                'icon' => 'currency',
                'key' => 'finance',
                'url' => route('finance.index', ['tenant' => $currentTenant->slug]),
                'color' => 'primary',
                'shortcut' => $user->can('viewAny', \App\Models\FinancialReceipt::class)
                    ? ['label' => 'Recibos financeiros', 'icon' => 'ph-receipt', 'url' => route('finance.receipts.index', ['tenant' => $currentTenant->slug])]
                    : null,
            ];
        }

        $tenantAccess = app(TenantSecurityAuthorization::class);
        if ($user->can('viewAny', \App\Models\PriceTable::class) || $user->can('viewAny', \App\Models\Product::class)) {
            $roles[] = ['name' => 'Produtos e preços', 'description' => 'Cadastro, pesquisas de preço e exportações',
                'icon' => 'tag', 'key' => 'product-prices', 'url' => route('product-prices.index', ['tenant' => $currentTenant->slug])];
        }
        if ($user->status && $tenantAccess->allows($user, $currentTenant->id, 'access-links.create')) {
            $roles[] = ['name' => 'Carteirinhas', 'description' => 'Sócios, emissão e reimpressão',
                'icon' => 'identification-card', 'key' => 'member-cards', 'url' => route('member-card.index', ['tenant' => $currentTenant->slug])];
        }

        if ($user->status && $tenantAccess->allows($user, $currentTenant->id, 'manage_associative_contributions')) {
            $roles[] = ['name' => 'Contribuições da organização', 'description' => 'Mensalidades, adesões e contribuições temporárias',
                'icon' => 'currency', 'key' => 'contributions', 'url' => route('contributions.index', ['tenant' => $currentTenant->slug])];
        }

        if ($user->checkPermissionTo('view_service_management')) {
            $roles[] = [
                'name' => 'Gestão de Serviços',
                'description' => 'Ordens, catálogo, prestação de contas e simulações',
                'icon' => 'briefcase',
                'key' => 'service-management',
                'url' => route('services.management.index', ['tenant' => $currentTenant->slug]),
                'color' => 'success',
                'shortcut' => $user->checkPermissionTo('view_service_reports')
                    ? ['label' => 'Prestação de contas', 'icon' => 'ph-chart-bar', 'url' => route('services.management.reports', ['tenant' => $currentTenant->slug])]
                    : null,
            ];
        }

        if ($user->can('view_accounting_portal')) {
            $roles[] = [
                'name' => 'Contabilidade',
                'description' => 'Fila de trabalho e dossiês financeiros dos projetos',
                'icon' => 'calculator',
                'key' => 'accounting',
                'url' => route('accounting.index', ['tenant' => $currentTenant->slug]),
                'color' => 'info',
            ];
        }

        if (app(DrivePortalAccess::class)->level($user, $currentTenant)) {
            $roles[] = [
                'name' => 'Drive',
                'description' => 'Arquivos e pastas da organização',
                'icon' => 'folder-open',
                'key' => 'drive',
                'url' => route('drive.index', ['tenant' => $currentTenant->slug]),
                'color' => 'primary',
            ];
        }

        if (app(\App\Services\SecretaryAccess::class)->allows($user, $currentTenant)) {
            $roles[] = [
                'name' => 'Secretaria',
                'description' => 'Atas, modelos e documentos da organização',
                'icon' => 'file-text',
                'key' => 'secretary',
                'url' => route('secretary.index', ['tenant' => $currentTenant->slug]),
                'color' => 'info',
            ];
        }

        if ($user->hasRoleInTenant(HubActivity::PROVIDER_ROLES, $currentTenant->id)) {
            $roles[] = [
                'name' => 'Prestador de Serviço',
                'description' => 'Gerenciar ordens e recebimentos',
                'icon' => 'briefcase',
                'key' => 'provider',
                'url' => route('provider.dashboard', ['tenant' => $currentTenant->slug]),
                'color' => 'success',
                'shortcut' => ['label' => 'Minhas ordens de serviço', 'icon' => 'ph-clipboard-text', 'url' => route('provider.orders', ['tenant' => $currentTenant->slug])],
            ];
        }

        if ($user->hasRoleInTenant('associado', $currentTenant->id)) {
            $roles[] = [
                'name' => 'Membro',
                'description' => 'Projetos e entregas',
                'icon' => 'users',
                'key' => 'member',
                'url' => route('associate.dashboard', ['tenant' => $currentTenant->slug]),
                'color' => 'info',
                'shortcut' => ['label' => 'Extrato do membro', 'icon' => 'ph-wallet', 'url' => route('associate.ledger', ['tenant' => $currentTenant->slug])],
            ];
        }

        if ($user->hasRoleInTenant('registrador_entregas', $currentTenant->id)) {
            $roles[] = [
                'name' => 'Registrador de Entregas',
                'description' => 'Registrar entregas de produção',
                'icon' => 'package',
                'key' => 'delivery',
                'url' => route('delivery.dashboard', ['tenant' => $currentTenant->slug]),
                'color' => 'warning',
                'shortcut' => ['label' => 'Projetos de entrega', 'icon' => 'ph-package', 'url' => route('delivery.projects-list', ['tenant' => $currentTenant->slug])],
            ];
        }

        if (config('pre_distributions.enabled') && $user->checkPermissionTo('view_pre_distributions')) {
            $roles[] = [
                'name' => 'Planejamento e Pré-distribuições',
                'description' => 'Planilhas operacionais e rotas dos entregadores',
                'icon' => 'package',
                'key' => 'pre-distributions',
                'url' => route('pre-distributions.index', ['tenant' => $currentTenant->slug]),
                'color' => 'info',
            ];
        }

        if ($user->hasRoleInTenant('visualizador_entregas', $currentTenant->id)) {
            $roles[] = [
                'name' => 'Acompanhamento de Entregas',
                'description' => 'Consultar entregas, limites e distribuicoes',
                'icon' => 'eye',
                'key' => 'delivery-viewer',
                'url' => route('delivery-viewer.index', ['tenant' => $currentTenant->slug]),
                'color' => 'info',
            ];
        }

        if ($user->hasRoleInTenant(['operador_caixa', 'financeiro'], $currentTenant->id)) {
            $roles[] = [
                'name' => 'PDV - Ponto de Venda',
                'description' => 'Sistema de vendas e controle de caixa',
                'icon' => 'monitor',
                'key' => 'cashier',
                'url' => route('pdv.index', ['tenant' => $currentTenant->slug]),
                'color' => 'success',
            ];
        }

        $buyerAccess = OrganizationAuthorizedEmail::withoutGlobalScope('tenant')
            ->where('tenant_id', $currentTenant->id)
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($user->email)])
            ->where('active', true)
            ->with('organization')
            ->first();

        if ($buyerAccess && $buyerAccess->organization?->active) {
            $roles[] = [
                'name' => 'Organizacao Compradora',
                'description' => 'Solicitacoes e distribuicoes',
                'icon' => 'building',
                'key' => 'buyer',
                'url' => route('buyer.dashboard', ['tenant' => $currentTenant->slug]),
                'color' => 'info',
            ];
        }

        // Se não tem nenhuma role conhecida, mostrar hub com mensagem em vez de redirecionar
        if (count($roles) === 0) {
            $notice = 'Seu usuário não possui painéis atribuídos nesta organização. Contate o administrador para atribuir permissões.';

            return view('hub', compact('roles', 'user', 'currentTenant'))->with('error', $notice);
        }

        // Mostrar hub de seleção com tenant context
        $keys = array_column($roles, 'key');
        $activityService = app(HubActivity::class);
        $showBillingTotals = in_array('finance', $keys, true) && $activityService->canViewBillingTotals($user, $currentTenant->id);
        $activity = in_array('provider', $keys, true) ? $activityService->agenda($user, $currentTenant) : null;
        $personal = in_array('member', $keys, true);
        $deliveries = $personal || in_array('delivery', $keys, true)
            ? $activityService->deliveries($user, $currentTenant, $personal, CarbonImmutable::today('America/Sao_Paulo'))
            : null;

        return view('hub', compact('roles', 'user', 'currentTenant', 'activity', 'deliveries', 'showBillingTotals'));
    }

    public function deliveryMonth(Request $request, int $tenant, HubActivity $activity): Response
    {
        $user = $request->user();
        $currentTenant = $this->activityTenant($request, $tenant);
        $personal = $user->hasRoleInTenant('associado', $tenant);
        abort_unless($personal || $user->hasRoleInTenant('registrador_entregas', $tenant), 403);

        $input = $request->validate(['month' => ['required', 'string', 'regex:/\A(?!9999)[1-9]\d{3}-(?:0[1-9]|1[0-2])\z/']]);
        $month = CarbonImmutable::createFromFormat('!Y-m', $input['month'], 'America/Sao_Paulo');

        return response()->view('hub.delivery-month', ['month' => $activity->deliveries($user, $currentTenant, $personal, $month)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function agenda(Request $request, int $tenant, HubActivity $activity): Response
    {
        $currentTenant = $this->activityTenant($request, $tenant);
        abort_unless($request->user()->hasRoleInTenant(HubActivity::PROVIDER_ROLES, $tenant), 403);
        $input = $request->validate(['week' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9998-12-25']]);
        $week = CarbonImmutable::createFromFormat('!Y-m-d', $input['week'], 'America/Sao_Paulo');

        return response()->view('hub.agenda', ['activity' => $activity->agenda($request->user(), $currentTenant, $week)])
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

    private function activityTenant(Request $request, int $tenant): Tenant
    {
        abort_unless((int) $request->session()->get('tenant_id') === $tenant, 403);

        return $request->user()->tenants()->where('tenants.active', true)->wherePivot('status', true)
            ->where('tenants.id', $tenant)->firstOrFail();
    }
}
