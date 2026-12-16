<?php

namespace App\Filament\Pages;

use App\Models\PdvSale;
use App\Services\PdvService;
use App\Support\Decimal;
use App\Support\PdvTotals;
use Brick\Math\RoundingMode;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class PdvDashboardPage extends Page
{
    use HasPageShield;

    protected static string $view = 'filament.pages.pdv-dashboard';

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationGroup = 'PDV';

    protected static ?string $navigationLabel = 'Dashboard PDV';

    protected static ?string $title = 'Dashboard PDV';

    protected static ?int $navigationSort = 5;

    public static function canAccess(array $parameters = []): bool
    {
        $user = Filament::auth()->user();

        return $user ? $user->can(static::getPermissionName()) : false;
    }

    public array $stats = [];

    public array $topProducts = [];

    public array $paymentBreakdown = [];

    public array $weeklyChart = [];

    public int $period = 30; // dias

    public function mount(): void
    {
        $this->loadData();
    }

    public function updatedPeriod(): void
    {
        $this->loadData();
    }

    private function loadData(): void
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return;
        }

        $from = now()->subDays((int) $this->period)->startOfDay();
        $pdv = app(PdvService::class);
        $summary = $pdv->getStats($tenantId);
        $periodSales = PdvSale::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->where('created_at', '>=', $from);

        $this->stats = [
            'total_today' => $summary['total_today'],
            'count_today' => $summary['sales_count'],
            'ticket_today' => $summary['sales_count']
                ? (string) Decimal::of($summary['total_today'])->dividedBy($summary['sales_count'], 2, RoundingMode::HALF_UP)
                : '0.00',
            'total_period' => PdvTotals::money($periodSales->sum('total')),
            'count_period' => $periodSales->count(),
            'fiado_amount' => $summary['fiado_pending'],
            'fiado_count' => $summary['fiado_count'],
            'low_stock' => $summary['products_low_stock'],
        ];

        // Top 5 produtos mais vendidos no período
        $this->topProducts = DB::table('pdv_sale_items')
            ->join('pdv_sales', 'pdv_sale_items.pdv_sale_id', '=', 'pdv_sales.id')
            ->join('products', 'pdv_sale_items.product_id', '=', 'products.id')
            ->where('pdv_sales.tenant_id', $tenantId)
            ->where('pdv_sales.status', 'completed')
            ->whereNull('pdv_sales.deleted_at')
            ->where('pdv_sales.created_at', '>=', $from)
            ->leftJoin('global_products', 'products.global_product_id', '=', 'global_products.id')
            ->where('products.tenant_id', $tenantId)
            ->groupBy('products.id', 'products.name', 'products.unit', 'products.icon_key', 'global_products.icon_key')
            ->select('products.name', 'products.unit', DB::raw('COALESCE(products.icon_key, global_products.icon_key) as icon_key'), DB::raw('SUM(pdv_sale_items.quantity) as total_qty'), DB::raw('SUM(pdv_sale_items.total) as total_value'))
            ->orderByDesc('total_qty')
            ->limit(5)
            ->get()
            ->toArray();

        // Breakdown por forma de pagamento no período
        $this->paymentBreakdown = $pdv->paymentBreakdown($tenantId, $from);

        // Chart: vendas dos últimos 7 dias
        $this->weeklyChart = collect(range(6, 0))->map(function ($daysAgo) use ($tenantId) {
            $date = today()->subDays($daysAgo);
            $total = PdvSale::where('tenant_id', $tenantId)
                ->where('status', 'completed')
                ->whereDate('created_at', $date)
                ->sum('total');

            return [
                'date' => $date->format('d/m'),
                'total' => PdvTotals::money($total),
            ];
        })->toArray();
    }
}
