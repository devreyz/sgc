<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\ProjectStatus;
use App\Models\Associate;
use App\Models\Customer;
use App\Models\PriceTable;
use App\Models\Product;
use App\Models\ProductionDelivery;
use App\Models\ProjectDemand;
use App\Models\SalesProject;
use App\Models\Tenant;
use App\Services\Planning\ProjectPlanningService;
use App\Services\PreDistributions\PreDistributionReconciliationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class DeliveryCommands
{
    public function store(Request $request, int $projectId)
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Selecione uma organização primeiro.'], 403);
        }

        $validated = $request->validate([
            'sales_project_id' => 'nullable|integer',
            'project_demand_id' => 'nullable|exists:project_demands,id',
            'product_id' => 'nullable|exists:products,id',
            'associate_id' => 'required|exists:associates,id',
            'delivery_date' => 'required|date',
            'quantity' => 'required|numeric|min:0.001',
            'quality_grade' => 'nullable|string|max:50',
            'quality_notes' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:1000',
            'allow_separate_same_day' => 'nullable|boolean',
        ]);

        $project = SalesProject::where('tenant_id', $tenantId)->find($projectId);

        if (! $project) {
            return response()->json(['success' => false, 'message' => 'Projeto não encontrado.'], 404);
        }

        if (isset($validated['sales_project_id']) && (int) $validated['sales_project_id'] !== $projectId) {
            return response()->json(['success' => false, 'message' => 'O projeto informado não corresponde à rota acessada.'], 422);
        }

        if ($project->status !== ProjectStatus::ACTIVE) {
            return response()->json([
                'success' => false,
                'message' => 'Não é possível registrar entregas para este projeto. Status atual: '.$project->status->getLabel().'. O projeto precisa estar "Em Execução".',
            ], 422);
        }

        if (empty($validated['project_demand_id']) && empty($validated['product_id'])) {
            return response()->json(['success' => false, 'message' => 'Selecione o produto a ser entregue.'], 422);
        }

        $associate = Associate::query()
            ->where('tenant_id', $tenantId)
            ->findOrFail($validated['associate_id']);
        if (! $project->isAssociateAllowed($associate->id)) {
            return response()->json([
                'success' => false,
                'message' => 'Este associado nao esta na lista de participantes ativos deste projeto.',
            ], 422);
        }

        try {
            DB::beginTransaction();

            $quantity = (float) $validated['quantity'];
            $unitPrice = 0;
            $productId = null;
            $demandId = null;

            $allowSeparate = (bool) ($validated['allow_separate_same_day'] ?? false);
            $duplicate = null;

            if (! empty($validated['project_demand_id'])) {
                $demand = ProjectDemand::where('tenant_id', $tenantId)
                    ->where('sales_project_id', $project->id)
                    ->findOrFail($validated['project_demand_id']);
                $unitPrice = 0.0;
                $productId = $demand->product_id;
                $demandId = $demand->id;

                // Prevenir duplicatas (exceto quando entrega separada no mesmo dia for solicitada explicitamente)
                if (! $allowSeparate) {
                    $duplicate = ProductionDelivery::where('tenant_id', $tenantId)
                        ->where('sales_project_id', $projectId)
                        ->where('project_demand_id', $demandId)
                        ->where('associate_id', $validated['associate_id'])
                        ->where('delivery_date', $validated['delivery_date'])
                        ->where('created_at', '>=', now()->subSeconds(30))
                        ->first();
                }
            } else {
                $product = Product::where('tenant_id', $tenantId)
                    ->where('status', true)
                    ->findOrFail($validated['product_id']);
                $unitPrice = 0.0;
                $productId = $product->id;
                $demandId = null;

                if (! $allowSeparate) {
                    $duplicate = ProductionDelivery::where('tenant_id', $tenantId)
                        ->where('sales_project_id', $projectId)
                        ->where('product_id', $productId)
                        ->where('associate_id', $validated['associate_id'])
                        ->where('delivery_date', $validated['delivery_date'])
                        ->where('created_at', '>=', now()->subSeconds(30))
                        ->first();
                }
            }

            if ($duplicate) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Entrega já registrada recentemente para este produto/associado/data.',
                    'existing' => ['id' => $duplicate->id],
                ], 409);
            }

            // Validação: limite de quantidade por produto/associado no projeto
            if ($productId) {
                $limitService = app(AssociateProjectLimitService::class);
                $limitService->assertContext($project, $associate);
                $limitService->validateDelivery($project, $associate, $productId, $quantity);

            }

            $grossValue = bcmul((string) $quantity, (string) $unitPrice, 8);

            $calculator = app(ProjectFinancialCalculator::class);
            $financial = $calculator->calculate($project, $grossValue);
            $adminFeeAmount = $financial['total_fee'];
            $netValue = $financial['net'];

            $delivery = ProductionDelivery::create([
                'tenant_id' => $tenantId,
                'sales_project_id' => $projectId,
                'project_demand_id' => $demandId,
                'associate_id' => $validated['associate_id'],
                'product_id' => $productId,
                'delivery_date' => $validated['delivery_date'],
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'admin_fee_amount' => $adminFeeAmount,
                'net_value' => $netValue,
                'status' => DeliveryStatus::PENDING,
                'quality_grade' => $validated['quality_grade'] ?? null,
                'quality_notes' => $validated['quality_notes'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'received_by' => Auth::id(),
                'paid' => false,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Entrega registrada com sucesso!',
                'delivery' => [
                    'id' => $delivery->id,
                    'quantity' => (float) $delivery->quantity,
                    'net_value' => (float) $delivery->net_value,
                    'status' => $delivery->status->getLabel(),
                ],
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        } catch (\Exception $e) {
            DB::rollBack();

            $correlationId = (string) Str::uuid();
            Log::error('Falha ao registrar entrega.', [
                'correlation_id' => $correlationId,
                'tenant_id' => $tenantId,
                'sales_project_id' => $projectId,
                'associate_id' => $validated['associate_id'] ?? null,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Nao foi possivel registrar a entrega. Tente novamente.',
                'correlation_id' => $correlationId,
            ], 500);
        }
    }

    public function updateDelivery(Request $request, int $deliveryId)
    {
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Sessão expirada.'], 403);
        }

        $validated = $request->validate([
            'delivery_date' => 'required|date',
            'quantity' => 'required|numeric|min:0.001|decimal:0,4',
            'quality_grade' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:1000',
        ]);

        return DB::transaction(function () use ($deliveryId, $tenantId, $validated) {
            $delivery = ProductionDelivery::where('tenant_id', $tenantId)
                ->whereNull('parent_delivery_id')
                ->with('salesProject')
                ->lockForUpdate()
                ->findOrFail($deliveryId);

            if (! in_array($delivery->status, [DeliveryStatus::PENDING, DeliveryStatus::APPROVED], true)) {
                return response()->json(['success' => false, 'message' => 'Apenas entregas pendentes ou aprovadas podem ser editadas.'], 400);
            }

            if ($delivery->salesProject && ! $delivery->salesProject->status?->allowsFinancial()) {
                return response()->json(['success' => false, 'message' => 'Não é possível editar entregas de um projeto que não está em fase financeira ativa.'], 400);
            }

            if (Schema::hasTable('production_delivery_quantity_adjustments')
                && $delivery->quantityAdjustments()->exists()
                && bccomp((string) $validated['quantity'], (string) $delivery->quantity, 4) !== 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'A quantidade desta entrega possui histórico de rejeição ou devolução. Use a ação de devolução para preservar a auditoria.',
                ], 422);
            }

            $distributedQuantity = $this->lockedDistributionQuantity((int) $tenantId, $delivery->id);

            if (bccomp((string) $validated['quantity'], $distributedQuantity, 4) < 0) {
                return response()->json([
                    'success' => false,
                    'message' => sprintf(
                        'Nao e possivel reduzir esta entrega para %.4f, pois ja existem %.4f distribuidos. Ajuste as distribuicoes antes de alterar a entrega.',
                        (float) $validated['quantity'],
                        $distributedQuantity
                    ),
                ], 422);
            }
            $delivery->update([
                'delivery_date' => $validated['delivery_date'],
                'quantity' => $validated['quantity'],
                'quality_grade' => $validated['quality_grade'] ?? null,
                'notes' => array_key_exists('notes', $validated)
                    ? $validated['notes']
                    : $delivery->notes,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Entrega atualizada com sucesso.',
                'delivery' => [
                    'id' => $delivery->id,
                    'delivery_date' => $delivery->delivery_date->format('d/m/Y'),
                    'quantity' => (float) $delivery->quantity,
                    'net_value' => (float) $delivery->net_value,
                    'quality_grade' => $delivery->quality_grade,
                ],
            ]);
        });
    }

    public function approveDelivery(int $deliveryId)
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Tenant não encontrado'], 403);
        }

        try {
            $delivery = ProductionDelivery::where('tenant_id', $tenantId)->findOrFail($deliveryId);

            if ($delivery->status !== DeliveryStatus::PENDING) {
                return response()->json(['success' => false, 'message' => 'Esta entrega já foi processada.'], 400);
            }

            $delivery->update([
                'status' => DeliveryStatus::APPROVED,
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);

            return response()->json(['success' => true, 'message' => 'Entrega aprovada com sucesso!']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erro ao aprovar: '.$e->getMessage()], 500);
        }
    }

    public function distributeGroup(Request $request, int $deliveryId)
    {
        $tenantId = (int) session('tenant_id');
        abort_unless($tenantId && $request->user(), 403);
        $data = $request->validate([
            'operation_key' => 'required|uuid',
            'project_id' => 'required|integer|min:1',
            'product_id' => 'required|integer|min:1',
            'customer_id' => 'required|integer|min:1',
            'quantity' => 'required|numeric|min:0.001|decimal:0,4',
            'allocations' => 'required|array|list|min:1|max:100',
            'allocations.*' => 'array:id,associate_id,quantity,balance',
            'allocations.*.id' => 'required|integer|min:1|distinct',
            'allocations.*.associate_id' => 'required|integer|min:1',
            'allocations.*.quantity' => 'required|numeric|min:0.001|decimal:0,4',
            'allocations.*.balance' => 'required|numeric|min:0.001|decimal:0,4',
        ]);
        abort_unless((int) $data['allocations'][0]['id'] === $deliveryId, 422);
        $operation = new DeliveryDistributionOperation($tenantId, $deliveryId, (int) $request->user()->id,
            $data['operation_key'], ['group' => $data]);

        return DB::transaction(function () use ($tenantId, $data, $operation, $request) {
            SalesProject::where('tenant_id', $tenantId)->lockForUpdate()->findOrFail($data['project_id']);
            if ($previous = $operation->replay()) {
                return response()->json($previous);
            }
            $rows = $data['allocations'];
            $sources = ProductionDelivery::where('tenant_id', $tenantId)
                ->where('sales_project_id', $data['project_id'])->where('product_id', $data['product_id'])
                ->whereNull('parent_delivery_id')->where('status', DeliveryStatus::APPROVED->value)
                ->whereIn('id', array_column($rows, 'id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            // Keep the reviewed split intact even if another operator distributed meanwhile.
            $total = '0';
            foreach ($rows as $row) {
                $source = $sources->get((int) $row['id']);
                abort_unless($source && (int) $source->associate_id === (int) $row['associate_id'], 409,
                    'Uma entrega mudou ou está indisponível. Atualize os saldos.');
                $balance = bcsub((string) $source->quantity, $this->lockedDistributionQuantity($tenantId, $source->id), 4);
                abort_if(bccomp($balance, (string) $row['balance'], 4) !== 0
                    || bccomp($balance, (string) $row['quantity'], 4) < 0, 409,
                    'Saldo alterado na entrega #'.$source->id.'. Atualize e revise a divisão.');
                $total = bcadd($total, (string) $row['quantity'], 4);
            }
            abort_unless(bccomp($total, (string) $data['quantity'], 4) === 0, 422, 'A soma diverge do total solicitado.');

            foreach ($rows as $row) {
                $entry = Request::create('/', 'POST', ['distributions' => [[
                    'customer_id' => $data['customer_id'], 'quantity' => $row['quantity'],
                ]]]);
                $entry->setUserResolver($request->getUserResolver());
                $response = $this->distribute($entry, (int) $row['id']);
                if (! $response->isSuccessful() || ! $response->getData(true)['success']) {
                $reason = $response->getStatusCode() < 500 ? $response->getData(true)['message'] : 'Falha ao registrar. Tente novamente.';
                    throw ValidationException::withMessages(['allocations' => 'Entrega #'.$row['id'].': '.$reason]);
                }
            }
            $result = ['success' => true, 'count' => count($rows), 'quantity' => $total];
            $operation->record($result);

            return response()->json($result);
        });
    }

    public function distribute(Request $request, int $deliveryId)
    {
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Sessão expirada.'], 403);
        }

        $validated = $request->validate([
            'distributions' => 'required|array|min:1|max:50',
            'distributions.*.customer_id' => 'required|integer|exists:customers,id',
            'distributions.*.quantity' => 'required|numeric|min:0.001|decimal:0,4',
            'distributions.*.consumption' => 'sometimes|array',
            'distributions.*.pre_distribution_item_id' => 'sometimes|nullable|integer|min:1',
            'distributions.*.pre_distribution_version' => 'required_with:distributions.*.pre_distribution_item_id|integer|min:1',
        ]);

        $hasSnippets = collect($validated['distributions'])->contains(fn ($row) => ! empty($row['pre_distribution_item_id']));
        $reconciliation = $hasSnippets ? app(PreDistributionReconciliationService::class) : null;
        $operationKey = $request->header('Idempotency-Key') ?: $request->input('operation_key', '');
        abort_unless(is_string($operationKey), 422, 'Chave de operação inválida.');
        if ($reconciliation && ($replay = $reconciliation->replay((int) $tenantId, $request->user(), $operationKey, $deliveryId, $validated['distributions'])) !== null) {
            return response()->json($replay);
        }
        $operation = ! $hasSnippets && $operationKey !== '' ? new DeliveryDistributionOperation(
            (int) $tenantId, $deliveryId, (int) $request->user()->id, $operationKey, $validated['distributions'],
        ) : null;
        if (($replay = $operation?->replay()) !== null) {
            return response()->json($replay);
        }

        $reception = ProductionDelivery::where('tenant_id', $tenantId)
            ->whereNull('parent_delivery_id')
            ->findOrFail($deliveryId);

        if (! $reception->sales_project_id || ! $reception->salesProject) {
            return response()->json([
                'success' => false,
                'message' => 'Esta entrega não pertence a um projeto de venda e não pode ser distribuída.',
            ], 422);
        }

        if ($reception->status !== DeliveryStatus::APPROVED) {
            return response()->json(['success' => false, 'message' => 'Somente entregas aprovadas podem ser distribuídas.'], 422);
        }

        $newTotal = collect($validated['distributions'])->reduce(
            fn (string $total, array $row) => bcadd($total, (string) $row['quantity'], 4),
            '0',
        );

        // Validate customers belong to this tenant
        $customerIds = collect($validated['distributions'])->pluck('customer_id')->unique();
        $validCount = Customer::where('tenant_id', $tenantId)->whereIn('id', $customerIds)->count();
        if ($validCount !== $customerIds->count()) {
            return response()->json(['success' => false, 'message' => 'Cliente inválido.'], 422);
        }

        $project = $reception->salesProject;
        try {
            app(ProjectDistributionCustomerService::class)->assertAllowed($project, $customerIds);
        } catch (ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            $preContext = $reconciliation?->begin((int) $tenantId, $request->user(), $operationKey, $deliveryId, $validated['distributions']);
            if (isset($preContext['replay'])) {
                DB::commit();

                return response()->json($preContext['replay']);
            }

            $reception = ProductionDelivery::where('tenant_id', $tenantId)
                ->whereNull('parent_delivery_id')
                ->lockForUpdate()
                ->findOrFail($deliveryId);
            if (($replay = $operation?->replay()) !== null) {
                DB::commit();

                return response()->json($replay);
            }
            if ($reception->status !== DeliveryStatus::APPROVED || ! $reception->sales_project_id) {
                throw ValidationException::withMessages(['distributions' => 'A entrega oficial deixou de estar aprovada. Atualize os dados antes de continuar.']);
            }
            $lockedDistributed = $this->lockedDistributionQuantity((int) $tenantId, $reception->id);
            if (bccomp(bcadd($lockedDistributed, $newTotal, 4), (string) $reception->quantity, 4) > 0) {
                throw ValidationException::withMessages([
                    'distributions' => 'Os dados desta entrega foram atualizados por outro usuario. Revise o saldo disponivel antes de continuar.',
                ]);
            }

            $pricingService = app(PricingService::class);
            $calculator = app(ProjectFinancialCalculator::class);
            $requestFulfillment = app(BuyerRequestFulfillmentService::class);
            $product = $reception->product;

            $created = [];
            $affectedOrganizations = collect();
            foreach ($validated['distributions'] as $dist) {
                $customer = Customer::where('tenant_id', $tenantId)
                    ->with('organization')
                    ->findOrFail((int) $dist['customer_id']);

                if ($project && $customer->organization && $requestFulfillment->limitIsEnabled($project, $customer->organization)) {
                    $remaining = $requestFulfillment->remainingQuantity(
                        (int) $tenantId,
                        (int) $project->id,
                        (int) $customer->organization_id,
                        (int) $reception->product_id,
                        (int) $customer->id
                    );
                    if ((float) $dist['quantity'] > $remaining + 0.00005) {
                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' => 'Esta organizacao limita a distribuicao ao solicitado. Saldo disponivel para '
                                .($customer->trade_name ?: $customer->name).': '
                                .number_format($remaining, 3, ',', '.').'.',
                        ], 422);
                    }

                }

                // 1. Resolve o preço de venda pelo motor de preços
                $priceResult = $pricingService->resolvePrice($product, $customer, $project);

                // Bloquear distribuição se o produto não tem preço configurado
                if ($priceResult['source'] === 'unpriced' || bccomp((string) $priceResult['sale_price'], '0', 4) === 0) {
                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => 'O produto "'.$product->name.'" não tem preço configurado para o cliente "'.($customer->trade_name ?: $customer->name).'". Configure a tabela de preços antes de distribuir.',
                        ...$this->distributionPricePayload($customer, $product, $priceResult),
                    ], 422);
                }

                $unitPrice = $priceResult['sale_price'];
                $qty = (string) $dist['quantity'];
                $gross = bcmul($qty, $unitPrice, 8);

                if ($project) {
                    $associate = Associate::where('tenant_id', $tenantId)->findOrFail($reception->associate_id);
                    app(AssociateProjectLimitService::class)->validateDistribution(
                        $project,
                        $associate,
                        (float) $gross
                    );
                }

                // 2. Aplica taxas pelo motor financeiro central
                $financial = $project ? $calculator->calculate($project, $gross) : [
                    'total_fee' => '0',
                    'net' => $gross,
                    'admin_fee_percentage_eff' => '0',
                ];

                $child = ProductionDelivery::create([
                    'tenant_id' => $tenantId,
                    'sales_project_id' => $reception->sales_project_id,
                    'project_demand_id' => $reception->project_demand_id,
                    'associate_id' => $reception->associate_id,
                    'product_id' => $reception->product_id,
                    'customer_id' => (int) $dist['customer_id'],
                    'parent_delivery_id' => $reception->id,
                    'delivery_date' => $reception->delivery_date,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'cost_price_used' => $priceResult['cost_price'],
                    'admin_fee_percentage' => $financial['admin_fee_percentage_eff'],
                    'admin_fee_amount' => $financial['total_fee'],
                    'net_value' => $financial['net'],
                    'price_table_id' => $priceResult['price_table_id'],
                    'price_source' => $priceResult['source'],
                    // Distributions are auto-approved: the parent was already approved
                    // and distribution = the act of validating the sale.
                    'status' => DeliveryStatus::APPROVED,
                    'quality_grade' => $reception->quality_grade,
                    'received_by' => Auth::id(),
                    'approved_by' => Auth::id(),
                    'approved_at' => now(),
                    'paid' => false,
                ]);
                $created[] = $child->id;
                if ($reconciliation) {
                    $reconciliation->attach($preContext, $dist, $child, $request->user());
                }
                if (! empty($dist['consumption'])) {
                    app(ProjectPlanningService::class)->saveConsumption($project, (int) $child->id, $dist['consumption']);
                }
                if ($customer->organization_id) {
                    $affectedOrganizations->push((int) $customer->organization_id);
                }
            }

            $result = ['success' => true, 'message' => count($created).' distribuição(ões) criada(s).',
                'delivery_id' => $reception->id, 'created_ids' => $created];
            if ($reconciliation) {
                $reconciliation->finish($preContext, $request->user(), $result);
            }
            $operation?->record($result);
            DB::commit();

            DB::afterCommit(fn () => rescue(fn () => app(NotificationService::class)->notifyDistributionCompleted($reception, count($created))));

            $affectedOrganizations->unique()->each(function (int $organizationId) use ($requestFulfillment, $tenantId, $project) {
                if ($project) {
                    DB::afterCommit(fn () => rescue(fn () => $requestFulfillment->updateProjectOrganizationStatuses((int) $tenantId, (int) $project->id, $organizationId)));
                }
            });

            return response()->json($result);
        } catch (HttpExceptionInterface $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        } catch (\Throwable $e) {
            DB::rollBack();

            if ($reconciliation) {
                Log::error('Falha na confirmação de distribuições com pré-distribuições.', [
                    'tenant_id' => $tenantId, 'delivery_id' => $deliveryId, 'operation_key' => $operationKey,
                    'exception' => get_class($e), 'code' => $e->getCode(),
                ]);

                return response()->json(['success' => false, 'message' => 'Não foi possível retornar a confirmação. Tente novamente; a chave da operação impede duplicação.'], 500);
            }

            return response()->json(['success' => false, 'message' => 'Erro: '.$e->getMessage()], 500);
        }
    }

    public function distributionPricePayload(Customer $customer, Product $product, array $pricing): array
    {
        $priceTable = $customer->priceTable;
        $canConfigure = $priceTable && $priceTable->active
            ? (int) $priceTable->tenant_id === (int) $customer->tenant_id
                && ! $priceTable->published_at
                && Auth::user()?->can('update', $priceTable)
            : Auth::user()?->can('create', PriceTable::class);

        if (in_array($pricing['scope'] ?? null, ['project', 'contract', 'default'], true)) {
            $canConfigure = false;
        }

        return [
            'code' => $pricing['source'] === 'unpriced' ? 'missing_price' : 'price_available',
            'customer_id' => $customer->id,
            'customer_name' => $customer->trade_name ?: $customer->name,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => $pricing['source'] === 'unpriced' ? null : (float) $pricing['sale_price'],
            'price_source' => $pricing['source'],
            'price_table_name' => isset($pricing['price_table_id']) ? PriceTable::where('tenant_id', $customer->tenant_id)->whereKey($pricing['price_table_id'])->value('name') : $priceTable?->name,
            'has_price_table' => (bool) ($priceTable && $priceTable->active),
            'can_configure_price' => (bool) $canConfigure,
        ];
    }

    public function lockedDistributionQuantity(int $tenantId, int $receptionId, ?int $exceptId = null): string
    {
        // Use a current read even if a reconciliation already opened a read snapshot.
        return ProductionDelivery::where('tenant_id', $tenantId)
            ->where('parent_delivery_id', $receptionId)
            ->when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('quantity')
            ->reduce(fn (string $total, mixed $quantity) => bcadd($total, (string) $quantity, 4), '0');
    }
}
