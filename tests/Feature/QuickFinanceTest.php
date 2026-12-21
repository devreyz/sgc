<?php

namespace Tests\Feature;

use App\Http\Controllers\Finance\FinanceManagementController;
use App\Models\Tenant;
use App\Support\FinanceModuleRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class QuickFinanceTest extends TestCase
{
    private function listing(array $filters, int $tenantId = 1): array
    {
        session(['tenant_id' => 1]);
        $tenant = (new Tenant)->forceFill(['id' => $tenantId]);
        $request = Request::create('/', 'GET', $filters);
        $request->setUserResolver(fn () => new class {
            public function can(string $ability): bool
            {
                return $ability === 'view_any_expense';
            }
        });

        return app(FinanceManagementController::class)->data($request, $tenant, 'expenses')->getData(true);
    }

    public function test_filters_apply_before_pagination_and_preserve_tenant_scope(): void
    {
        config(['database.default' => 'quick', 'database.connections.quick' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        $config = FinanceModuleRegistry::get('expenses');
        $columns = array_unique(array_merge($config['columns'], array_keys($config['fields'])));
        DB::connection()->getSchemaBuilder()->create('expenses', function ($table) use ($columns) {
            $table->id();
            $table->integer('tenant_id');
            $table->softDeletes();
            foreach ($columns as $column) {
                $table->string($column)->nullable();
            }
        });
        foreach ([[1, 'pending', '2026-12-21'], [2, 'pending', '2026-12-21'], [1, 'paid', '2026-12-21'], [1, 'pending', '2026-12-22']] as [$tenant, $status, $date]) {
            DB::table('expenses')->insert(['tenant_id' => $tenant, 'status' => $status, 'due_date' => $date, 'description' => 'Teste']);
        }
        $result = $this->listing(['q' => 'Teste', 'from' => '2026-12-21', 'until' => '2026-12-21', 'status' => 'pending']);
        $this->assertSame([1], array_column($result['data'], 'id'));
        $this->assertSame(1, $result['meta']['total']);
        $this->assertFalse($result['abilities']['update']);
        $this->assertSame(3, $this->listing([])['meta']['total']);
        $request = Request::create('/', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $request->setUserResolver(fn () => new class {
            public function can(string $ability): bool
            {
                return in_array($ability, ['view_expense', 'view_any_expense'], true);
            }
        });
        $tenant = (new Tenant)->forceFill(['id' => 1]);
        $controller = app(FinanceManagementController::class);
        $detail = $controller->show($request, $tenant, 'expenses', 1);
        $this->assertSame(1, $detail->getData(true)['record']['id']);
        $this->assertTrue($detail->headers->hasCacheControlDirective('no-store'));
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $controller->show($request, $tenant, 'expenses', 2);
    }

    public function test_invalid_status_and_period_are_rejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->listing(['status' => 'invalid', 'from' => '2026-12-22', 'until' => '2026-12-01']);
    }

    public function test_cross_tenant_request_is_rejected(): void
    {
        $this->expectException(HttpException::class);
        $this->listing([], 2);
    }
}
