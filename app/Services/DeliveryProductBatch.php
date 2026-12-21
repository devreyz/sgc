<?php

namespace App\Services;

use App\Models\ProjectDemand;
use App\Models\SalesProject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeliveryProductBatch
{
    public function __construct(private readonly DeliveryCommands $commands) {}

    public function store(Request $request, int $projectId): JsonResponse
    {
        $tenant = (int) session('tenant_id');
        $user = (int) $request->user()?->getAuthIdentifier();
        abort_unless($tenant && $user, 403);
        $data = $request->validate([
            'operation' => ['required', 'uuid'],
            'associate_id' => ['required', 'integer', 'min:1'],
            'delivery_date' => ['required', 'date_format:Y-m-d'],
            'products' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'products.*' => ['array:product_id,project_demand_id,quantity,quality_grade'],
            'products.*.product_id' => ['required', 'integer', 'distinct', 'min:1'],
            'products.*.project_demand_id' => ['nullable', 'integer', 'min:1'],
            'products.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'min:0.001'],
            'products.*.quality_grade' => ['nullable', 'in:A,B,C'],
        ]);
        $scope = hash('sha256', "delivery.products:$tenant:$user:$projectId");
        $digest = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($tenant, $user, $projectId, $scope, $digest, $data) {
            $project = SalesProject::where('tenant_id', $tenant)->lockForUpdate()->findOrFail($projectId);
            // The same operation ledger is used by the assistant, with a separate scope.
            $ledger = DB::table('dot_operations');
            $existing = (clone $ledger)->where('id', $data['operation'])->lockForUpdate()->first();
            if ($existing) {
                $ref = json_decode($existing->reference, true);
                abort_unless($existing->scope === $scope && $existing->action === 'delivery.products'
                    && ($ref['digest'] ?? null) === $digest, 409, 'Operação diferente. Confira o histórico.');

                return response()->json(['success' => true, 'ids' => $ref['ids'], 'replayed' => true]);
            }

            $ids = [];
            foreach ($data['products'] as $index => $row) {
                $demand = $row['project_demand_id'] ?? null;
                if ($demand) {
                    $valid = ProjectDemand::where('tenant_id', $tenant)->where('sales_project_id', $projectId)
                        ->where('product_id', $row['product_id'])->whereKey($demand)->exists();
                    if (! $valid) {
                        throw ValidationException::withMessages(["products.$index" => 'Produto incompatível com o projeto.']);
                    }
                } elseif (! $project->allow_any_product) {
                    throw ValidationException::withMessages(["products.$index" => 'Selecione um produto contratado pelo projeto.']);
                }
                $entry = Request::create('/', 'POST', $row + [
                    'sales_project_id' => $projectId,
                    'associate_id' => $data['associate_id'],
                    'delivery_date' => $data['delivery_date'],
                ]);
                $result = $this->commands->store($entry, $projectId);
                $body = $result->getData(true);
                if (! $result->isSuccessful() || empty($body['delivery']['id'])) {
                    throw ValidationException::withMessages(["products.$index" => $body['message'] ?? 'Revise o produto.']);
                }
                $ids[] = $body['delivery']['id'];
            }
            $ledger->insert([
                'id' => $data['operation'], 'tenant_id' => $tenant, 'user_id' => $user, 'scope' => $scope,
                'action' => 'delivery.products', 'created_at' => now(),
                'reference' => json_encode(compact('ids', 'digest'), JSON_THROW_ON_ERROR),
            ]);

            return response()->json(['success' => true, 'ids' => $ids, 'replayed' => false]);
        });
    }
}
