<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('catalog:audit', function (): int {
    $db = \Illuminate\Support\Facades\DB::connection();
    $report = [
        'tenants' => $db->table('tenants')->count(),
        'products' => $db->table('products')->count(),
        'price_tables' => $db->table('price_tables')->count(),
        'price_items' => $db->table('price_table_items')->count(),
        'unlinked_products' => $db->getSchemaBuilder()->hasColumn('products', 'global_product_id')
            ? $db->table('products')->whereNull('global_product_id')->whereNull('deleted_at')->count() : null,
        'invalid_price_items' => $db->table('price_table_items as items')
            ->leftJoin('products as products', 'products.id', '=', 'items.product_id')
            ->leftJoin('price_tables as prices', 'prices.id', '=', 'items.price_table_id')
            ->where(fn ($query) => $query->whereNull('products.id')->orWhereNull('prices.id')
                ->orWhereColumn('products.tenant_id', '<>', 'prices.tenant_id'))->count(),
        'invalid_customer_tables' => $db->table('customers as c')->whereNotNull('c.price_table_id')
            ->leftJoin('price_tables as p', 'p.id', '=', 'c.price_table_id')
            ->where(fn ($query) => $query->whereNull('p.id')->orWhereColumn('c.tenant_id', '<>', 'p.tenant_id'))->count(),
    ];
    foreach (['global_products', 'product_units', 'price_researches', 'price_research_quotes'] as $name) {
        if ($db->getSchemaBuilder()->hasTable($name)) $report[$name] = $db->table($name)->count();
    }
    if ($db->getSchemaBuilder()->hasColumn('price_tables', 'published_at')) {
        $report['published_tables'] = $db->table('price_tables')->whereNotNull('published_at')->count();
        $report['duplicate_pdv_defaults'] = $db->table('price_tables')->where('is_pdv_default', true)->whereNull('deleted_at')->groupBy('tenant_id')->havingRaw('count(*) > 1')->get(['tenant_id'])->count();
        $report['unit_mismatches'] = $db->table('price_table_items as i')->join('products as p', 'p.id', '=', 'i.product_id')->whereNull('i.deleted_at')->whereColumn('i.unit_snapshot', '<>', 'p.unit')->count();
        $report['invalid_project_tables'] = 0;
        foreach (['price_table_id', 'contract_price_table_id'] as $column) {
            $report['invalid_project_tables'] += $db->table('sales_projects as s')->whereNotNull('s.'.$column)->leftJoin('price_tables as p', 'p.id', '=', 's.'.$column)->where(fn ($q) => $q->whereNull('p.id')->orWhereColumn('s.tenant_id', '<>', 'p.tenant_id'))->count();
        }
    }
    if ($db->getSchemaBuilder()->hasColumn('products', 'icon_key')) {
        $ids = array_keys(\App\Support\CampoProductIcons::items());
        $report['invalid_icon_keys'] = $db->table('products')->whereNotNull('icon_key')->whereNotIn('icon_key', $ids)->count() + $db->table('global_products')->whereNotNull('icon_key')->whereNotIn('icon_key', $ids)->count();
    }
    $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

    return $report['invalid_price_items'] || $report['invalid_customer_tables'] || ($report['invalid_project_tables'] ?? 0) || ($report['duplicate_pdv_defaults'] ?? 0) || ($report['unit_mismatches'] ?? 0) || ($report['invalid_icon_keys'] ?? 0) ? 1 : 0;
})->purpose('Verificar integridade do catálogo e das tabelas de preços sem alterar dados');

Artisan::command('catalog:icons {--tenant=}', function (): int {
    $db = \Illuminate\Support\Facades\DB::connection();
    $items = \App\Support\CampoProductIcons::items();
    $matches = collect($items)->groupBy(fn ($item) => \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($item['name'])));
    $rows = [];
    foreach (['global_products', 'products'] as $table) {
        $query = $db->table($table)->whereNull('icon_key');
        if ($table === 'products') $query->whereNull('deleted_at')->when($this->option('tenant'), fn ($q) => $q->where('tenant_id', $this->option('tenant')));
        $query->select('id', 'name')->chunkById(200, function ($products) use ($matches, $table, &$rows) {
            foreach ($products as $product) {
                $candidates = $matches->get(\Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($product->name)), collect());
                if ($candidates->count() === 1) $rows[] = [$table, $product->id, $candidates->first()['id']];
            }
        });
    }
    $this->table(['Registro', 'ID', 'Sugestão de ícone (revisar)'], $rows);
    return 0;
})->purpose('Prévia de correspondências exatas para revisão visual, sem persistir vínculos');

Schedule::command('contributions:generate')->dailyAt('01:10')->timezone('America/Sao_Paulo')->withoutOverlapping();

$notificationWorker = Schedule::command('queue:work', [
    'database',
    '--stop-when-empty',
    '--queue' => 'notifications',
    '--max-time' => 50,
    '--tries' => 3,
    '--timeout' => 45,
    '--memory' => 128,
])->everyMinute()->withoutOverlapping(3);
$notificationWorker->before(function (): void {
    Cache::put('system:notifications:last_worker_check', now()->toIso8601String(), now()->addDays(2));
});

Schedule::call(function (): void {
    Cache::put('system:cron:last_heartbeat', now()->toIso8601String(), now()->addDays(2));
})->everyMinute()->name('cron-heartbeat');

// A sincronização é orientada a alterações. A varredura completa permanece
// disponível apenas pelo botão administrativo/comando drive:sync-documents.
Schedule::command('drive:compact-queue')
    ->everyFiveMinutes()
    ->withoutOverlapping(4);

Schedule::command('queue:work', [
    'database',
    '--stop-when-empty',
    '--queue' => 'documents',
    '--max-jobs' => 3,
    '--max-time' => 55,
    '--tries' => 3,
    '--timeout' => 120,
    '--memory' => 128,
])->everyMinute()->withoutOverlapping(3);

Schedule::command('queue:work', [
    'database',
    '--stop-when-empty',
    '--queue' => 'default',
    '--max-time' => 55,
    '--tries' => 3,
    '--timeout' => 45,
    '--memory' => 128,
])->everyFiveMinutes()->withoutOverlapping(3);

Schedule::command('queue:prune-failed', [
    '--hours' => 720,
])->dailyAt('03:30')->withoutOverlapping();

Schedule::command('notifications:prune-history')
    ->dailyAt('03:45')
    ->withoutOverlapping();

Schedule::command('model:prune', ['--model' => [\App\Models\SecurityEvent::class]])
    ->dailyAt('04:05')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping();

Schedule::command('mcp:prune', ['--ephemeral-only' => true])
    ->everyFifteenMinutes()
    ->withoutOverlapping();

Schedule::command('mcp:prune', ['--days' => 30])
    ->dailyAt('03:30')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping();
