<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\GlobalProduct;
use App\Models\PriceTable;
use App\Models\Product;
use App\Models\SalesProject;
use App\Models\Tenant;
use App\Services\PriceTablePublication;
use App\Services\PricingService;
use App\Support\CampoProductIcons;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CampoPricePublicationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        activity()->disableLogging();
        foreach (['tenants', 'users', 'products', 'customers', 'sales_projects', 'price_tables', 'price_table_items'] as $name) {
            Schema::create($name, function (Blueprint $t) use ($name) {
                $t->id();
                $t->timestamps();
                $t->softDeletes();
                if (in_array($name, ['products', 'customers', 'sales_projects', 'price_tables'])) $t->unsignedBigInteger('tenant_id');
                if ($name === 'tenants') $t->string('name');
                if ($name === 'products') { $t->string('name'); $t->string('unit'); $t->boolean('status')->default(true); }
                if ($name === 'customers') $t->unsignedBigInteger('price_table_id')->nullable();
                if ($name === 'price_tables') {
                    $t->string('name'); $t->string('code')->nullable(); $t->integer('year')->nullable(); $t->text('notes')->nullable();
                    $t->date('valid_from')->nullable(); $t->date('valid_until')->nullable(); $t->unsignedBigInteger('created_by')->nullable();
                    $t->boolean('active')->default(false); $t->boolean('is_pdv_default')->default(false);
                }
                if ($name === 'price_table_items') {
                    $t->unsignedBigInteger('price_table_id'); $t->unsignedBigInteger('product_id'); $t->decimal('sale_price', 12, 4);
                    $t->decimal('cost_price', 12, 4)->nullable(); $t->text('notes')->nullable();
                }
            });
        }
        (require database_path('migrations/2026_12_08_000001_add_shared_product_catalog.php'))->up();
        (require database_path('migrations/2026_12_16_000001_add_campo_product_icons.php'))->up();
        (require database_path('migrations/2026_12_16_000002_add_operational_price_contexts.php'))->up();
        DB::table('tenants')->insert([['id' => 1, 'name' => 'A'], ['id' => 2, 'name' => 'B']]);
        DB::table('products')->insert([['id' => 1, 'tenant_id' => 1, 'name' => 'Manga', 'unit' => 'kg'], ['id' => 2, 'tenant_id' => 2, 'name' => 'Manga', 'unit' => 'kg']]);
    }

    public function test_research_files_preserve_precision_and_tenant_boundaries(): void
    {
        (require database_path('migrations/2026_12_08_000002_create_price_researches.php'))->up();
        DB::table('price_researches')->insert([
            'id' => 1, 'tenant_id' => 1, 'name' => 'Pesquisa de teste',
            'approved_prices' => json_encode([1 => '5.0123']), 'approved_at' => now(),
        ]);
        DB::table('price_research_quotes')->insert([
            'price_research_id' => 1, 'product_id' => 1, 'product_name' => 'Manga',
            'unit' => 'kg', 'source' => '=1+1', 'quoted_on' => '2026-12-16', 'price' => '4.5678',
        ]);
        \Illuminate\Support\Facades\Gate::shouldReceive('authorize')->times(3)->with('viewAny', PriceTable::class)
            ->andReturn(\Illuminate\Auth\Access\Response::allow());
        $controller = app(\App\Http\Controllers\PriceResearchController::class);
        $tenant = Tenant::findOrFail(1);
        $pdf = $controller->export($tenant, 1, 'pdf');
        self::assertStringStartsWith('%PDF-', $pdf->getContent());
        // Generate a real workbook without relying on the HTTP server's temporary download path.
        $writer = \Maatwebsite\Excel\Facades\Excel::getFacadeRoot();
        \Maatwebsite\Excel\Facades\Excel::shouldReceive('download')->once()
            ->with(\Mockery::any(), 'cotacoes-1.xlsx')
            ->andReturnUsing(fn ($export) => $writer->raw($export, \Maatwebsite\Excel\Excel::XLSX));
        $file = tempnam(storage_path('framework'), 'research-');
        try {
            file_put_contents($file, $controller->export($tenant, 1, 'xlsx'));
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet();
            self::assertSame('s', $sheet->getCell('C5')->getDataType());
            self::assertSame('=1+1', $sheet->getCell('C5')->getValue());
            self::assertEquals(4.5678, $sheet->getCell('E5')->getValue());
            self::assertEquals(5.0123, $sheet->getCell('F5')->getValue());
        } finally {
            unlink($file);
        }
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $controller->export(Tenant::findOrFail(2), 1, 'xlsx');
    }

    public function test_catalog_request_requires_super_admin_and_does_not_link_existing_products(): void
    {
        (require database_path('migrations/2026_12_16_000003_add_catalog_requests_and_pdv_precision.php'))->up();
        DB::table('users')->insert([['id' => 1], ['id' => 2]]);
        $member = new \App\Models\User();
        $member->id = 1;
        $member->setRelation('roles', collect());
        $admin = new \App\Models\User();
        $admin->id = 2;
        $admin->setRelation('roles', collect([(object) ['name' => 'super_admin']]));
        $this->actingAs($member);
        \Illuminate\Support\Facades\Gate::shouldReceive('authorize')->once()->with('create', Product::class)->andReturn(\Illuminate\Auth\Access\Response::allow());
        $tenant = Tenant::findOrFail(1);
        $controller = app(\App\Http\Controllers\ProductPriceController::class);
        $proposal = \Illuminate\Http\Request::create('/', 'POST', ['name' => 'Manga']);
        $proposal->setUserResolver(fn () => $member);
        $controller->requestCatalog($proposal, $tenant);
        $this->assertDatabaseHas('global_product_requests', ['tenant_id' => 1, 'status' => 'pending']);
        $decision = \Illuminate\Http\Request::create('/', 'POST', ['decision' => 'approved', 'icon_key' => 'manga']);
        $decision->setUserResolver(fn () => $member);
        try {
            $controller->reviewCatalog($decision, $tenant, 1);
            self::fail('A organização não pode aprovar sua própria solicitação.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            self::assertSame(403, $e->getStatusCode());
        }
        $decision->setUserResolver(fn () => $admin);
        $controller->reviewCatalog($decision, $tenant, 1);
        $this->assertDatabaseHas('global_product_requests', ['status' => 'approved', 'reviewed_by' => 2]);
        $this->assertDatabaseHas('global_products', ['name' => 'Manga', 'icon_key' => 'manga']);
        self::assertSame(2, DB::table('products')->whereNull('global_product_id')->count());
        try {
            $controller->reviewCatalog($decision, $tenant, 1);
            self::fail('A decisão não pode ser reaplicada.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            self::assertSame(409, $e->getStatusCode());
        }
    }

    public function test_pdv_records_server_price_with_four_places_and_caps_change(): void
    {
        foreach (['cash_movements', 'stock_movements', 'bank_accounts'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->boolean('is_default');
                $table->softDeletes();
            });
        }
        (require database_path('migrations/2026_03_09_135157_create_pdv_sales_table.php'))->up();
        (require database_path('migrations/2026_03_09_135201_create_pdv_sale_items_table.php'))->up();
        Schema::table('pdv_sales', fn (Blueprint $table) => $table->unsignedBigInteger('price_table_id')->nullable());
        (require database_path('migrations/2026_12_16_000003_add_catalog_requests_and_pdv_precision.php'))->up();
        $table = $this->table('4.5678');
        DB::table('price_tables')->where('id', $table->id)->update(['is_pdv_default' => true]);
        $sale = app(\App\Services\PdvService::class)->completeSale([
            'price_table_id' => $table->id,
            'items' => [['product_id' => 1, 'quantity' => '1.500', 'unit_price' => '0.01']],
            'payments' => [['payment_method' => 'pix', 'amount' => '4.00'], ['payment_method' => 'cash', 'amount' => '3.00']],
        ], 1);
        self::assertSame('4.5678', $sale->items()->firstOrFail()->unit_price);
        self::assertSame('6.85', $sale->total);
        self::assertSame('6.85', $sale->amount_paid);
        self::assertSame('0.15', $sale->change_amount);
        self::assertSame(2, $sale->payments()->count());
        $pdv = app(\App\Services\PdvService::class);
        $breakdown = collect($pdv->paymentBreakdown(1, today()))->pluck('total', 'payment_method');
        self::assertSame('4.00', \App\Support\PdvTotals::money($breakdown['pix']));
        self::assertSame('2.85', \App\Support\PdvTotals::money($breakdown['cash']));
        self::assertSame([], $pdv->paymentBreakdown(2, today()));
        self::assertSame([], $pdv->paymentBreakdown(1, today()->addDay()));

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('current_stock')->default(1);
            $table->decimal('min_stock')->default(0);
        });
        session(['tenant_id' => 1]);
        $service = app(\App\Services\PdvService::class);
        $sale->update(['is_fiado' => true, 'amount_paid' => '1.85', 'change_amount' => '0.00']);
        $service->payFiadoMultiple($sale, [['method' => 'pix', 'amount' => '2.78']]);
        self::assertSame('2.22', $sale->fiado_remaining);
        self::assertSame('2.22', $service->getStats(1)['fiado_pending']);
        try {
            $service->payFiadoMultiple($sale, [['method' => 'pix', 'amount' => '2.00'], ['method' => 'pix', 'amount' => '0.23']]);
            self::fail('Pagamento acima do saldo não deveria ser aceito.');
        } catch (\InvalidArgumentException) {
            self::assertSame('2.22', $sale->fiado_remaining);
        }
        $service->payFiadoMultiple($sale, [['method' => 'pix', 'amount' => '2.22']]);
        self::assertSame(0, $service->getStats(1)['fiado_count']);
    }

    public function test_rejection_requires_a_reason_and_creates_no_global_product(): void
    {
        (require database_path('migrations/2026_12_16_000003_add_catalog_requests_and_pdv_precision.php'))->up();
        DB::table('users')->insert([['id' => 1], ['id' => 2]]);
        DB::table('global_product_requests')->insert(['tenant_id' => 1, 'requested_by' => 1, 'name' => 'Exemplo']);
        $admin = new \App\Models\User();
        $admin->id = 2;
        $admin->setRelation('roles', collect([(object) ['name' => 'super_admin']]));
        $controller = app(\App\Http\Controllers\ProductPriceController::class);
        $request = \Illuminate\Http\Request::create('/', 'POST', ['decision' => 'rejected']);
        $request->setUserResolver(fn () => $admin);
        try {
            $controller->reviewCatalog($request, Tenant::findOrFail(1), 1);
            self::fail('Informe o motivo da recusa.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('reason', $exception->errors());
        }
        $request->merge(['reason' => 'Nome incompleto']);
        $controller->reviewCatalog($request, Tenant::findOrFail(1), 1);
        $this->assertDatabaseHas('global_product_requests', ['status' => 'rejected', 'reason' => 'Nome incompleto', 'reviewed_by' => 2]);
        self::assertSame(0, GlobalProduct::count());
    }

    private function table(string $price): PriceTable
    {
        $table = PriceTable::create(['tenant_id' => 1, 'name' => 'Tabela', 'active' => false]);
        $table->items()->create(['product_id' => 1, 'sale_price' => $price]);
        return app(PriceTablePublication::class)->publish($table);
    }

    public function test_initial_catalog_preserves_manual_edits_and_local_products(): void
    {
        $seed = new \Database\Seeders\GlobalProductCatalogSeeder();
        $seed->run();
        $this->assertSame(599, GlobalProduct::count());
        $this->assertSame(19, GlobalProduct::distinct()->count('category'));
        $this->assertFalse(GlobalProduct::where('icon_key', 'produto')->exists());
        $entry = GlobalProduct::where('icon_key', 'manga')->firstOrFail();
        $entry->update(['name' => 'Manga revisada', 'icon_key' => null]);
        $seed->run();
        $this->assertSame(599, GlobalProduct::count());
        $this->assertSame('Manga revisada', $entry->fresh()->name);
        $this->assertNull($entry->fresh()->icon_key);
        $this->assertSame(2, DB::table('products')->whereNull('global_product_id')->whereNull('icon_key')->count());
    }

    public function test_manifest_and_product_icon_inheritance(): void
    {
        $this->assertCount(600, CampoProductIcons::items());
        foreach (CampoProductIcons::items() as $id => $item) $this->assertSame($id, CampoProductIcons::resolve($id));
        $global = GlobalProduct::create(['name' => 'Manga', 'icon_key' => 'manga']);
        $product = Product::findOrFail(1);
        $product->update(['global_product_id' => $global->id]);
        $this->assertStringEndsWith('/manga.svg', $product->fresh()->icon_url);
        $product->update(['icon_key' => 'polpa-de-manga']);
        $this->assertStringEndsWith('/polpa-de-manga.svg', $product->fresh()->icon_url);
        $this->assertSame('produto', CampoProductIcons::resolve('../not-allowed'));
    }

    public function test_context_precedence_and_unit_guard(): void
    {
        $base = $this->table('1.20'); $customerTable = $this->table('2.30'); $projectTable = $this->table('3.40'); $contract = $this->table('4.5678');
        app(PriceTablePublication::class)->setDefault($base);
        $product = Product::findOrFail(1);
        $customer = new Customer(['tenant_id' => 1, 'price_table_id' => $customerTable->id]); $customer->tenant_id = 1;
        $project = new SalesProject(['price_table_id' => $projectTable->id, 'contract_price_table_id' => $contract->id]); $project->tenant_id = 1;
        $pricing = app(PricingService::class);
        $this->assertSame('default', $pricing->resolvePrice($product)['scope']);
        $this->assertSame('customer', $pricing->resolvePrice($product, $customer)['scope']);
        $this->assertSame('contract', $pricing->resolvePrice($product, $customer, $project)['scope']);
        $this->assertSame('4.5678', $pricing->resolvePrice($product, $customer, $project)['sale_price']);
        $project->contract_price_table_id = null;
        $this->assertSame('project', $pricing->resolvePrice($product, $customer, $project)['scope']);
        $this->assertSame('tenant_mismatch', $pricing->resolvePrice(Product::findOrFail(2), $customer)['reason']);
        $product->unit = 'un';
        $this->assertSame('unit_mismatch', $pricing->resolvePrice($product, $customer, $project)['reason']);
    }

    public function test_revision_keeps_old_item_and_moves_only_current_bindings(): void
    {
        $old = $this->table('5.0000');
        DB::table('customers')->insert(['tenant_id' => 1, 'price_table_id' => $old->id]);
        app(PriceTablePublication::class)->setDefault($old);
        $draft = $old->revisionForEditing(1);
        $draft->items()->firstOrFail()->update(['sale_price' => '7.1234']);
        app(PriceTablePublication::class)->publish($draft);
        $this->assertFalse($old->fresh()->active);
        $this->assertSame('5.0000', $old->items()->firstOrFail()->sale_price);
        $this->assertSame($draft->id, (int) DB::table('customers')->value('price_table_id'));
        $this->assertSame($draft->id, (int) Tenant::find(1)->default_price_table_id);
        $this->assertSame('7.1234', app(PricingService::class)->resolvePrice(Product::find(1))['sale_price']);
        $this->expectException(ValidationException::class);
        $old->items()->firstOrFail()->update(['sale_price' => 9]);
    }

    public function test_product_form_can_search_with_the_previous_route_cache(): void
    {
        $tenant = Tenant::findOrFail(1);
        $tenant->slug = 'campo';
        $render = fn () => view('product-prices.product-form', [
            'tenant' => $tenant, 'product' => null, 'catalogEntry' => null,
        ])->render();
        self::assertStringContainsString('data-search="'.route('product-prices.catalog.search', $tenant).'"', $render());

        $legacy = new \Illuminate\Routing\RouteCollection();
        foreach (app('router')->getRoutes() as $route) {
            if ($route->getName() !== 'product-prices.catalog.search' && ! str_starts_with((string) $route->getName(), 'product-prices.fiscal')) {
                $legacy->add($route);
            }
        }
        app('router')->setRoutes($legacy);
        app('url')->setRoutes($legacy);
        self::assertStringContainsString('data-search="'.route('product-prices.catalog', $tenant).'"', $render());

        GlobalProduct::create(['name' => 'Manga', 'icon_key' => 'manga']);
        \Illuminate\Support\Facades\Gate::shouldReceive('authorize')->once()->with('create', Product::class)
            ->andReturn(\Illuminate\Auth\Access\Response::allow());
        $request = \Illuminate\Http\Request::create('/', 'GET', ['q' => 'Man']);
        $request->headers->set('Accept', 'application/json');
        $response = app(\App\Http\Controllers\ProductPriceController::class)->catalog($request, $tenant);
        self::assertSame('Manga', $response->getData(true)[0]['name']);
    }

    public function test_catalog_lookup_by_alias_code_and_name_returns_only_active_records(): void
    {
        $global = GlobalProduct::create(['name' => 'Manga', 'code' => 'FR01', 'icon_key' => 'manga']);
        DB::table('global_product_aliases')->insert(['global_product_id' => $global->id, 'name' => 'Fruta regional']);
        GlobalProduct::create(['name' => 'Manga antiga', 'active' => false]);
        \Illuminate\Support\Facades\Gate::shouldReceive('authorize')->times(3)->with('create', Product::class)
            ->andReturn(\Illuminate\Auth\Access\Response::allow());
        foreach (['Man', 'regional', 'FR01'] as $term) {
            $items = app(\App\Http\Controllers\ProductPriceController::class)
                ->searchCatalog(\Illuminate\Http\Request::create('/', 'GET', ['q' => $term]), Tenant::findOrFail(1))->getData(true);
            self::assertCount(1, $items);
            self::assertSame('manga', $items[0]['icon']);
        }
        self::assertSame('manga', CampoProductIcons::byName('MANGA'));
        self::assertNull(CampoProductIcons::byName('Manga sem identificação'));
    }

    public function test_fiscal_suggestions_are_scoped_dated_and_preserve_leading_zeroes(): void
    {
        (require database_path('migrations/2026_12_16_000004_add_product_fiscal_context.php'))->up();
        Schema::table('products', function (Blueprint $table) {
            $table->string('sku')->nullable();
            $table->string('ncm')->nullable();
        });
        DB::table('users')->insert(['id' => 1]);
        $user = new \App\Models\User();
        $user->id = 1;
        $user->setRelation('roles', collect());
        $global = GlobalProduct::create(['name' => 'Manga']);
        DB::table('products')->where('id', 1)->update(['global_product_id' => $global->id, 'sku' => '001']);
        $tenant = Tenant::findOrFail(1);
        $controller = app(\App\Http\Controllers\ProductFiscalController::class);
        $save = function (array $fields) use ($user, $global, $tenant, $controller) {
            $request = \Illuminate\Http\Request::create('/', 'POST', $fields + [
                'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31', 'source_reference' => 'Teste fictício', 'confirmed' => '1',
            ]);
            $request->setUserResolver(fn () => $user);
            $controller->store($request, $tenant, $global->id);
        };
        $ncm = ['scheme' => 'NCM', 'code' => '08045020'];
        try {
            $save($ncm);
            self::fail('Acesso indevido');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            self::assertSame(403, $e->getStatusCode());
        }
        $user->setRelation('roles', collect([(object) ['name' => 'super_admin']]));
        $save($ncm);
        $context = ['cfop' => '5102', 'crt' => '3', 'origin_uf' => 'MG', 'destination_uf' => 'MG'];
        $save($context + ['scheme' => 'IBS_CBS', 'code' => '000001', 'ibs_cbs_cst' => '000', 'reference_ncm' => $ncm['code']]);
        $lines = [['product' => ['id' => 1, 'name' => 'Manga', 'unit' => 'kg'], 'unit_price' => '1.2345']];
        $guide = app(\App\Services\Accounting\ProductFiscalGuide::class);
        $row = $guide->lines(1, $lines, '2027-01-01', $context)[0];
        self::assertSame('001', $row['cProd']);
        self::assertSame('1.2345', $row['vUnCom']);
        self::assertSame('000001', $row['cClassTrib']);
        self::assertSame('08045020', $row['NCM']);
        self::assertNull($guide->lines(2, $lines, '2027-01-01', $context)[0]['cProd']);
        self::assertNull($guide->lines(1, $lines, '2028-01-01', $context)[0]['NCM']);
        self::assertNull($guide->lines(1, $lines, '2027-01-01', ['crt' => '1'] + $context)[0]['cClassTrib']);
        $lines[0]['product']['ncm'] = '11111111';
        self::assertNull($guide->lines(1, $lines, '2027-01-01', $context)[0]['cClassTrib']);
        self::assertNull($guide->lines(1, $lines, '2027-01-01', $context)[0]['NCM']);
        $this->expectException(ValidationException::class);
        $save($ncm);
    }

    public function test_price_table_resource_table_builds_and_bulk_delete_authorizes_each_record(): void
    {
        $draft = $this->table('3.0000');
        DB::table('price_tables')->where('id', $draft->id)->update(['published_at' => null, 'active' => false]);
        $draft->refresh();
        $published = $this->table('4.0000');
        DB::table('price_tables')->where('id', $published->id)->update(['published_at' => now()]);
        $published->refresh();

        $table = \App\Filament\Resources\PriceTableResource::table(
            \Filament\Tables\Table::make(new \App\Filament\Resources\PriceTableResource\Pages\ListPriceTables())
        );

        $deleteBulk = collect($table->getBulkActions())
            ->flatMap(fn ($action) => $action instanceof \Filament\Tables\Actions\BulkActionGroup ? $action->getActions() : [$action])
            ->first(fn ($action) => $action instanceof \Filament\Tables\Actions\DeleteBulkAction);

        self::assertNotNull($deleteBulk);

        \Illuminate\Support\Facades\Gate::shouldReceive('allows')
            ->once()
            ->with('delete', \Mockery::on(fn (PriceTable $record) => $record->id === $draft->id))
            ->andReturn(true);

        $deleteBulk->process(null, [
            'records' => collect([$draft, $published]),
        ]);

        self::assertSoftDeleted('price_tables', ['id' => $draft->id]);
        self::assertNotSoftDeleted('price_tables', ['id' => $published->id]);
    }

    public function test_manage_price_table_items_saves_draft_prices_with_four_decimals_and_reloads_persisted_values(): void
    {
        DB::table('products')->insert([
            'id' => 3,
            'tenant_id' => 1,
            'name' => 'Banana Prata',
            'unit' => 'kg',
            'status' => true,
        ]);

        $draft = PriceTable::create([
            'tenant_id' => 1,
            'name' => 'Rascunho Teste',
            'year' => 2026,
            'active' => false,
            'published_at' => null,
        ]);
        \App\Models\PriceTableItem::create([
            'price_table_id' => $draft->id,
            'product_id' => 3,
            'sale_price' => '2.5000',
        ]);

        session(['tenant_id' => 1]);
        \Illuminate\Support\Facades\Gate::shouldReceive('authorize')->with('update', $draft)->andReturn(\Illuminate\Auth\Access\Response::allow());

        $page = new \App\Filament\Resources\PriceTableResource\Pages\ManagePriceTableItems();
        $page->record = $draft;
        $loadRows = new \ReflectionMethod($page, 'loadRows');
        $loadRows->setAccessible(true);
        $loadRows->invoke($page);

        self::assertSame('2.50', $page->rows[3]['sale_price']);
        self::assertTrue($page->rows[3]['active']);
        self::assertFalse($page->rows[1]['active']);

        // Activate product 1 with BR thousands + 4 decimals and deactivate product 3
        $page->rows[1]['active'] = true;
        $page->rows[1]['sale_price'] = '1.234,5678';
        $page->rows[1]['cost_price'] = '900,12';
        $page->toggleActive(3);

        $page->saveAll();

        $this->assertDatabaseHas('price_table_items', [
            'price_table_id' => $draft->id,
            'product_id' => 1,
            'sale_price' => '1234.5678',
            'cost_price' => '900.1200',
            'deleted_at' => null,
        ]);
        self::assertSoftDeleted('price_table_items', [
            'price_table_id' => $draft->id,
            'product_id' => 3,
        ]);
        self::assertSame('1234.5678', $page->rows[1]['sale_price']);
        self::assertSame('900.12', $page->rows[1]['cost_price']);
        self::assertFalse($page->rows[3]['active']);
    }

    public function test_manage_price_table_items_allows_direct_edit_on_published_but_blocks_superseded_contract_and_invalid_rows(): void
    {
        $published = $this->table('5.0000');
        session(['tenant_id' => 1]);
        \Illuminate\Support\Facades\Gate::shouldReceive('authorize')->andReturn(\Illuminate\Auth\Access\Response::allow());

        // 1. Published (not superseded, not contract-pinned) IS directly editable
        $pubPage = new \App\Filament\Resources\PriceTableResource\Pages\ManagePriceTableItems();
        $pubPage->record = $published;
        $loadRows = new \ReflectionMethod($pubPage, 'loadRows');
        $loadRows->setAccessible(true);
        $loadRows->invoke($pubPage);

        self::assertFalse($pubPage->isReadOnly());
        $pubPage->rows[1]['sale_price'] = '7,2500';
        $pubPage->saveAll();
        self::assertSame('7.2500', $published->items()->firstOrFail()->sale_price);

        // Deleting a published table remains blocked
        try {
            $published->delete();
            self::fail('Expected ValidationException when deleting a published table.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('table', $e->errors());
        }

        // 2. Contract-locked table IS read-only until project is soft-deleted
        $projectId = DB::table('sales_projects')->insertGetId([
            'tenant_id' => 1,
            'contract_price_table_id' => $published->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $contractPage = new \App\Filament\Resources\PriceTableResource\Pages\ManagePriceTableItems();
        $contractPage->record = $published->fresh();
        $loadRows->invoke($contractPage);
        self::assertTrue($contractPage->isReadOnly());
        self::assertStringContainsString('contrato', (string) $contractPage->lockReason());
        $contractPage->toggleActive(1);
        self::assertTrue($contractPage->rows[1]['active']);
        $contractPage->rows[1]['sale_price'] = '9.9900';
        try {
            $contractPage->saveAll();
            self::fail('Expected ValidationException for contract-locked table.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('table', $e->errors());
        }
        self::assertSame('7.2500', $published->items()->firstOrFail()->sale_price);

        // Soft-deleting the project releases the lock
        DB::table('sales_projects')->where('id', $projectId)->update(['deleted_at' => now()]);
        self::assertTrue($published->fresh()->isEditable());

        // 3. Superseded table IS read-only and blocks edits
        $superseded = $this->table('6.0000');
        DB::table('price_tables')->where('id', $superseded->id)->update(['superseded_at' => now(), 'active' => false]);
        $supPage = new \App\Filament\Resources\PriceTableResource\Pages\ManagePriceTableItems();
        $supPage->record = $superseded->fresh();
        $loadRows->invoke($supPage);
        self::assertTrue($supPage->isReadOnly());
        $supPage->toggleActive(1);
        self::assertTrue($supPage->rows[1]['active']);
        $supPage->rows[1]['sale_price'] = '11.0000';
        try {
            $supPage->saveAll();
            self::fail('Expected ValidationException for superseded table.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('table', $e->errors());
        }
        self::assertSame('6.0000', $superseded->items()->firstOrFail()->sale_price);

        // 4. Draft with invalid zero price triggers row-level ValidationException without touching DB
        $draft = PriceTable::create([
            'tenant_id' => 1,
            'name' => 'Rascunho Inválido',
            'year' => 2026,
            'active' => false,
            'published_at' => null,
        ]);
        $draftPage = new \App\Filament\Resources\PriceTableResource\Pages\ManagePriceTableItems();
        $draftPage->record = $draft;
        $loadRows->invoke($draftPage);
        $draftPage->rows[1]['active'] = true;
        $draftPage->rows[1]['sale_price'] = '0';

        try {
            $draftPage->saveAll();
            self::fail('Expected ValidationException for invalid sale_price.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('rows.1.sale_price', $e->errors());
        }
        self::assertSame(0, $draft->items()->count());
    }
}
