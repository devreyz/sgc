<?php

namespace App\Http\Controllers\Delivery;

use App\Http\Controllers\Controller;
use App\Models\BuyerDeliveryConference;
use App\Models\BuyerProjectLimitRequest;
use App\Models\Organization;
use App\Models\OrganizationAuthorizedEmail;
use App\Models\ProjectDemand;
use App\Models\SalesProject;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantNotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class BuyerLimitApprovalController extends Controller
{
    public function index(Request $request, Tenant $tenant)
    {
        $limitRequests = Schema::hasTable('buyer_project_limit_requests')
            ? BuyerProjectLimitRequest::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->with(['project:id,title,code', 'organization:id,name,short_name', 'requester:id,name', 'reviewer:id,name'])
                ->orderByRaw("case when status = 'pending' then 0 else 1 end")
                ->latest()
                ->paginate(20)
            : collect();

        $permissions = DB::table('sales_project_organizations as spo')
            ->join('sales_projects as p', 'p.id', '=', 'spo.sales_project_id')
            ->join('organizations as o', 'o.id', '=', 'spo.organization_id')
            ->where('p.tenant_id', $tenant->id)
            ->whereNull('p.deleted_at')
            ->whereNull('o.deleted_at')
            ->orderByDesc('p.start_date')
            ->orderBy('o.name')
            ->get([
                'spo.sales_project_id',
                'spo.organization_id',
                'spo.enforce_request_limits',
                Schema::hasColumn('sales_project_organizations', 'allow_buyer_limit_config')
                    ? 'spo.allow_buyer_limit_config'
                    : DB::raw('0 as allow_buyer_limit_config'),
                'p.title as project_title',
                'o.name as organization_name',
            ]);

        $deliveryConferences = Schema::hasTable('buyer_delivery_conferences')
            ? BuyerDeliveryConference::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->with([
                    'organization:id,name,short_name',
                    'customer:id,name,trade_name',
                    'project:id,title,code',
                    'receipt:id,tenant_id,sales_project_id,receipt_year,receipt_number,receipt_label,tenant_receipt_year,tenant_receipt_number,project_receipt_year,project_receipt_number',
                    'reviewer:id,name',
                ])
                ->orderByRaw("case when status = 'pending' then 0 when status = 'in_review' then 1 else 2 end")
                ->latest()
                ->limit(40)
                ->get()
            : collect();

        return view('delivery.buyer-limit-requests', compact('tenant', 'limitRequests', 'permissions', 'deliveryConferences'));
    }

    public function reviewConference(Request $request, Tenant $tenant, int $conference, TenantNotificationDispatcher $dispatcher): RedirectResponse
    {
        abort_unless($request->user()->isTenantAdmin((int) $tenant->id) || $request->user()->hasAnyRole(['admin', 'super_admin', 'tesoureiro', 'financeiro', 'registrador_entregas']), 403);
        abort_unless(Schema::hasTable('buyer_delivery_conferences'), 503, 'Atualize as migrations do banco.');

        $data = $request->validate([
            'status' => ['required', 'in:in_review,resolved,rejected'],
            'review_notes' => ['nullable', 'string', 'max:1500'],
        ]);

        $record = DB::transaction(function () use ($tenant, $conference, $data) {
            $record = BuyerDeliveryConference::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->lockForUpdate()
                ->findOrFail($conference);

            $record->forceFill([
                'status' => $data['status'],
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
                'review_notes' => trim((string) ($data['review_notes'] ?? '')) ?: null,
            ])->save();

            activity()
                ->performedOn($record)
                ->causedBy(Auth::user())
                ->withProperties(['status' => $data['status'], 'tenant_id' => $tenant->id])
                ->log('Conferência de entrega da unidade recebedora analisada');

            return $record;
        });

        try {
            $emails = OrganizationAuthorizedEmail::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('organization_id', $record->organization_id)
                ->where('active', true)
                ->pluck('email')
                ->map(fn ($e) => mb_strtolower(trim($e)))
                ->all();

            if (! empty($emails)) {
                $users = User::query()
                    ->whereIn(DB::raw('LOWER(email)'), $emails)
                    ->get();
                if ($users->isNotEmpty()) {
                    $dispatcher->dispatch('buyer.delivery_conference.reviewed', (int) $tenant->id, $users, [
                        'title' => 'Conferência atualizada: '.$record->statusLabel(),
                        'body' => ($record->review_notes ?: $record->kindLabel().' analisada pela equipe.'),
                        'url' => $record->customer_billing_receipt_id
                            ? route('buyer.billings.show', ['tenant' => $tenant->slug, 'receipt' => $record->customer_billing_receipt_id], false)
                            : route('buyer.dashboard', ['tenant' => $tenant->slug], false),
                        'entity_type' => 'buyer_delivery_conference',
                        'entity_id' => $record->id,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch delivery conference review notification', ['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Conferência atualizada para: '.$record->statusLabel().'.');
    }

    public function togglePermission(Request $request, Tenant $tenant, int $project, int $organization): RedirectResponse
    {
        abort_unless($request->user()->isTenantAdmin((int) $tenant->id) || $request->user()->hasAnyRole(['admin', 'super_admin', 'tesoureiro']), 403);
        abort_unless(Schema::hasColumn('sales_project_organizations', 'allow_buyer_limit_config'), 503, 'Atualize as migrations do banco.');

        $salesProject = SalesProject::where('tenant_id', $tenant->id)->findOrFail($project);
        $org = Organization::where('tenant_id', $tenant->id)->findOrFail($organization);
        $enabled = $request->boolean('allow_buyer_limit_config');

        DB::table('sales_project_organizations')
            ->where('sales_project_id', $salesProject->id)
            ->where('organization_id', $org->id)
            ->update(['allow_buyer_limit_config' => $enabled, 'updated_at' => now()]);

        activity()
            ->performedOn($salesProject)
            ->causedBy(Auth::user())
            ->withProperties(['organization_id' => $org->id, 'allow_buyer_limit_config' => $enabled])
            ->log($enabled ? 'Permissão de proposta de limites concedida ao comprador' : 'Permissão de proposta de limites revogada do comprador');

        return back()->with('success', $enabled
            ? "A organização {$org->name} agora pode propor ajustes de limites (sujeitos a aprovação)."
            : "Permissão revogada para {$org->name}.");
    }

    public function review(Request $request, Tenant $tenant, int $limitRequest, TenantNotificationDispatcher $dispatcher): RedirectResponse
    {
        abort_unless($request->user()->isTenantAdmin((int) $tenant->id) || $request->user()->hasAnyRole(['admin', 'super_admin', 'tesoureiro', 'financeiro']), 403);

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_notes' => ['nullable', 'string', 'max:1500'],
        ]);

        $record = DB::transaction(function () use ($tenant, $limitRequest, $data) {
            $record = BuyerProjectLimitRequest::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->lockForUpdate()
                ->findOrFail($limitRequest);

            abort_unless($record->status === BuyerProjectLimitRequest::STATUS_PENDING, 409, 'Esta proposta já foi analisada.');

            if ($data['decision'] === BuyerProjectLimitRequest::STATUS_APPROVED) {
                if ($record->proposed_enforce_request_limits !== null) {
                    DB::table('sales_project_organizations')
                        ->where('sales_project_id', $record->sales_project_id)
                        ->where('organization_id', $record->organization_id)
                        ->update([
                            'enforce_request_limits' => (bool) $record->proposed_enforce_request_limits,
                            'updated_at' => now(),
                        ]);
                }

                if ($record->proposed_financial_limit !== null) {
                    SalesProject::where('tenant_id', $tenant->id)
                        ->whereKey($record->sales_project_id)
                        ->update(['total_value' => $record->proposed_financial_limit]);
                }

                foreach (($record->proposed_items ?? []) as $item) {
                    $demandId = (int) ($item['demand_id'] ?? 0);
                    $qty = $item['proposed_quantity'] ?? null;
                    if ($demandId > 0 && $qty !== null && is_numeric($qty) && (float) $qty >= 0) {
                        ProjectDemand::where('sales_project_id', $record->sales_project_id)
                            ->whereKey($demandId)
                            ->update(['target_quantity' => (float) $qty]);
                    }
                }
            }

            $record->forceFill([
                'status' => $data['decision'],
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
                'review_notes' => $data['review_notes'] ?? null,
            ])->save();

            activity()
                ->performedOn($record)
                ->causedBy(Auth::user())
                ->withProperties(['decision' => $data['decision'], 'tenant_id' => $tenant->id])
                ->log($data['decision'] === BuyerProjectLimitRequest::STATUS_APPROVED
                    ? 'Proposta de limites do comprador aprovada'
                    : 'Proposta de limites do comprador recusada');

            return $record;
        });

        try {
            $emails = OrganizationAuthorizedEmail::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)
                ->where('organization_id', $record->organization_id)
                ->where('active', true)
                ->pluck('email')
                ->map(fn ($e) => mb_strtolower((string) $e))
                ->all();

            $recipients = empty($emails)
                ? collect()
                : User::whereIn(DB::raw('LOWER(email)'), $emails)->where('status', true)->get();

            if ($record->requested_by) {
                $requester = User::find($record->requested_by);
                if ($requester) {
                    $recipients->push($requester);
                }
            }

            if ($recipients->isNotEmpty()) {
                $label = $data['decision'] === BuyerProjectLimitRequest::STATUS_APPROVED ? 'aprovada' : 'recusada';
                $dispatcher->dispatch('buyer.limit_request.reviewed', (int) $tenant->id, $recipients, [
                    'title' => "Proposta de limites {$label}",
                    'body' => "Sua proposta de ajuste de limites foi {$label}.".(filled($data['review_notes']) ? ' '.$data['review_notes'] : ''),
                    'url' => route('buyer.projects.show', ['tenant' => $tenant->slug, 'project' => $record->sales_project_id], false),
                    'entity_type' => 'buyer_project_limit_request',
                    'entity_id' => $record->id,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch buyer limit review notification', ['error' => $e->getMessage()]);
        }

        return back()->with('success', $data['decision'] === BuyerProjectLimitRequest::STATUS_APPROVED
            ? 'Proposta aprovada e limites atualizados.'
            : 'Proposta recusada.');
    }
}
