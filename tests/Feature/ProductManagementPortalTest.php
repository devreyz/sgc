<?php

namespace Tests\Feature;

use App\Http\Controllers\ProductPriceController;
use App\Models\GlobalProduct;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Support\BrazilianProductReference;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ProductManagementPortalTest extends TestCase
{
    public function test_brazilian_product_reference_provides_units_fiscal_suggestions_and_regional_seasonality(): void
    {
        $units = BrazilianProductReference::units();
        self::assertArrayHasKey('kg', $units);
        self::assertArrayHasKey('maço', $units);
        self::assertArrayHasKey('L', $units);

        $alface = BrazilianProductReference::suggestFiscalByName('Alface Crespa');
        self::assertNotNull($alface);
        self::assertSame('07051100', $alface['ncm']);
        self::assertSame('5101', $alface['cfop']);

        $polpa = BrazilianProductReference::suggestFiscalByName('Polpa de Abacate');
        self::assertNotNull($polpa);
        self::assertSame('08119000', $polpa['ncm']);
        self::assertNull($polpa['cest']);

        $regions = BrazilianProductReference::regions();
        self::assertCount(5, $regions);
        self::assertSame('NE', BrazilianProductReference::regionForState('BA'));
        self::assertSame('SE', BrazilianProductReference::regionForState('MG'));
        self::assertSame('S', BrazilianProductReference::regionForState('PR'));

        $season = BrazilianProductReference::seasonalityForProduct('Manga Palmer', 'SE');
        self::assertNotNull($season);
        self::assertCount(12, $season['months']);
        self::assertContains($season['current_status'], ['high', 'medium', 'low']);
    }

    public function test_product_portal_has_pt_br_pagination_no_blur_and_lazy_icon_select(): void
    {
        $pagination = require base_path('lang/pt_BR/pagination.php');
        self::assertStringContainsString('Anterior', $pagination['previous']);
        self::assertStringContainsString('Próxima', $pagination['next']);

        $appearance = File::get(resource_path('views/product-prices/appearance.blade.php'));
        self::assertStringNotContainsString('backdrop-filter: blur', $appearance);

        $uiControls = File::get(resource_path('js/campo-ui-controls.js'));
        self::assertStringContainsString('script, style, template, noscript', $uiControls);
        self::assertStringContainsString('BATCH_SIZE = 40', $uiControls);
        self::assertStringContainsString('sgc-select-option-icon', $uiControls);

        $productForm = File::get(resource_path('views/product-prices/product-form.blade.php'));
        self::assertStringContainsString('data-unit-select', $productForm);
        self::assertStringContainsString('data-suggest-fiscal', $productForm);
        self::assertStringContainsString('data-global-fiscal', $productForm);
        self::assertStringContainsString('name="ncm"', $productForm);
        self::assertStringContainsString('name="cest"', $productForm);
        self::assertStringContainsString('name="cfop"', $productForm);
        self::assertStringContainsString('name="fiscal_origin"', $productForm);
        self::assertStringContainsString('name="gtin"', $productForm);

        $catalogView = File::get(resource_path('views/product-prices/catalog.blade.php'));
        self::assertStringContainsString('product-prices.catalog.defaults', $catalogView);
        self::assertStringContainsString('name="default_ncm"', $catalogView);
        self::assertStringNotContainsString('backdrop-filter: blur', $catalogView);

        $show = File::get(resource_path('views/product-prices/show.blade.php'));
        self::assertStringContainsString('data-icon-url', $show);
        self::assertStringContainsString('vendor.pagination.bento', $show);
    }

    public function test_global_product_fiscal_defaults_precedence_search_permissions_and_local_override(): void
    {
        $this->setUpGlobalFiscalSchema();

        $tenant = Tenant::create(['name' => 'Associação Teste', 'slug' => 'associacao-teste']);

        // 1. Precedence: reference < global_products.default_* < global_product_classifications
        $refOnly = GlobalProduct::create(['name' => 'Alface Crespa', 'active' => true]);
        $refResolved = $refOnly->resolvedFiscalDefaults('2026-12-30');
        self::assertSame('07051100', $refResolved['ncm']);
        self::assertSame('reference', $refResolved['source']);

        $withGlobal = GlobalProduct::create([
            'name' => 'Alface Especial',
            'active' => true,
            'default_ncm' => '07051900',
            'default_cest' => '1709600',
            'default_cfop' => '5102',
            'default_fiscal_origin' => 2,
            'default_unit' => 'un',
        ]);
        $globalResolved = $withGlobal->resolvedFiscalDefaults('2026-12-30');
        self::assertSame('07051900', $globalResolved['ncm']);
        self::assertSame('1709600', $globalResolved['cest']);
        self::assertSame('5102', $globalResolved['cfop']);
        self::assertSame(2, $globalResolved['fiscal_origin']);
        self::assertSame('un', $globalResolved['unit']);
        self::assertSame('global', $globalResolved['source']);

        DB::table('global_product_classifications')->insert([
            'global_product_id' => $withGlobal->id,
            'scheme' => 'NCM',
            'code' => '07051100',
            'status' => 'verified',
            'valid_from' => '2026-01-01',
            'valid_until' => '2026-12-31',
            'source_reference' => 'Tabela TIPI teste',
        ]);
        $classified = $withGlobal->resolvedFiscalDefaults('2026-12-30');
        self::assertSame('07051100', $classified['ncm']);
        self::assertSame('1709600', $classified['cest']);
        self::assertSame('5102', $classified['cfop']);
        self::assertSame(2, $classified['fiscal_origin']);
        self::assertSame('un', $classified['unit']);
        self::assertSame('classification', $classified['source']);

        // 2. searchCatalog exposes resolved defaults
        $globalOnly = GlobalProduct::create([
            'name' => 'Queijo Artesanal da Serra',
            'code' => 'LT99',
            'active' => true,
            'default_ncm' => '04069090',
            'default_cest' => '1702300',
            'default_cfop' => '5405',
            'default_fiscal_origin' => 0,
            'default_unit' => 'kg',
        ]);

        Gate::shouldReceive('authorize')->with('create', Product::class)->andReturn(Response::allow());
        Gate::shouldReceive('authorize')->with('update', \Mockery::type(Product::class))->andReturn(Response::allow());

        $controller = app(ProductPriceController::class);
        $searchItems = $controller->searchCatalog(
            Request::create('/', 'GET', ['q' => 'LT99']),
            $tenant
        )->getData(true);

        self::assertCount(1, $searchItems);
        self::assertSame('04069090', $searchItems[0]['suggested_ncm']);
        self::assertSame('1702300', $searchItems[0]['suggested_cest']);
        self::assertSame('5405', $searchItems[0]['suggested_cfop']);
        self::assertSame(0, $searchItems[0]['suggested_fiscal_origin']);
        self::assertSame('kg', $searchItems[0]['suggested_unit']);
        self::assertSame('global', $searchItems[0]['fiscal_source']);

        // 3. updateCatalogDefaults rejects non-super_admin and persists for super_admin
        $user = new User();
        $user->id = 10;
        $user->setRelation('roles', collect());

        $nonAdminReq = Request::create('/', 'POST', ['default_ncm' => '04061010']);
        $nonAdminReq->setUserResolver(fn () => $user);

        try {
            $controller->updateCatalogDefaults($nonAdminReq, $tenant, $globalOnly->id);
            self::fail('Usuário sem super_admin não deveria editar padrões globais.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }

        $user->setRelation('roles', collect([(object) ['name' => 'super_admin']]));
        $adminReq = Request::create('/', 'POST', [
            'default_ncm' => '0406.10.10',
            'default_cest' => '17.023.00',
            'default_cfop' => '5101',
            'default_fiscal_origin' => '4',
            'default_unit' => 'pct',
        ]);
        $adminReq->setUserResolver(fn () => $user);
        $controller->updateCatalogDefaults($adminReq, $tenant, $globalOnly->id);

        $globalOnly->refresh();
        self::assertSame('04061010', $globalOnly->default_ncm);
        self::assertSame('1702300', $globalOnly->default_cest);
        self::assertSame('5101', $globalOnly->default_cfop);
        self::assertSame(4, $globalOnly->default_fiscal_origin);
        self::assertSame('pct', $globalOnly->default_unit);

        // 4. Local Product override does not mutate GlobalProduct defaults
        $saveReq = Request::create('/', 'POST', [
            'name' => 'Queijo Artesanal da Serra',
            'unit' => 'un',
            'type' => 'producao',
            'status' => '1',
            'global_product_id' => $globalOnly->id,
            'ncm' => '0406.90.30',
            'cfop' => '5405',
            'fiscal_origin' => '0',
        ]);
        $saveReq->setUserResolver(fn () => $user);
        $controller->saveProduct($saveReq, $tenant);

        $localProduct = Product::where('tenant_id', $tenant->id)->firstOrFail();
        self::assertSame('04069030', $localProduct->ncm);
        self::assertSame('5405', $localProduct->cfop);
        self::assertSame('un', $localProduct->unit);

        $globalOnly->refresh();
        self::assertSame('04061010', $globalOnly->default_ncm);
        self::assertSame('5101', $globalOnly->default_cfop);
        self::assertSame('pct', $globalOnly->default_unit);
    }

    public function test_all_599_global_products_have_valid_official_tipi_and_cest_codes(): void
    {
        $rows = json_decode(File::get(database_path('seeders/global-products-v1.json')), true, flags: JSON_THROW_ON_ERROR);
        self::assertCount(599, $rows);

        $byName = [];
        foreach ($rows as $row) {
            self::assertMatchesRegularExpression('/^\d{8}$/', $row['default_ncm'], "Invalid NCM for {$row['code']} ({$row['name']})");
            self::assertNotContains($row['default_ncm'], ['08109000', '08109019'], "Extinct/invalid NCM for {$row['code']}");
            if ($row['default_cest'] !== null) {
                self::assertMatchesRegularExpression('/^\d{7}$/', $row['default_cest'], "Invalid CEST for {$row['code']}");
            }
            self::assertMatchesRegularExpression('/^[56]\d{3}$/', $row['default_cfop'], "Invalid CFOP for {$row['code']}");
            self::assertGreaterThanOrEqual(0, $row['default_fiscal_origin']);
            self::assertLessThanOrEqual(8, $row['default_fiscal_origin']);
            self::assertNotEmpty($row['default_unit']);
            self::assertLessThanOrEqual(6, mb_strlen($row['default_unit']), "Unit > 6 chars for {$row['code']}");
            $byName[$row['name']] = $row;
        }

        // Spot checks alinhados à TIPI (Decreto 11.158/2022) e Convênio ICMS 142/2018
        self::assertSame('08119000', $byName['Polpa de abacate']['default_ncm']);
        self::assertNull($byName['Polpa de abacate']['default_cest']);
        self::assertSame('08111000', $byName['Polpa de morango']['default_ncm']);
        self::assertSame('08112000', $byName['Amora congelada']['default_ncm']);
        self::assertSame('08109015', $byName['Maracujá']['default_ncm']);
        self::assertSame('08109016', $byName['Pitaya']['default_ncm']);
        self::assertSame('08107000', $byName['Caqui']['default_ncm']);
        self::assertSame('08031000', $byName['Banana-da-terra']['default_ncm']);
        self::assertSame('02031900', $byName['Carne suína']['default_ncm']);
        self::assertSame('04061010', $byName['Muçarela']['default_ncm']);
        self::assertSame('1702401', $byName['Muçarela']['default_cest']);
        self::assertSame('04061090', $byName['Requeijão']['default_ncm']);
        self::assertSame('1702300', $byName['Requeijão']['default_cest']);
        self::assertSame('04051000', $byName['Manteiga']['default_ncm']);
        self::assertSame('1702500', $byName['Manteiga']['default_cest']);
        self::assertSame('04039000', $byName['Coalhada']['default_ncm']);
        self::assertSame('1702200', $byName['Coalhada']['default_cest']);
        self::assertSame('11062000', $byName['Farinha de mandioca']['default_ncm']);
        self::assertNull($byName['Farinha de mandioca']['default_cest']);
        self::assertSame('07133319', $byName['Feijão preto']['default_ncm']);
        self::assertSame('19012000', $byName['Pão de queijo congelado']['default_ncm']);
        self::assertSame('20098921', $byName['Água de coco']['default_ncm']);
        self::assertSame('1701100', $byName['Água de coco']['default_cest']);
        self::assertSame('16041310', $byName['Sardinha em lata']['default_ncm']);
        self::assertSame('1708000', $byName['Sardinha em lata']['default_cest']);
    }

    public function test_gtin_gs1_validation_utrib_limit_tenant_scoped_sku_and_seeder_backfill(): void
    {
        // GS1 Modulo-10 checks
        self::assertTrue(BrazilianProductReference::isValidGtin(null));
        self::assertTrue(BrazilianProductReference::isValidGtin(''));
        self::assertTrue(BrazilianProductReference::isValidGtin('sem gtin'));
        self::assertTrue(BrazilianProductReference::isValidGtin('7891000100103')); // EAN-13 válido
        self::assertTrue(BrazilianProductReference::isValidGtin('78912342'));      // EAN-8 válido
        self::assertTrue(BrazilianProductReference::isValidGtin('17891000100100')); // GTIN-14 válido
        self::assertFalse(BrazilianProductReference::isValidGtin('7891000100104')); // DV inválido
        self::assertFalse(BrazilianProductReference::isValidGtin('123456'));        // comprimento inválido
        self::assertFalse(BrazilianProductReference::isValidGtin('ABC1234567890')); // não numérico

        $this->setUpGlobalFiscalSchema();

        // Seeder popula todos os 599 e faz backfill apenas de NULL sem sobrescrever edições manuais
        $seed = new \Database\Seeders\GlobalProductCatalogSeeder();
        $seed->run();
        self::assertSame(599, GlobalProduct::count());
        self::assertSame(0, GlobalProduct::whereNull('default_ncm')->count());

        $maracuja = GlobalProduct::where('code', 'CG-0062')->firstOrFail();
        self::assertSame('08109015', $maracuja->default_ncm);

        $maracuja->update(['default_ncm' => '08109090']); // edição manual
        $acai = GlobalProduct::where('code', 'CG-0004')->firstOrFail();
        $acai->update(['default_ncm' => null]); // campo vazio a ser preenchido

        $seed->run();
        self::assertSame('08109090', $maracuja->fresh()->default_ncm);
        self::assertSame('08109090', $acai->fresh()->default_ncm);

        // Tenant-scoped SKU uniqueness + GTIN & uTrib validation in ProductPriceController::saveProduct
        $t1 = Tenant::create(['name' => 'Org 1', 'slug' => 'org-1']);
        $t2 = Tenant::create(['name' => 'Org 2', 'slug' => 'org-2']);
        $user = new User();
        $user->id = 1;
        $user->setRelation('roles', collect([(object) ['name' => 'super_admin']]));
        Gate::shouldReceive('authorize')->andReturn(Response::allow());
        $controller = app(ProductPriceController::class);

        $req1 = Request::create('/', 'POST', [
            'name' => 'Alface A', 'unit' => 'maço', 'type' => 'producao', 'status' => '1',
            'sku' => '001', 'gtin' => 'sem gtin', 'unit_taxable' => 'MACO',
        ]);
        $req1->setUserResolver(fn () => $user);
        $controller->saveProduct($req1, $t1);

        $req2 = Request::create('/', 'POST', [
            'name' => 'Alface B', 'unit' => 'maço', 'type' => 'producao', 'status' => '1',
            'sku' => '001', 'gtin' => '7891000100103', 'unit_taxable' => 'MACO',
        ]);
        $req2->setUserResolver(fn () => $user);
        $controller->saveProduct($req2, $t2);

        self::assertSame(2, Product::where('sku', '001')->count());
        self::assertSame('SEM GTIN', Product::where('tenant_id', $t1->id)->value('gtin'));

        // GTIN inválido e uTrib > 6 chars devem falhar validação
        $badReq = Request::create('/', 'POST', [
            'name' => 'Alface C', 'unit' => 'maço', 'type' => 'producao', 'status' => '1',
            'sku' => '001', 'gtin' => '7891000100104', 'unit_taxable' => 'UNIDADE',
        ]);
        $badReq->setUserResolver(fn () => $user);
        try {
            $controller->saveProduct($badReq, $t1);
            self::fail('Deveria rejeitar SKU duplicado no mesmo tenant, GTIN inválido e uTrib > 6.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            self::assertArrayHasKey('sku', $exception->errors());
            self::assertArrayHasKey('gtin', $exception->errors());
            self::assertArrayHasKey('unit_taxable', $exception->errors());
        }
    }

    public function test_product_prices_navigation_associate_bottom_nav_apk_pdf_and_compare_views(): void
    {
        $tenant = (object) ['slug' => 'associacao-teste'];

        // Bottom nav do portal de produtos: 4 itens mobile + Pesquisas no desktop
        $nav = \App\Support\PortalNavigation::make('product-prices', 'tables', $tenant);
        $mobileItems = array_values(array_filter($nav['items'], static fn (array $item): bool => ($item['mobile'] ?? true) !== false));
        self::assertCount(4, $mobileItems);
        self::assertSame(['products', 'tables', 'analytics', 'catalog'], array_column($mobileItems, 'key'));
        self::assertCount(5, $nav['items']);

        // Correção da bottom nav do associado (Screenshot 2: não produtor deve ter >= 3 itens visíveis no mobile)
        $assocNav = \App\Support\PortalNavigation::make('associate', 'dashboard', $tenant, [
            'projects' => false,
            'deliveries' => false,
            'ledger' => false,
            'contributions' => true,
        ]);
        $assocMobile = array_values(array_filter($assocNav['items'], static fn (array $item): bool => ($item['mobile'] ?? true) !== false));
        self::assertGreaterThanOrEqual(3, count($assocMobile));
        self::assertSame(['dashboard', 'services', 'contributions'], array_column($assocMobile, 'key'));

        // Views: APK PDF, padrão da organização, sem preço médio e comparação responsiva
        $indexView = File::get(resource_path('views/product-prices/index.blade.php'));
        self::assertStringNotContainsString('Preço médio', $indexView);
        self::assertStringNotContainsString('Média R$', $indexView);
        self::assertStringContainsString("PortalNavigation::make('product-prices'", $indexView);

        $showView = File::get(resource_path('views/product-prices/show.blade.php'));
        self::assertStringContainsString('data-sgc-pdf', $showView);
        self::assertStringContainsString('Definir como padrão da organização', $showView);
        self::assertStringNotContainsString('Preço médio', $showView);
        self::assertStringContainsString('data-toggle-item-form', $showView);
        self::assertStringContainsString('pp-item-card', $showView);

        $researchView = File::get(resource_path('views/product-prices/research.blade.php'));
        self::assertStringContainsString('data-sgc-pdf-form', $researchView);

        $compareView = File::get(resource_path('views/product-prices/compare.blade.php'));
        self::assertStringContainsString('pp-compare-mobile', $compareView);
        self::assertStringContainsString('pp-unit-pill', $compareView);
        self::assertStringContainsString(':product="$row[\'product\']"', $compareView);
    }

    public function test_price_table_item_toggle_hides_item_from_pricing_and_exports(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedBigInteger('default_price_table_id')->nullable();
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('global_product_id')->nullable();
            $table->string('icon_key')->nullable();
            $table->string('name');
            $table->string('unit', 10)->default('kg');
            $table->boolean('status')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('price_tables', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->boolean('active')->default(false);
            $table->boolean('is_pdv_default')->default(false);
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->unsignedBigInteger('predecessor_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('price_table_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('price_table_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('sale_price', 12, 4);
            $table->decimal('cost_price', 12, 4)->nullable();
            $table->string('unit_snapshot', 10)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('log_name')->nullable();
            $table->text('description');
            $table->nullableMorphs('subject');
            $table->string('event')->nullable();
            $table->nullableMorphs('causer');
            $table->json('properties')->nullable();
            $table->uuid('batch_uuid')->nullable();
            $table->timestamps();
        });

        (require database_path('migrations/2026_12_30_000004_add_active_to_price_table_items_table.php'))->up();
        (require database_path('migrations/2026_12_30_000004_add_active_to_price_table_items_table.php'))->up();

        $tenant = Tenant::create(['name' => 'Org Teste', 'slug' => 'org-teste']);
        $product = Product::forceCreate(['tenant_id' => $tenant->id, 'name' => 'Alface', 'unit' => 'maço', 'status' => true]);
        $table = \App\Models\PriceTable::create(['tenant_id' => $tenant->id, 'name' => 'Tabela Teste', 'active' => true, 'published_at' => now()]);
        $item = $table->items()->create(['product_id' => $product->id, 'sale_price' => '4.5000']);

        $pricing = app(\App\Services\PricingService::class);
        self::assertSame('4.5000', $pricing->resolveTablePrice($product, $table)['sale_price']);
        self::assertSame(1, $pricing->productsForTable($tenant->id, $table->id)->count());

        Gate::shouldReceive('authorize')->andReturn(Response::allow());
        $controller = app(ProductPriceController::class);
        $toggleReq = Request::create('/', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $response = $controller->togglePriceItem($toggleReq, $tenant, $table->id, $item->id)->getData(true);

        self::assertTrue($response['ok']);
        self::assertFalse($response['active']);
        self::assertSame('inactive_item', $pricing->resolveTablePrice($product, $table)['reason']);
        self::assertSame(0, $pricing->productsForTable($tenant->id, $table->id)->count());

        // Reativa
        $response2 = $controller->togglePriceItem($toggleReq, $tenant, $table->id, $item->id)->getData(true);
        self::assertTrue($response2['active']);
        self::assertSame('4.5000', $pricing->resolveTablePrice($product, $table)['sale_price']);
    }

    private function setUpGlobalFiscalSchema(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('global_products', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable()->unique();
            $table->string('category')->nullable();
            $table->string('family')->nullable();
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->string('icon_key')->nullable();
            $table->timestamps();
        });

        Schema::create('global_product_aliases', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('global_product_id');
            $table->string('name');
        });

        Schema::create('global_product_classifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('global_product_id');
            $table->string('scheme', 20);
            $table->string('code', 20);
            $table->string('status', 20)->default('verified');
            $table->date('valid_from');
            $table->date('valid_until')->nullable();
            $table->string('source_reference')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('global_product_id')->nullable();
            $table->string('icon_key')->nullable();
            $table->string('name');
            $table->string('sku')->nullable();
            $table->unique(['tenant_id', 'sku']);
            $table->string('type')->default('producao');
            $table->string('unit', 10)->default('kg');
            $table->string('ncm', 8)->nullable();
            $table->text('description')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_units', function (Blueprint $table): void {
            $table->string('code', 10)->primary();
            $table->string('label');
        });

        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('log_name')->nullable();
            $table->text('description');
            $table->nullableMorphs('subject');
            $table->string('event')->nullable();
            $table->nullableMorphs('causer');
            $table->json('properties')->nullable();
            $table->uuid('batch_uuid')->nullable();
            $table->timestamps();
        });

        (require database_path('migrations/2026_12_30_000001_add_fiscal_codes_to_products_table.php'))->up();
        (require database_path('migrations/2026_12_30_000003_add_default_fiscal_codes_to_global_products_table.php'))->up();
    }
}
