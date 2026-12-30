<?php

namespace App\Http\Controllers\Associate;

use App\Enums\DeliveryStatus;
use App\Enums\ReceiptStatus;
use App\Http\Controllers\Controller;
use App\Models\Associate;
use App\Models\AssociateReceipt;
use App\Models\AssociateReceiptPayment;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use App\Models\Tenant;
use App\Services\AssociateFinancialSummaryService;
use App\Services\AssociatePortalActivity;
use App\Services\AssociateProjectLimitService;
use App\Services\FinancialDocumentIdentityService;
use App\Services\ProjectDemandService;
use App\Services\ReceiptDataBuilder;
use App\Services\TemplatedPdfService;
use App\Support\PortalNavigation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AssociateProjectPortalController extends Controller
{
    public function __construct(
        private readonly AssociateProjectLimitService $limits,
        private readonly AssociateFinancialSummaryService $financial,
        private readonly ProjectDemandService $demands,
    ) {}

    public function show(Request $request)
    {
        [$project, $associate] = $this->context($request);
        $hasConfiguredLimits = $this->hasConfiguredLimits($project, $associate);

        $bentoNavigation = [
            'portal' => 'associate-project',
            'active' => 'summary',
            'aria_label' => 'Seções do projeto',
            'items' => array_values(array_filter([
                ['key' => 'summary', 'label' => 'Resumo', 'icon' => 'chart-donut', 'type' => 'button', 'action' => 'pw:summary'],
                ['key' => 'deliveries', 'label' => 'Entregas', 'icon' => 'package', 'type' => 'button', 'action' => 'pw:deliveries'],
                ['key' => 'receipts', 'label' => 'Comprovantes', 'mobile_label' => 'Financ.', 'icon' => 'receipt', 'type' => 'button', 'action' => 'pw:receipts'],
                ['key' => 'prices', 'label' => 'Preços', 'icon' => 'tag', 'type' => 'button', 'action' => 'pw:prices'],
                $hasConfiguredLimits
                    ? ['key' => 'limits', 'label' => 'Limites', 'icon' => 'gauge', 'type' => 'button', 'action' => 'pw:limits']
                    : null,
            ])),
        ];

        return view('associate.project-workspace', compact('project', 'associate', 'bentoNavigation', 'hasConfiguredLimits'));
    }

    private function hasConfiguredLimits(SalesProject $project, Associate $associate): bool
    {
        $limitSummary = $this->limits->summary($project, $associate);
        if (($limitSummary['financial_limit'] ?? null) !== null) {
            return true;
        }

        return $this->limits->eligibleProducts($project, $associate)
            ->contains(function (array $product): bool {
                $max = $product['maximum_quantity'] ?? $product['associate_limit'] ?? $product['project_limit'] ?? null;

                return $max !== null;
            });
    }

    public function simulatorPage(Request $request)
    {
        [$project, $associate] = $this->context($request);
        $historyScope = substr(hash_hmac(
            'sha256',
            implode(':', [$project->tenant_id, $project->id, $associate->id]),
            (string) config('app.key'),
        ), 0, 32);

        return view('associate.project-simulator', compact('project', 'associate', 'historyScope'));
    }

    public function data(Request $request): JsonResponse
    {
        [$project, $associate] = $this->context($request);

        return match ((string) $request->route('section')) {
            'summary' => response()->json($this->summary($project, $associate)),
            'limits' => response()->json([
                'summary' => $this->limits->summary($project, $associate),
                'products' => $this->limits->eligibleProducts($project, $associate),
                'catalog_open' => (bool) $project->allow_any_product,
            ]),
            'prices' => response()->json($this->prices($request, $project)),
            'simulator' => response()->json($this->simulatorData($project, $associate)),
            'deliveries' => response()->json($this->deliveries($request, $project, $associate)),
            'distributions' => response()->json($this->distributions($request, $project, $associate)),
            'receipts' => response()->json($this->receipts($request, $project, $associate)),
            'payments' => response()->json($this->payments($request, $project, $associate)),
            default => response()->json(['message' => 'Secao nao encontrada.'], 404),
        };
    }

    public function downloadReceipt(Request $request)
    {
        [$project, $associate] = $this->context($request);
        $receipt = AssociateReceipt::query()
            ->where('tenant_id', $project->tenant_id)
            ->where('sales_project_id', $project->id)
            ->where('associate_id', $associate->id)
            ->findOrFail((int) $request->route('receipt'));

        abort_if(in_array($receipt->status, [ReceiptStatus::OBSOLETE, ReceiptStatus::CANCELLED], true), 409, 'Este comprovante nao e mais um documento vigente.');

        app(FinancialDocumentIdentityService::class)->ensure($receipt, $request->user());

        $filename = 'comprovante-'.str_replace('/', '-', $receipt->formatted_number).'-'.Str::slug($associate->display_name).'.pdf';
        // A via arquivada no Drive e o documento administrativo, que pode
        // conter campos de assinatura. O portal sempre gera a via propria do
        // membro a partir do mesmo comprovante/identidade verificavel.
        $distributions = ProductionDelivery::query()
            ->where('tenant_id', $project->tenant_id)
            ->where('sales_project_id', $project->id)
            ->where('associate_id', $associate->id)
            ->where('associate_receipt_id', $receipt->id)
            ->whereNotNull('parent_delivery_id')
            ->where('status', DeliveryStatus::APPROVED->value)
            ->with(['product', 'customer', 'parentDelivery'])
            ->orderBy('delivery_date')
            ->get();

        abort_if($distributions->isEmpty(), 404, 'O comprovante nao possui distribuicoes validas.');

        $data = ReceiptDataBuilder::fromDeliveries(
            $distributions,
            null,
            $project,
            $receipt->fee_snapshot,
        );
        $tenant = $request->route('tenant') instanceof Tenant
            ? $request->route('tenant')
            : Tenant::findOrFail($project->tenant_id);
        $pdfService = app(TemplatedPdfService::class);
        $pdf = $pdfService->generateSystemPdf('pdf.associate-portal-receipt', [
            'tenant' => $tenant,
            'project' => $project,
            'associate' => $associate,
            'receipt' => $receipt,
            'summary' => $data['summary'],
            'productsSummary' => $data['productsSummary'],
            'productsByDate' => $data['productsByDate'],
            'productTotals' => $data['productTotals'],
            'hasRoundingDivergence' => $data['hasRoundingDivergence'],
            'feeBreakdown' => $data['feeBreakdown'],
            'feeColumns' => $data['feeColumns'],
        ], $pdfService->systemPdfOptions(
            'pdf.associate-portal-receipt',
            'Comprovante do '.($tenant->associateTerm() ?: 'Membro'),
            $project->type,
            (int) $project->tenant_id,
        ));

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-SGC-Document-Path' => $this->receiptDocumentPath($receipt, $project),
            'X-SGC-Document-Origin' => 'generated',
            'X-SGC-Document-Title' => $this->receiptDocumentTitle($receipt, $project),
            'X-SGC-Document-Refreshed' => '0',
        ]);
    }

    private function receiptDocumentPath(AssociateReceipt $receipt, SalesProject $project): string
    {
        $date = $receipt->issued_at ?: now();

        return 'Comprovantes/'.$date->format('Y/m').'/'.Str::slug($project->title ?: 'projeto-'.$project->id);
    }

    private function receiptDocumentTitle(AssociateReceipt $receipt, SalesProject $project): string
    {
        return 'Comprovante Nº '.$receipt->formatted_number.' · '.($project->title ?: 'Projeto');
    }

    private function context(Request $request): array
    {
        $tenantId = (int) session('tenant_id');
        abort_unless($tenantId > 0, 403);

        $associate = $request->attributes->get('member_associate') ?? Associate::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
        $project = SalesProject::query()
            ->where('tenant_id', $tenantId)
            ->with(['customer.priceTable', 'customers.priceTable'])
            ->findOrFail((int) $request->route('project'));
        $this->limits->assertContext($project, $associate);

        return [$project, $associate];
    }

    private function summary(SalesProject $project, Associate $associate): array
    {
        $financial = $this->financial->summary($project->tenant_id, $associate->id, $project->id);
        $base = $this->limits->summary($project, $associate);

        return $base + [
            'project' => [
                'title' => $project->title,
                'status' => $project->status?->value,
                'status_label' => $project->status?->getLabel(),
                'period' => trim(($project->start_date?->format('d/m/Y') ?? '').' - '.($project->end_date?->format('d/m/Y') ?? ''), ' -'),
                'payment_forecast' => $project->member_payment_forecast_date?->format('d/m/Y'),
                'payment_forecast_note' => $project->member_payment_forecast_note,
                'customer_name' => $base['customer_name'] ?? null,
                'customer_count' => (int) ($base['customer_count'] ?? 0),
            ],
            'total_gross' => $financial['total_gross'],
            'total_fees' => $financial['total_fees'],
            'fee_breakdown' => $financial['fee_breakdown'] ?? [],
            'effective_fee_percentage' => $financial['total_gross'] > 0
                ? ($financial['total_fees'] / $financial['total_gross']) * 100
                : 0,
            'total_net' => $financial['total_net'],
            'paid' => $financial['paid'],
            'receivable' => $financial['receivable'],
            'unbilled' => $financial['unbilled'],
            'has_configured_limits' => $this->hasConfiguredLimits($project, $associate),
            'analytics' => $this->summaryAnalytics($project, $associate, $base),
        ];
    }

    private function summaryAnalytics(SalesProject $project, Associate $associate, array $base): array
    {
        $distributions = ProductionDelivery::query()
            ->where('tenant_id', $project->tenant_id)
            ->where('sales_project_id', $project->id)
            ->where('associate_id', $associate->id)
            ->whereNotNull('parent_delivery_id')
            ->where('status', DeliveryStatus::APPROVED->value)
            ->with(['product:id,name,unit', 'customer:id,name,trade_name'])
            ->orderBy('delivery_date')
            ->get();

        $totalGross = (float) $distributions->sum('gross_value');
        $monthNames = [
            1 => 'Jan', 2 => 'Fev', 3 => 'Mar', 4 => 'Abr',
            5 => 'Mai', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
            9 => 'Set', 10 => 'Out', 11 => 'Nov', 12 => 'Dez',
        ];

        $byMonth = $distributions
            ->filter(fn (ProductionDelivery $item) => $item->delivery_date !== null)
            ->groupBy(fn (ProductionDelivery $item) => $item->delivery_date->format('Y-m'))
            ->sortKeys()
            ->map(function ($group, string $key) use ($project, $monthNames): array {
                $firstDate = $group->first()->delivery_date;
                $resolved = $this->financial->resolveDistributions($group, $project);
                $label = ($monthNames[(int) $firstDate->format('n')] ?? $firstDate->format('m')).'/'.$firstDate->format('y');

                return [
                    'key' => $key,
                    'label' => $label,
                    'gross' => round((float) $resolved['gross'], 2),
                    'net' => round((float) $resolved['net'], 2),
                    'count' => $group->count(),
                ];
            })
            ->values()
            ->all();

        $byProduct = $distributions
            ->groupBy('product_id')
            ->map(function ($group, $productId) use ($totalGross): array {
                $first = $group->first();
                $gross = (float) $group->sum('gross_value');

                return [
                    'product_id' => (int) $productId,
                    'product_name' => $first->product?->name ?? 'Produto',
                    'unit' => $first->product?->unit ?? 'un',
                    'quantity' => round((float) $group->sum('quantity'), 3),
                    'gross' => round($gross, 2),
                    'count' => $group->count(),
                    'share_percent' => $totalGross > 0 ? round(($gross / $totalGross) * 100, 1) : 0,
                ];
            })
            ->sortByDesc('gross')
            ->take(8)
            ->values()
            ->all();

        $byDestination = $distributions
            ->groupBy('customer_id')
            ->map(function ($group) use ($totalGross): array {
                $first = $group->first();
                $gross = (float) $group->sum('gross_value');
                $customerName = $first->customer?->trade_name ?: $first->customer?->name ?: 'Destino não informado';

                return [
                    'customer' => $customerName,
                    'gross' => round($gross, 2),
                    'count' => $group->count(),
                    'share_percent' => $totalGross > 0 ? round(($gross / $totalGross) * 100, 1) : 0,
                ];
            })
            ->sortByDesc('gross')
            ->take(8)
            ->values()
            ->all();

        $receiptsCount = AssociateReceipt::query()
            ->where('tenant_id', $project->tenant_id)
            ->where('sales_project_id', $project->id)
            ->where('associate_id', $associate->id)
            ->whereNotIn('status', [ReceiptStatus::OBSOLETE->value, ReceiptStatus::CANCELLED->value])
            ->count();

        $paymentsCount = AssociateReceiptPayment::query()
            ->where('tenant_id', $project->tenant_id)
            ->whereHas('receipt', fn (Builder $query) => $query
                ->where('sales_project_id', $project->id)
                ->where('associate_id', $associate->id))
            ->count();

        $limitsCount = $this->limits->eligibleProducts($project, $associate)->count();

        return [
            'by_month' => $byMonth,
            'by_product' => $byProduct,
            'by_destination' => $byDestination,
            'counts' => [
                'limits' => $limitsCount,
                'deliveries' => (int) ($base['delivery_count'] ?? 0),
                'distributions' => (int) ($base['distribution_count'] ?? 0),
                'receipts' => $receiptsCount,
                'payments' => $paymentsCount,
            ],
        ];
    }

    private function deliveries(Request $request, SalesProject $project, Associate $associate): array
    {
        $query = ProductionDelivery::query()
            ->where('tenant_id', $project->tenant_id)
            ->where('sales_project_id', $project->id)
            ->where('associate_id', $associate->id)
            ->whereNull('parent_delivery_id')
            ->with([
                'product:id,name,unit',
                'distributions' => fn ($query) => $query
                    ->where('status', DeliveryStatus::APPROVED->value)
                    ->select([
                        'id', 'tenant_id', 'sales_project_id', 'associate_id', 'parent_delivery_id', 'customer_id', 'quantity', 'unit_price',
                        'gross_value', 'admin_fee_amount', 'net_value', 'associate_receipt_id',
                    ]),
                'distributions.associateReceipt',
                'distributions.customer:id,name,trade_name',
            ]);
        $this->filters($query, $request);
        $page = $query->orderByDesc('delivery_date')->orderByDesc('id')->paginate($this->perPage($request));
        $page->setCollection(collect($page->items())->map(function (ProductionDelivery $item) use ($project) {
            $distributed = (float) $item->distributions->sum('quantity');
            $financial = $this->financial->resolveDistributions($item->distributions, $project);

            return [
                'id' => $item->id,
                'date' => $item->delivery_date?->format('d/m/Y'),
                'product' => $item->product?->name,
                'unit' => $item->product?->unit,
                'quantity' => (float) $item->quantity,
                'distributed' => $distributed,
                'remaining' => max(0, (float) $item->quantity - $distributed),
                'distribution_count' => $item->distributions->count(),
                'gross' => $financial['gross'],
                'fees' => $financial['fees'],
                'net' => $financial['net'],
                'status' => $item->status?->value,
                'status_label' => $item->status?->getLabel(),
                'quality' => $item->quality_grade,
                'notes' => $item->notes,
                'rejection_reason' => $item->quality_notes,
                'distributions' => $item->distributions->map(fn ($distribution) => [
                    'customer' => $distribution->customer?->trade_name ?: $distribution->customer?->name,
                    'quantity' => (float) $distribution->quantity,
                    'unit_price' => (float) $distribution->unit_price,
                    'gross' => (float) $distribution->gross_value,
                ])->values(),
            ];
        }));

        return $page->toArray();
    }

    private function prices(Request $request, SalesProject $project): array
    {
        $validated = $request->validate([
            'search' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:5|max:30',
        ]);
        $search = Str::lower(trim((string) ($validated['search'] ?? '')));
        $catalog = $this->demands->catalog($project)
            ->when($search !== '', fn ($items) => $items->filter(function (array $item) use ($search): bool {
                $haystack = Str::lower($item['product_name'].' '.collect($item['destinations'])->pluck('customer')->implode(' '));

                return Str::contains(Str::ascii($haystack), Str::ascii($search));
            }))
            ->values();
        $perPage = min(30, max(5, (int) ($validated['per_page'] ?? 15)));
        $page = max(1, (int) ($validated['page'] ?? 1));
        $lastPage = max(1, (int) ceil($catalog->count() / $perPage));
        $page = min($page, $lastPage);

        return [
            'data' => $catalog->forPage($page, $perPage)->values(),
            'current_page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
            'total' => $catalog->count(),
            'from' => $catalog->isEmpty() ? null : (($page - 1) * $perPage) + 1,
            'to' => $catalog->isEmpty() ? null : min($page * $perPage, $catalog->count()),
        ];
    }

    public function simulatorData(SalesProject $project, Associate $associate): array
    {
        $summary = $this->limits->summary($project, $associate);
        $eligible = $this->limits->eligibleProducts($project, $associate)->keyBy('product_id');
        $configured = $this->limits->productLimits($project, $associate)->keyBy('product_id');
        // The member's enabled list is distinct from the project catalog.
        // Project products remain available under "Todos" for comparison.
        $configuredProductIds = $eligible->keys()
            ->map(fn ($id) => (int) $id)
            ->unique();
        $fullCatalog = $this->demands->catalog($project);
        $catalog = $fullCatalog
            ->map(function (array $item) use ($eligible, $configured, $configuredProductIds): array {
                $productId = (int) $item['product_id'];
                $limit = $configured->get($productId);
                $availability = $eligible->get($productId);
                $deliveryEnabled = $configuredProductIds->contains($productId);

                return $item + [
                    // A product may be priced for a destination without being enabled for delivery.
                    // It remains available for a planning simulation, but is visually secondary.
                    'configured' => $deliveryEnabled,
                    'delivery_enabled' => $deliveryEnabled,
                    'configured_limit' => $limit['maximum_quantity'] ?? $availability['associate_limit'] ?? null,
                    'remaining_quantity' => $limit['remaining_quantity'] ?? $availability['remaining_quantity'] ?? null,
                    'delivered_quantity' => $limit['delivered_quantity'] ?? $availability['associate_delivered'] ?? 0,
                ];
            })
            ->sortBy(fn (array $item) => ($item['configured'] ? '0:' : '1:').Str::lower($item['product_name']))
            ->take(250)
            ->values();

        return [
            'captured_at' => now()->toIso8601String(),
            'summary' => [
                'financial_limit' => $summary['financial_limit'],
                'financial_consumed' => $summary['financial_consumed'],
                'financial_remaining' => $summary['financial_remaining'],
            ],
            'products' => $catalog,
            'delivery_enabled_total' => $catalog->where('delivery_enabled', true)->count(),
            'total_products' => $fullCatalog->count(),
            'catalog_truncated' => $fullCatalog->count() > $catalog->count(),
        ];
    }

    private function distributions(Request $request, SalesProject $project, Associate $associate): array
    {
        $query = ProductionDelivery::query()
            ->where('tenant_id', $project->tenant_id)
            ->where('sales_project_id', $project->id)
            ->where('associate_id', $associate->id)
            ->whereNotNull('parent_delivery_id')
            ->with(['product:id,name,unit', 'customer:id,name,trade_name', 'associateReceipt:id,receipt_year,receipt_number,status']);
        $this->filters($query, $request);
        $page = $query->orderByDesc('delivery_date')->orderByDesc('id')->paginate($this->perPage($request));
        $page->setCollection(collect($page->items())->map(fn (ProductionDelivery $item) => [
            'id' => $item->id,
            'date' => $item->delivery_date?->format('d/m/Y'),
            'product' => $item->product?->name,
            'unit' => $item->product?->unit,
            'customer' => $item->customer?->trade_name ?: $item->customer?->name,
            'quantity' => (float) $item->quantity,
            'unit_price' => (float) $item->unit_price,
            'gross' => (float) $item->gross_value,
            'receipt' => $item->associateReceipt?->formatted_number,
            'status' => $item->billing_status?->value,
            'notes' => $item->notes,
        ]));

        return $page->toArray();
    }

    private function receipts(Request $request, SalesProject $project, Associate $associate): array
    {
        $baseQuery = AssociateReceipt::query()
            ->where('tenant_id', $project->tenant_id)
            ->where('sales_project_id', $project->id)
            ->where('associate_id', $associate->id)
            ->with([
                'project',
                'payments',
                'distributions' => fn ($query) => $query
                    ->whereNotNull('parent_delivery_id')
                    ->where('status', DeliveryStatus::APPROVED->value),
            ]);
        $currentReceipt = (clone $baseQuery)
            ->whereNotIn('status', [ReceiptStatus::OBSOLETE->value, ReceiptStatus::CANCELLED->value])
            ->orderByDesc('receipt_year')->orderByDesc('receipt_number')->first();
        $page = $baseQuery
            ->withSum('payments', 'amount')
            ->orderByDesc('receipt_year')->orderByDesc('receipt_number')->orderByDesc('issued_at')
            ->paginate($this->perPage($request));
        $page->setCollection(collect($page->items())->map(function (AssociateReceipt $receipt) use ($currentReceipt, $project) {
            $totals = $this->financial->receiptTotals($receipt);

            return [
                'id' => $receipt->id,
                'number' => $receipt->formatted_number,
                'date' => $receipt->issued_at?->format('d/m/Y'),
                'gross' => $totals['gross'],
                'fees' => $totals['fees'],
                'net' => $totals['net'],
                'paid' => $totals['paid'],
                'remaining' => $totals['remaining'],
                'distribution_count' => $totals['distribution_count'],
                'status' => $receipt->status?->value,
                'status_label' => $receipt->status?->getLabel(),
                'obsolete_reason' => $receipt->obsolete_reason,
                'current_receipt' => in_array($receipt->status, [ReceiptStatus::OBSOLETE, ReceiptStatus::CANCELLED], true) ? $currentReceipt?->formatted_number : null,
                'preview_url' => in_array($receipt->status, [ReceiptStatus::OBSOLETE, ReceiptStatus::CANCELLED], true) ? null : route('associate.projects.receipts.download', [
                    'tenant' => request()->route('tenant'),
                    'project' => $project->id,
                    'receipt' => $receipt->id,
                    'preview' => 1,
                ]),
            ];
        }));

        return $page->toArray();
    }

    private function payments(Request $request, SalesProject $project, Associate $associate): array
    {
        $page = AssociateReceiptPayment::query()
            ->where('tenant_id', $project->tenant_id)
            ->whereHas('receipt', fn (Builder $query) => $query
                ->where('sales_project_id', $project->id)
                ->where('associate_id', $associate->id))
            ->with('receipt:id,receipt_year,receipt_number')
            ->orderByDesc('payment_date')->orderByDesc('id')
            ->paginate($this->perPage($request));
        $page->setCollection(collect($page->items())->map(fn ($payment) => [
            'id' => $payment->id,
            'receipt' => $payment->receipt?->formatted_number,
            'date' => $payment->payment_date?->format('d/m/Y'),
            'amount' => (float) $payment->amount,
            'method' => $payment->payment_method,
        ]));

        return $page->toArray();
    }

    private function filters(Builder $query, Request $request): void
    {
        $request->validate([
            'status' => 'nullable|string|max:30',
            'search' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:5|max:50',
        ]);
        $query->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->string('status')))
            ->when($request->filled('search'), fn (Builder $q) => $q->whereHas('product', fn (Builder $p) => $p->where('name', 'like', '%'.$request->string('search').'%')));
    }

    private function perPage(Request $request): int
    {
        return min(50, max(5, $request->integer('per_page', 15)));
    }
}
