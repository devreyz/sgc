<?php

namespace App\Filament\Resources;

use App\Enums\BillingStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ProjectStatus;
use App\Enums\StockMovementReason;
use App\Exports\DeliveriesExport;
use App\Filament\Resources\ProductionDeliveryResource\Pages;
use App\Filament\Resources\ProductionDeliveryResource\RelationManagers;
use App\Filament\Traits\TenantScoped;
use App\Models\AssociateReceipt;
use App\Models\Product;
use App\Models\ProductionDelivery;
use App\Models\ProjectDemand;
use App\Models\SalesProject;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\DeletedDistributionService;
use App\Services\DistributionBillingService;
use App\Services\PricingService;
use App\Services\StockService;
use App\Services\TemplatedPdfService;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class ProductionDeliveryResource extends Resource
{
    use TenantScoped;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    protected static ?string $model = ProductionDelivery::class;

    protected static ?string $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationGroup = 'Projetos de Venda';

    protected static ?string $modelLabel = 'Entrega de Produção';

    protected static ?string $pluralModelLabel = 'Entregas de Produção';

    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                // Aviso de bloqueio pós-faturamento
                Forms\Components\Placeholder::make('billing_locked_notice')
                    ->label('')
                    ->content(fn (?Model $record) => $record && $record->billing_status !== BillingStatus::UNBILLED
                        ? new HtmlString(
                            '<div style="background:rgba(245,158,11,.1);border:1px solid #f59e0b;border-radius:8px;padding:.75rem 1rem;color:#92400e;font-size:.875rem;">'
                            .'🔒 <strong>Distribuição faturada</strong> — Os campos financeiros e de quantidade estão bloqueados para edição. '
                            .'Status: <strong>'.$record->billing_status->getLabel().'</strong>'
                            .'</div>'
                        )
                        : '')
                    ->visible(fn (string $operation, ?Model $record) => $operation === 'edit' && $record?->billing_status !== BillingStatus::UNBILLED),

                Forms\Components\Section::make('Tipo de Entrega')
                    ->schema([
                        Forms\Components\Hidden::make('is_standalone')
                            ->default(false)
                            ->dehydrated(false),

                        Forms\Components\Toggle::make('from_stock')
                            ->label('Usar do Estoque Interno')
                            ->default(false)
                            ->reactive()
                            ->afterStateUpdated(function ($state, callable $set) {
                                if ($state) {
                                    $set('is_standalone', false);
                                }
                            })
                            ->helperText('Ative para consumir do estoque existente para um projeto (gera saída de estoque)')
                            ->visible(true),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Projeto e Demanda')
                    ->schema([
                        Forms\Components\Select::make('sales_project_id')
                            ->label('Projeto de Venda')
                            ->relationship('salesProject', 'title', function ($query) {
                                return $query->where('tenant_id', session('tenant_id'))
                                    ->whereIn('status', [
                                        ProjectStatus::DRAFT,
                                        ProjectStatus::ACTIVE,
                                        ProjectStatus::AWAITING_DELIVERY,
                                    ]);
                            })
                            ->searchable()
                            ->reactive()
                            ->afterStateUpdated(function (callable $set) {
                                $set('project_demand_id', null);
                                $set('product_id', null);
                                $set('unit_price', null);
                            })
                            ->required()
                            ->helperText('Selecione o projeto ativo'),

                        Forms\Components\Select::make('project_demand_id')
                            ->label('Demanda / Produto')
                            ->options(function (callable $get) {
                                $projectId = $get('sales_project_id');
                                if (! $projectId) {
                                    return [];
                                }

                                return ProjectDemand::where('sales_project_id', $projectId)
                                    ->with('product')
                                    ->get()
                                    ->mapWithKeys(fn ($d) => [
                                        $d->id => $d->product->name.
                                                  ' (Saldo da meta: '.number_format($d->remaining_quantity, 2, ',', '.').
                                                  ' '.$d->product->unit.')',
                                    ]);
                            })
                            ->searchable()
                            ->reactive()
                            ->afterStateUpdated(function ($state, callable $set) {
                                if (! $state) {
                                    return;
                                }
                                $demand = ProjectDemand::with('product')->find($state);
                                if (! $demand) {
                                    return;
                                }

                                $set('product_id', $demand->product_id);
                                $set('unit_price', 0);
                            })
                            ->required(function (callable $get) {
                                if ($get('is_standalone')) {
                                    return false;
                                }
                                $projectId = $get('sales_project_id');
                                if (! $projectId) {
                                    return false;
                                }
                                $project = SalesProject::find($projectId);

                                return ! ($project?->allow_any_product ?? false);
                            })
                            ->visible(function (callable $get) {
                                if ($get('is_standalone')) {
                                    return false;
                                }
                                $projectId = $get('sales_project_id');
                                if (! $projectId) {
                                    return true;
                                }
                                $project = SalesProject::find($projectId);

                                return ! ($project?->allow_any_product ?? false);
                            })
                            ->helperText('Produto com preço e quantidade restante'),

                        // Seletor de produto para projetos livres (allow_any_product)
                        Forms\Components\Select::make('product_id')
                            ->label('Produto (Projeto Livre)')
                            ->options(fn () => Product::active()
                                ->where('tenant_id', session('tenant_id'))
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->reactive()
                            ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                if ($state) {
                                    $product = Product::find($state);
                                    $projectId = $get('sales_project_id');
                                    $project = $projectId ? SalesProject::find($projectId) : null;
                                    $customer = $project?->customer;

                                    $pricing = app(PricingService::class)->resolvePrice(
                                        $product,
                                        $customer,
                                        $project
                                    );

                                    $set('unit_price', $pricing['sale_price']);
                                }
                            })
                            ->required(function (callable $get) {
                                if ($get('is_standalone') || $get('from_stock')) {
                                    return false;
                                }
                                $projectId = $get('sales_project_id');
                                if (! $projectId) {
                                    return false;
                                }
                                $project = SalesProject::find($projectId);

                                return $project?->allow_any_product ?? false;
                            })
                            ->visible(function (callable $get) {
                                if ($get('is_standalone')) {
                                    return false;
                                }
                                $projectId = $get('sales_project_id');
                                if (! $projectId) {
                                    return false;
                                }
                                $project = SalesProject::find($projectId);

                                return $project?->allow_any_product ?? false;
                            })
                            ->helperText('Produto entregue (projeto aceita qualquer produto)'),

                        Forms\Components\Hidden::make('product_id'),
                    ])
                    ->visible(fn (callable $get) => ! $get('is_standalone')),

                Forms\Components\Section::make('Produto')
                    ->heading(function (callable $get) {
                        if ($get('is_standalone')) {
                            return 'Produto (Entrega Avulsa)';
                        }

                        return 'Produto (Projeto Livre — sem demanda específica)';
                    })
                    ->schema([
                        Forms\Components\Select::make('product_id')
                            ->label('Produto')
                            ->options(fn () => Product::active()
                                ->where('tenant_id', session('tenant_id'))
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, callable $set) {
                                if ($state) {
                                    $product = Product::find($state);
                                    $pricing = app(PricingService::class)->resolvePrice($product);
                                    $set('unit_price', $pricing['sale_price']);
                                }
                            })
                            ->helperText('Selecione o produto')
                            ->visible(fn (callable $get) => (bool) $get('is_standalone')),

                        Forms\Components\TextInput::make('admin_fee_percentage')
                            ->label('Taxa Administrativa (%)')
                            ->numeric()
                            ->suffix('%')
                            ->default(0)
                            ->minValue(0)
                            ->maxValue(100)
                            ->reactive()
                            ->helperText('Percentual descontado do associado (0 = sem taxa)')
                            ->visible(fn (callable $get) => (bool) $get('is_standalone')),
                    ])
                    ->columns(2)
                    ->visible(function (callable $get) {
                        if ((bool) $get('is_standalone')) {
                            return true;
                        }
                        if ((bool) $get('from_stock')) {
                            return false;
                        }
                        $projectId = $get('sales_project_id');
                        if (! $projectId) {
                            return false;
                        }
                        $project = SalesProject::find($projectId);

                        return $project?->allow_any_product ?? false;
                    }),

                Forms\Components\Section::make('Dados da Entrega')
                    ->schema([
                        Forms\Components\Select::make('associate_id')
                            ->label('Associado Produtor')
                            ->relationship('associate', 'id')
                            ->getOptionLabelFromRecordUsing(fn ($record) => optional($record->user)->name ?? $record->property_name ?? "#{$record->id}")
                            ->searchable()
                            ->required(fn (callable $get) => ! $get('from_stock'))
                            ->disabled(fn (?Model $record) => $record && $record->billing_status !== BillingStatus::UNBILLED)
                            ->dehydrated(true)
                            ->helperText(fn (callable $get) => $get('from_stock')
                                ? 'Opcional ao usar do estoque interno'
                                : 'Quem está fazendo a entrega'),

                        Forms\Components\DatePicker::make('delivery_date')
                            ->label('Data da Entrega')
                            ->required()
                            ->default(now())
                            ->maxDate(now())
                            ->disabled(fn (?Model $record) => $record && $record->billing_status !== BillingStatus::UNBILLED)
                            ->dehydrated(true),

                        Forms\Components\TextInput::make('quantity')
                            ->label('Quantidade')
                            ->numeric()
                            ->required()
                            ->minValue(0.01)
                            ->disabled(fn (?Model $record) => $record && $record->billing_status !== BillingStatus::UNBILLED)
                            ->dehydrated(true)
                            ->reactive()
                            ->hint(function (callable $get) {
                                $productId = $get('product_id');
                                if (! $productId) {
                                    return 'Estoque atual: —';
                                }

                                $product = Product::find($productId);
                                if (! $product) {
                                    return 'Estoque atual: —';
                                }

                                return 'Estoque atual: '.number_format($product->current_stock ?? 0, 3, ',', '.').' kg';
                            })
                            ->hintIcon(fn (callable $get) => $get('from_stock') ? 'heroicon-o-archive-box' : null)
                            ->hintColor(fn (callable $get) => $get('from_stock') ? 'info' : null)
                            ->helperText('Quantidade entregue'),

                        Forms\Components\TextInput::make('unit_price')
                            ->label('Preço Unitário')
                            ->numeric()
                            ->prefix('R$')
                            ->disabled(function (callable $get, ?Model $record) {
                                // Bloquear se já faturado/pago
                                if ($record && $record->billing_status !== BillingStatus::UNBILLED) {
                                    return true;
                                }
                                if ($get('is_standalone') || $get('from_stock')) {
                                    return false;
                                }
                                $projectId = $get('sales_project_id');
                                if (! $projectId) {
                                    return true;
                                }
                                $project = SalesProject::find($projectId);

                                return ! ($project?->allow_any_product ?? false);
                            })
                            ->dehydrated(true)
                            ->helperText(function (callable $get) {
                                if ($get('is_standalone') || $get('from_stock')) {
                                    return 'Preço definido manualmente';
                                }
                                $projectId = $get('sales_project_id');
                                if (! $projectId) {
                                    return 'Preço definido na demanda';
                                }
                                $project = SalesProject::find($projectId);

                                return $project?->allow_any_product
                                    ? 'Preço definido manualmente (projeto livre)'
                                    : 'Preço definido na demanda';
                            }),

                        Forms\Components\Select::make('quality_grade')
                            ->label('Classificação de Qualidade')
                            ->options([
                                'A' => 'A - Excelente',
                                'B' => 'B - Boa',
                                'C' => 'C - Aceitável',
                            ])
                            ->required()
                            ->default('A'),

                        Forms\Components\Textarea::make('quality_notes')
                            ->label('Observações de Qualidade')
                            ->rows(2)
                            ->placeholder('Detalhes sobre a qualidade, defeitos encontrados, etc.')
                            ->nullable(),

                        Forms\Components\Select::make('status')
                            ->label('Status')
                            ->options(DeliveryStatus::class)
                            ->default(DeliveryStatus::PENDING)
                            ->required()
                            ->disabled()
                            ->dehydrated(fn (string $context): bool => $context === 'create')
                            ->helperText('Status só pode ser alterado pelas ações Aprovar / Rejeitar'),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Valores Calculados')
                    ->schema([
                        Forms\Components\Placeholder::make('preview_values')
                            ->label('')
                            ->content(function (callable $get) {
                                $qty = floatval($get('quantity') ?? 0);
                                $price = floatval($get('unit_price') ?? 0);
                                $isStandalone = (bool) $get('is_standalone');
                                $fromStock = (bool) $get('from_stock');
                                $projectId = $get('sales_project_id');
                                $productId = $get('product_id');

                                $gross = $qty * $price;
                                $adminRate = 0;
                                $adminFee = 0;

                                if ($isStandalone) {
                                    $adminRate = floatval($get('admin_fee_percentage') ?? 0);
                                    $adminFee = $gross * ($adminRate / 100);
                                } elseif (! $fromStock && $projectId) {
                                    $project = SalesProject::find($projectId);
                                    $adminRate = $project?->admin_fee_percentage ?? 10;
                                    $adminFee = $gross * ($adminRate / 100);
                                }

                                $net = $gross - $adminFee;

                                // Calcular custo unitário (repasse)
                                if ($adminRate > 0) {
                                    $costUnit = round($price - ($price * ($adminRate / 100)), 2);
                                } else {
                                    $product = $productId ? Product::find($productId) : null;
                                    $costUnit = $product?->cost_price ?? $price;
                                }

                                return new HtmlString(
                                    '<div class="grid grid-cols-4 gap-4 text-sm">'.
                                    '<div class="p-3 bg-gray-100 rounded-lg dark:bg-gray-800">'.
                                    '<div class="text-gray-500 dark:text-gray-400">Valor Bruto</div>'.
                                    '<div class="text-lg font-bold">R$ '.number_format($gross, 2, ',', '.').'</div>'.
                                    '</div>'.
                                    '<div class="p-3 bg-red-50 rounded-lg dark:bg-red-900/20">'.
                                    '<div class="text-gray-500 dark:text-gray-400">Taxa Admin ('.$adminRate.'%)</div>'.
                                    '<div class="text-lg font-bold text-red-600 dark:text-red-400">- R$ '.number_format($adminFee, 2, ',', '.').'</div>'.
                                    '</div>'.
                                    '<div class="p-3 bg-green-50 rounded-lg dark:bg-green-900/20">'.
                                    '<div class="text-gray-500 dark:text-gray-400">Valor Líquido (Produtor)</div>'.
                                    '<div class="text-lg font-bold text-green-600 dark:text-green-400">R$ '.number_format($net, 2, ',', '.').'</div>'.
                                    '</div>'.
                                    '<div class="p-3 bg-blue-50 rounded-lg dark:bg-blue-900/20">'.
                                    '<div class="text-gray-500 dark:text-gray-400">Repasse/Un</div>'.
                                    '<div class="text-lg font-bold text-blue-600 dark:text-blue-400">R$ '.number_format($costUnit, 2, ',', '.').'</div>'.
                                    '</div>'.
                                    '</div>'
                                );
                            })
                            ->reactive()
                            ->columnSpanFull(),
                    ])
                    ->collapsed(false),

                Forms\Components\Section::make('Observações')
                    ->schema([
                        Forms\Components\Textarea::make('notes')
                            ->label('Observações')
                            ->rows(2)
                            ->placeholder('Observações sobre a entrega (opcional)')
                            ->columnSpanFull(),
                    ])
                    ->collapsed(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('delivery_date', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('delivery_date')
                    ->label('Data')
                    ->date('d/m/Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('salesProject.title')
                    ->label('Projeto')
                    ->searchable()
                    ->limit(20)
                    ->placeholder('Projeto não identificado')
                    ->tooltip(fn ($record) => $record->salesProject?->title ?? 'Registro legado sem projeto'),

                Tables\Columns\TextColumn::make('associate.display_name')
                    ->label('Produtor')
                    ->searchable(query: static function (Builder $query, string $search): Builder {
                        $tenantId = (int) session('tenant_id');

                        return $query->whereHas('associate', static function (Builder $associateQuery) use ($tenantId, $search): void {
                            $associateQuery->where('tenant_id', $tenantId)
                                ->where(function (Builder $names) use ($tenantId, $search): void {
                                    $names->whereIn('user_id', TenantUser::query()
                                        ->where('tenant_id', $tenantId)
                                        ->where('tenant_name', 'like', '%'.$search.'%')
                                        ->select('user_id'))
                                        ->orWhere(fn (Builder $fallback) => $fallback->whereNull('user_id')
                                            ->where('nickname', 'like', '%'.$search.'%'));
                                });
                        });
                    }),

                Tables\Columns\TextColumn::make('product.name')
                    ->label('Produto')
                    ->searchable(),

                Tables\Columns\TextColumn::make('quantity')
                    ->label('Qtd')
                    ->formatStateUsing(fn ($state, $record): string => number_format($state, 2, ',', '.').' '.($record->product->unit ?? '')
                    )
                    ->alignCenter(),

                Tables\Columns\TextColumn::make('unit_price')
                    ->label('Preço/Un')
                    ->money('BRL')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('cost_price_used')
                    ->label('Repasse/Un')
                    ->money('BRL')
                    ->color('info')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('gross_value')
                    ->label('Bruto')
                    ->money('BRL')
                    ->sortable(),

                Tables\Columns\TextColumn::make('admin_fee_amount')
                    ->label('Taxa Admin')
                    ->money('BRL')
                    ->color('danger')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('net_value')
                    ->label('Líquido')
                    ->money('BRL')
                    ->color('success')
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('quality_grade')
                    ->label('Qual.')
                    ->badge()
                    ->colors([
                        'success' => 'A',
                        'warning' => 'B',
                        'danger' => 'C',
                    ])
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (DeliveryStatus $state): string => $state->getLabel())
                    ->color(fn (DeliveryStatus $state): string => $state->getColor()),

                Tables\Columns\TextColumn::make('billing_status')
                    ->label('Faturamento')
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state instanceof BillingStatus ? $state->getLabel() : '—')
                    ->color(fn ($state) => $state instanceof BillingStatus ? $state->getColor() : 'gray')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('customer.trade_name')
                    ->label('Cliente (Dist.)')
                    ->getStateUsing(fn ($record) => optional($record->customer)->trade_name ?? optional($record->customer)->name)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\IconColumn::make('paid')
                    ->label('Pago')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-badge')
                    ->falseIcon('heroicon-o-clock')
                    ->trueColor('success')
                    ->falseColor('gray')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('paid_date')
                    ->label('Data Pagamento')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('deleted_at')
                    ->label('Removida em')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('sales_project_id')
                    ->label('Projeto')
                    ->relationship('salesProject', 'title')
                    ->searchable(),

                Tables\Filters\SelectFilter::make('associate_id')
                    ->label('Produtor')
                    ->relationship('associate.user', 'name')
                    ->searchable(),

                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options(DeliveryStatus::class),

                Tables\Filters\Filter::make('delivery_date')
                    ->form([
                        Forms\Components\DatePicker::make('from')
                            ->label('De'),
                        Forms\Components\DatePicker::make('until')
                            ->label('Até'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'],
                                fn (Builder $query, $date): Builder => $query->whereDate('delivery_date', '>=', $date),
                            )
                            ->when(
                                $data['until'],
                                fn (Builder $query, $date): Builder => $query->whereDate('delivery_date', '<=', $date),
                            );
                    }),

                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')
                    ->label('Aprovar')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Aprovar Entrega')
                    ->modalDescription('Ao aprovar, o estoque será atualizado. O faturamento ocorre em etapa separada, via Distribuições.')
                    ->action(function ($record) {
                        try {
                            DB::transaction(function () use ($record) {
                                // 1. Registrar movimentação de estoque
                                $stockService = app(StockService::class);
                                if ($record->from_stock) {
                                    // Consumo do estoque interno para o projeto (SAÍDA)
                                    $movement = $stockService->exit(
                                        $record->product,
                                        (float) $record->quantity,
                                        StockMovementReason::ENTREGA,
                                        $record,
                                        ['notes' => "Consumo do estoque para projeto #{$record->id}"],
                                    );
                                } elseif ($record->sales_project_id) {
                                    // Recebimento de produção vinculado a projeto (ENTRADA)
                                    $movement = $stockService->entry(
                                        $record->product,
                                        (float) $record->quantity,
                                        StockMovementReason::PRODUCAO,
                                        $record,
                                        ['notes' => "Entrega de produção aprovada #{$record->id}"],
                                    );
                                } else {
                                    // Recebimento avulso sem projeto (ENTRADA)
                                    $movement = $stockService->entry(
                                        $record->product,
                                        (float) $record->quantity,
                                        StockMovementReason::RECEBIMENTO,
                                        $record,
                                        ['notes' => "Recebimento avulso aprovado #{$record->id}"],
                                    );
                                }

                                // 2. Atualizar entrega.
                                // O observer atualiza a demanda; crédito financeiro ocorre no faturamento explícito.
                                $record->update([
                                    'status' => DeliveryStatus::APPROVED,
                                    'approved_by' => Auth::id(),
                                    'approved_at' => now(),
                                    'stock_movement_id' => $movement->id,
                                ]);

                                // 3. Atualizar saldo da demanda do projeto (se vinculado)
                                if ($record->projectDemand) {
                                    $record->projectDemand->updateDeliveredQuantity();
                                }
                            });

                            Notification::make()
                                ->title('Entrega aprovada! Estoque atualizado. Faturamento pendente na aba Distribuições.')
                                ->success()
                                ->send();
                        } catch (\Exception $e) {
                            Notification::make()->title('Erro ao aprovar: '.$e->getMessage())->danger()->send();
                        }
                    })
                    ->visible(fn ($record): bool => $record->status === DeliveryStatus::PENDING && is_null($record->parent_delivery_id)),

                Tables\Actions\Action::make('reject')
                    ->label('Rejeitar')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->form([
                        Forms\Components\Textarea::make('rejection_reason')
                            ->label('Motivo da Rejeição')
                            ->required(),
                    ])
                    ->action(fn ($record, array $data) => $record->update([
                        'status' => DeliveryStatus::REJECTED,
                        'notes' => ($record->notes ? $record->notes."\n\n" : '').
                                  'REJEITADO: '.$data['rejection_reason'],
                    ]))
                    ->visible(fn ($record): bool => $record->status === DeliveryStatus::PENDING && is_null($record->parent_delivery_id)),

                Tables\Actions\Action::make('pay_single')
                    ->label('Pagar')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Confirmar Pagamento')
                    ->form([
                        Forms\Components\DatePicker::make('paid_date')
                            ->label('Data do Pagamento')
                            ->required()
                            ->default(today())
                            ->displayFormat('d/m/Y'),
                    ])
                    ->action(fn ($record, array $data) => $record->update([
                        'paid' => true,
                        'paid_date' => $data['paid_date'],
                        'billing_status' => BillingStatus::PAID,
                    ]))
                    ->visible(fn ($record): bool => false), // Pagamentos centralizados no Projeto de Venda

                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make()
                    ->visible(fn ($record): bool => $record->status === DeliveryStatus::PENDING),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn ($record): bool => $record->status === DeliveryStatus::PENDING
                        && is_null($record->parent_delivery_id)),

                Tables\Actions\Action::make('restoreSafeDistribution')
                    ->label('Restaurar distribuição')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('warning')
                    ->visible(fn (ProductionDelivery $record): bool => $record->trashed()
                        && $record->parent_delivery_id !== null
                        && (auth()->user()?->can('restore', $record) ?? false))
                    ->requiresConfirmation()
                    ->modalHeading('Restaurar distribuição do histórico?')
                    ->modalDescription(fn (ProductionDelivery $record): string => app(DeletedDistributionService::class)
                        ->restorationStatus($record)['reason'].' Os limites serão validados novamente no momento da confirmação.')
                    ->modalSubmitActionLabel('Validar e restaurar')
                    ->action(function (ProductionDelivery $record): void {
                        $actor = Auth::user();
                        if (! $actor || ! $actor->can('restore', $record)) {
                            Notification::make()->danger()->title('Ação não autorizada')->send();

                            return;
                        }

                        try {
                            app(DeletedDistributionService::class)->restore($record, $actor);
                            Notification::make()->success()
                                ->title('Distribuição restaurada')
                                ->body('Quantidade física, destinatário e limites financeiros foram revalidados.')
                                ->send();
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Restauração bloqueada')
                                ->body(collect($exception->errors())->flatten()->first())->persistent()->send();
                        }
                    }),

                Tables\Actions\Action::make('forceDeleteSafeDistribution')
                    ->label('Excluir definitivamente')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (ProductionDelivery $record): bool => $record->trashed() && $record->parent_delivery_id !== null)
                    ->tooltip('Verificar se a exclusão permanente é permitida')
                    ->requiresConfirmation()
                    ->modalHeading('Excluir distribuição permanentemente?')
                    ->modalDescription(fn (ProductionDelivery $record): string => app(DeletedDistributionService::class)
                        ->permanentDeletionStatus($record)['reason'].' Esta ação não pode ser desfeita.')
                    ->modalSubmitActionLabel('Excluir definitivamente')
                    ->action(function (ProductionDelivery $record): void {
                        $actor = Auth::user();
                        if (! $actor) {
                            Notification::make()->danger()->title('Sessão expirada')->send();

                            return;
                        }

                        try {
                            app(DeletedDistributionService::class)->forceDelete($record, $actor);
                            Notification::make()->success()->title('Distribuição excluída definitivamente')->send();
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Exclusão bloqueada')
                                ->body(collect($exception->errors())->flatten()->first())->persistent()->send();
                        }
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('approve_selected')
                        ->label('Aprovar Selecionados')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function ($records) {
                            $successCount = 0;
                            foreach ($records as $record) {
                                // Aprovar apenas recepções pendentes (não distribuições)
                                if ($record->status !== DeliveryStatus::PENDING) {
                                    continue;
                                }
                                if (! is_null($record->parent_delivery_id)) {
                                    continue;
                                }
                                try {
                                    DB::transaction(function () use ($record) {
                                        $stockService = app(StockService::class);
                                        if ($record->from_stock) {
                                            $movement = $stockService->exit($record->product, (float) $record->quantity, StockMovementReason::ENTREGA, $record, ['notes' => "Consumo do estoque para projeto #{$record->id} (bulk)"]);
                                        } elseif ($record->sales_project_id) {
                                            $movement = $stockService->entry($record->product, (float) $record->quantity, StockMovementReason::PRODUCAO, $record, ['notes' => "Entrega aprovada #{$record->id} (bulk)"]);
                                        } else {
                                            $movement = $stockService->entry($record->product, (float) $record->quantity, StockMovementReason::RECEBIMENTO, $record, ['notes' => "Recebimento avulso aprovado #{$record->id} (bulk)"]);
                                        }

                                        // O observer apenas atualiza a demanda; crédito financeiro ocorre no faturamento.
                                        $record->update([
                                            'status' => DeliveryStatus::APPROVED,
                                            'approved_by' => Auth::id(),
                                            'approved_at' => now(),
                                            'stock_movement_id' => $movement->id,
                                        ]);

                                        if ($record->projectDemand) {
                                            $record->projectDemand->updateDeliveredQuantity();
                                        }
                                    });
                                    $successCount++;
                                } catch (\Exception $e) {
                                    continue;
                                }
                            }
                            Notification::make()->title("{$successCount} entregas aprovadas com sucesso.")->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    Tables\Actions\BulkAction::make('pay_associates')
                        ->label('Pagar Associados')
                        ->icon('heroicon-o-banknotes')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Confirmar Pagamento')
                        ->modalDescription(fn ($records) => 'Marcar como pagas '.$records->whereNotNull('parent_delivery_id')->where('billing_status', BillingStatus::BILLED->value)->count().' distribuição(ões) faturadas. Total líquido: R$ '.number_format($records->whereNotNull('parent_delivery_id')->where('billing_status', BillingStatus::BILLED->value)->sum('net_value'), 2, ',', '.'))
                        ->form([
                            Forms\Components\DatePicker::make('paid_date')
                                ->label('Data do Pagamento')
                                ->required()
                                ->default(today())
                                ->displayFormat('d/m/Y'),
                            Forms\Components\Textarea::make('notes')
                                ->label('Observação (opcional)')
                                ->rows(2),
                        ])
                        ->action(function ($records, array $data) {
                            // Filtrar apenas distribuições faturadas (BILLED) elegíveis
                            $eligible = $records->filter(fn ($r) => ! is_null($r->parent_delivery_id)
                                && $r->status === DeliveryStatus::APPROVED
                                && $r->billing_status === BillingStatus::BILLED
                            );

                            if ($eligible->isEmpty()) {
                                Notification::make()
                                    ->title('Nenhuma distribuição elegível selecionada')
                                    ->body('Selecione distribuições aprovadas e faturadas (status: Faturado).')
                                    ->warning()
                                    ->send();

                                return;
                            }

                            $paidCount = 0;
                            $total = 0;
                            $tenantId = session('tenant_id');
                            DB::transaction(function () use ($eligible, $data, $tenantId, &$paidCount, &$total) {
                                // Agrupar por associado + projeto para criar um recibo por grupo
                                $grouped = $eligible->groupBy(fn ($r) => $r->associate_id.'_'.($r->sales_project_id ?? 0));

                                foreach ($grouped as $groupKey => $groupRecords) {
                                    $first = $groupRecords->first();
                                    $associateId = $first->associate_id;
                                    $projectId = $first->sales_project_id;
                                    $deliveryIds = $groupRecords->pluck('id')->toArray();
                                    $project = SalesProject::query()
                                        ->where('tenant_id', $tenantId)
                                        ->findOrFail($projectId);

                                    // Criar comprovante de pagamento
                                    AssociateReceipt::create([
                                        'tenant_id' => $tenantId,
                                        'sales_project_id' => $projectId,
                                        'associate_id' => $associateId,
                                        ...AssociateReceipt::numberingFor($project, $data['paid_date']),
                                        'issued_at' => $data['paid_date'],
                                        'from_date' => $groupRecords->min('delivery_date'),
                                        'to_date' => $groupRecords->max('delivery_date'),
                                        'notes' => $data['notes'] ?? null,
                                        'delivery_ids' => $deliveryIds,
                                    ]);

                                    // Marcar cada distribuição como PAID
                                    foreach ($groupRecords as $record) {
                                        $record->update([
                                            'paid' => true,
                                            'paid_date' => $data['paid_date'],
                                            'billing_status' => BillingStatus::PAID,
                                            'notes' => $data['notes']
                                                ? ($record->notes ? $record->notes."\n" : '').'PAGO: '.$data['notes']
                                                : $record->notes,
                                        ]);
                                        $paidCount++;
                                        $total += (float) $record->net_value;
                                    }
                                }
                            });

                            Notification::make()
                                ->title("{$paidCount} distribuição(ões) marcada(s) como pagas. Total: R$ ".number_format($total, 2, ',', '.'))
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\RestoreBulkAction::make(),

                    Tables\Actions\BulkAction::make('bill_distributions')
                        ->label('Faturar Selecionadas')
                        ->icon('heroicon-o-banknotes')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Confirmar Faturamento')
                        ->modalDescription(fn ($records) => 'Faturar '.$records->whereNotNull('parent_delivery_id')->where('billing_status', 'unbilled')->where('status', 'approved')->count().' distribuição(ões) aprovadas e não faturadas.')
                        ->form([
                            Forms\Components\DatePicker::make('billing_date')
                                ->label('Data do Faturamento')
                                ->required()
                                ->default(today())
                                ->displayFormat('d/m/Y'),
                            Forms\Components\TextInput::make('reference')
                                ->label('Referência (opcional)'),
                            Forms\Components\Textarea::make('notes')
                                ->label('Observações')
                                ->rows(2),
                        ])
                        ->action(function ($records, array $data) {
                            $ids = $records
                                ->whereNotNull('parent_delivery_id')
                                ->where('status', DeliveryStatus::APPROVED)
                                ->where('billing_status', BillingStatus::UNBILLED)
                                ->pluck('id')
                                ->toArray();

                            if (empty($ids)) {
                                Notification::make()
                                    ->title('Nenhuma distribuição elegível selecionada')
                                    ->body('Selecione distribuições aprovadas e não faturadas.')
                                    ->warning()
                                    ->send();

                                return;
                            }

                            try {
                                $service = app(DistributionBillingService::class);
                                $service->billDistributions($ids, [
                                    'billing_date' => $data['billing_date'],
                                    'reference' => $data['reference'] ?? null,
                                    'notes' => $data['notes'] ?? null,
                                ]);

                                Notification::make()
                                    ->title(count($ids).' distribuição(ões) faturadas com sucesso.')
                                    ->success()
                                    ->send();
                            } catch (\Throwable $e) {
                                Notification::make()
                                    ->title('Erro ao faturar')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->headerActions([
                Tables\Actions\Action::make('export_pdf')
                    ->label('Exportar PDF')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('danger')
                    ->form([
                        Forms\Components\CheckboxList::make('columns')
                            ->label('Colunas para Exportar')
                            ->options([
                                'delivery_date' => 'Data da Entrega',
                                'project' => 'Projeto',
                                'associate' => 'Produtor',
                                'product' => 'Produto',
                                'quantity' => 'Quantidade',
                                'unit_price' => 'Preço Unitário',
                                'gross_value' => 'Valor Bruto',
                                'admin_fee' => 'Taxa Admin',
                                'net_value' => 'Valor Líquido',
                                'quality' => 'Qualidade',
                                'status' => 'Status',
                            ])
                            ->default(['delivery_date', 'associate', 'product', 'quantity', 'gross_value', 'admin_fee', 'net_value', 'status'])
                            ->columns(3),

                        Forms\Components\Select::make('status_filter')
                            ->label('Filtrar por Status')
                            ->options([
                                'all' => 'Todos',
                                'pending' => 'Pendentes',
                                'approved' => 'Aprovados',
                            ])
                            ->default('all'),
                    ])
                    ->action(function (array $data) {
                        // Query distributions only: financial truth is on child records
                        $query = ProductionDelivery::with(['salesProject', 'associate.user', 'product', 'customer'])
                            ->whereNotNull('parent_delivery_id')
                            ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value]);

                        if ($data['status_filter'] !== 'all') {
                            $query->where('status', $data['status_filter']);
                        }

                        $deliveries = $query->orderBy('delivery_date', 'desc')->get();

                        $tenantId = session('tenant_id');
                        $tenant = $tenantId ? Tenant::find($tenantId) : null;

                        $svc = app(TemplatedPdfService::class);
                        $pdf = $svc->generateSystemPdf('pdf.deliveries-report-v2', [
                            'tenant' => $tenant,
                            'deliveries' => $deliveries,
                            'columns' => $data['columns'],
                            'title' => 'Relatório de Entregas',
                            'generated_at' => now()->format('d/m/Y H:i'),
                            'totals' => [
                                'gross' => $deliveries->sum('gross_value'),
                                'admin_fee' => $deliveries->sum('admin_fee_amount'),
                                'net' => $deliveries->sum('net_value'),
                                'quantity' => $deliveries->sum('quantity'),
                            ],
                        ], array_merge(
                            $svc->systemPdfOptions('pdf.deliveries-report-v2', 'Relatório de Entregas'),
                            ['paper' => 'a4', 'orientation' => 'landscape']
                        ));

                        return Response::streamDownload(function () use ($pdf) {
                            echo $pdf->output();
                        }, 'entregas-'.now()->format('Y-m-d').'.pdf', ['Content-Type' => 'application/pdf']);
                    }),

                Tables\Actions\Action::make('export_excel')
                    ->label('Exportar Excel')
                    ->icon('heroicon-o-table-cells')
                    ->color('success')
                    ->form([
                        Forms\Components\CheckboxList::make('columns')
                            ->label('Colunas para Exportar')
                            ->options([
                                'delivery_date' => 'Data da Entrega',
                                'project' => 'Projeto',
                                'associate' => 'Produtor',
                                'product' => 'Produto',
                                'quantity' => 'Quantidade',
                                'unit_price' => 'Preço Unitário',
                                'gross_value' => 'Valor Bruto',
                                'admin_fee' => 'Taxa Admin',
                                'net_value' => 'Valor Líquido',
                                'quality' => 'Qualidade',
                                'status' => 'Status',
                            ])
                            ->default(['delivery_date', 'associate', 'product', 'quantity', 'gross_value', 'admin_fee', 'net_value', 'status'])
                            ->columns(3),
                    ])
                    ->action(function (array $data) {
                        return Excel::download(
                            new DeliveriesExport($data['columns']),
                            'entregas-'.now()->format('Y-m-d').'.xlsx'
                        );
                    }),

                Tables\Actions\Action::make('standalone_by_associate')
                    ->label('Avulsas por Associado')
                    ->icon('heroicon-o-user-group')
                    ->color('info')
                    ->visible(false)
                    ->form([
                        Forms\Components\DatePicker::make('date_from')
                            ->label('Data Início')
                            ->displayFormat('d/m/Y'),
                        Forms\Components\DatePicker::make('date_to')
                            ->label('Data Fim')
                            ->displayFormat('d/m/Y')
                            ->default(now()),
                    ])
                    ->action(function (array $data) {
                        $tenantId = session('tenant_id');
                        $tenant = $tenantId ? Tenant::find($tenantId) : null;

                        $query = ProductionDelivery::where('tenant_id', $tenantId)
                            ->whereNull('sales_project_id')
                            ->whereNotNull('parent_delivery_id')
                            ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
                            ->with(['associate.user', 'product', 'customer']);

                        if (! empty($data['date_from'])) {
                            $query->whereDate('delivery_date', '>=', $data['date_from']);
                        }
                        if (! empty($data['date_to'])) {
                            $query->whereDate('delivery_date', '<=', $data['date_to']);
                        }

                        $deliveries = $query->orderBy('delivery_date')->get();

                        $grouped = $deliveries->groupBy('associate_id');
                        $groups = [];
                        foreach ($grouped as $associateId => $items) {
                            $assoc = $items->first()->associate;
                            $rows = $items->map(fn ($d) => [
                                'delivery_date' => $d->delivery_date?->format('d/m/Y') ?? '—',
                                'project' => 'Avulsa',
                                'associate' => $assoc?->display_name ?? '—',
                                'product' => $d->product?->name ?? '—',
                                'unit' => $d->product?->unit ?? 'un',
                                'quantity' => (float) $d->quantity,
                                'unit_price' => (float) $d->unit_price,
                                'gross_value' => (float) $d->gross_value,
                                'admin_fee' => (float) ($d->admin_fee_amount ?? 0),
                                'net_value' => (float) ($d->net_value ?? 0),
                                'status' => $d->status->getLabel(),
                                'status_value' => $d->status->value,
                                'quality_grade' => $d->quality_grade,
                            ])->values()->all();

                            $groups[] = [
                                'associate_name' => $assoc?->display_name ?? 'Desconhecido',
                                'cpf' => $assoc?->cpf_cnpj ?? '',
                                'deliveries_count' => $items->count(),
                                'total_quantity' => $items->sum('quantity'),
                                'gross_value' => $items->sum('gross_value'),
                                'admin_fee' => $items->sum('admin_fee_amount'),
                                'net_value' => $items->sum('net_value'),
                                'deliveries' => $rows,
                            ];
                        }
                        usort($groups, fn ($a, $b) => strcasecmp($a['associate_name'], $b['associate_name']));

                        $totals = [
                            'associates_count' => count($groups),
                            'deliveries_count' => $deliveries->count(),
                            'total_quantity' => $deliveries->sum('quantity'),
                            'total_gross' => $deliveries->sum('gross_value'),
                            'total_admin_fee' => $deliveries->sum('admin_fee_amount'),
                            'total_net' => $deliveries->sum('net_value'),
                        ];

                        $filters = ['Avulsas (sem projeto)'];
                        if (! empty($data['date_from'])) {
                            $filters['date_from'] = Carbon::parse($data['date_from'])->format('d/m/Y');
                        }
                        if (! empty($data['date_to'])) {
                            $filters['date_to'] = Carbon::parse($data['date_to'])->format('d/m/Y');
                        }

                        $svc = app(TemplatedPdfService::class);
                        $pdf = $svc->generateSystemPdf('pdf.deliveries-by-associate', [
                            'tenant' => $tenant,
                            'title' => 'Relatório de Entregas Avulsas por Associado',
                            'subtitle' => 'Entregas não vinculadas a projetos',
                            'generated_at' => now()->format('d/m/Y H:i'),
                            'filters' => $filters,
                            'groups' => $groups,
                            'totals' => $totals,
                        ], array_merge(
                            $svc->systemPdfOptions('pdf.deliveries-by-associate', 'Entregas por Associado'),
                            ['paper' => 'a4', 'orientation' => 'landscape']
                        ));

                        return Response::streamDownload(function () use ($pdf) {
                            echo $pdf->output();
                        }, 'avulsas-por-associado-'.now()->format('Y-m-d').'.pdf', ['Content-Type' => 'application/pdf']);
                    }),

                Tables\Actions\Action::make('standalone_by_product')
                    ->label('Avulsas por Produto')
                    ->icon('heroicon-o-shopping-bag')
                    ->color('info')
                    ->visible(false)
                    ->form([
                        Forms\Components\DatePicker::make('date_from')
                            ->label('Data Início')
                            ->displayFormat('d/m/Y'),
                        Forms\Components\DatePicker::make('date_to')
                            ->label('Data Fim')
                            ->displayFormat('d/m/Y')
                            ->default(now()),
                    ])
                    ->action(function (array $data) {
                        $tenantId = session('tenant_id');
                        $tenant = $tenantId ? Tenant::find($tenantId) : null;

                        $query = ProductionDelivery::where('tenant_id', $tenantId)
                            ->whereNull('sales_project_id')
                            ->whereNotNull('parent_delivery_id')
                            ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
                            ->with(['associate.user', 'product', 'customer']);

                        if (! empty($data['date_from'])) {
                            $query->whereDate('delivery_date', '>=', $data['date_from']);
                        }
                        if (! empty($data['date_to'])) {
                            $query->whereDate('delivery_date', '<=', $data['date_to']);
                        }

                        $deliveries = $query->orderBy('delivery_date')->get();

                        $grouped = $deliveries->groupBy('product_id');
                        $groups = [];
                        foreach ($grouped as $productId => $items) {
                            $product = $items->first()->product;
                            $rows = $items->map(fn ($d) => [
                                'delivery_date' => $d->delivery_date?->format('d/m/Y') ?? '—',
                                'project' => 'Avulsa',
                                'associate' => $d->associate?->display_name ?? '—',
                                'product' => $product?->name ?? '—',
                                'unit' => $product?->unit ?? 'un',
                                'quantity' => (float) $d->quantity,
                                'unit_price' => (float) $d->unit_price,
                                'gross_value' => (float) $d->gross_value,
                                'admin_fee' => (float) ($d->admin_fee_amount ?? 0),
                                'net_value' => (float) ($d->net_value ?? 0),
                                'status' => $d->status->getLabel(),
                                'status_value' => $d->status->value,
                                'quality_grade' => $d->quality_grade,
                            ])->values()->all();

                            $groups[] = [
                                'product_name' => $product?->name ?? 'Desconhecido',
                                'unit' => $product?->unit ?? 'un',
                                'deliveries_count' => $items->count(),
                                'total_quantity' => $items->sum('quantity'),
                                'gross_value' => $items->sum('gross_value'),
                                'admin_fee' => $items->sum('admin_fee_amount'),
                                'net_value' => $items->sum('net_value'),
                                'deliveries' => $rows,
                            ];
                        }
                        usort($groups, fn ($a, $b) => strcasecmp($a['product_name'], $b['product_name']));

                        $totals = [
                            'products_count' => count($groups),
                            'deliveries_count' => $deliveries->count(),
                            'total_quantity' => $deliveries->sum('quantity'),
                            'total_gross' => $deliveries->sum('gross_value'),
                            'total_admin_fee' => $deliveries->sum('admin_fee_amount'),
                            'total_net' => $deliveries->sum('net_value'),
                        ];

                        $filters = ['Avulsas (sem projeto)'];
                        if (! empty($data['date_from'])) {
                            $filters['date_from'] = Carbon::parse($data['date_from'])->format('d/m/Y');
                        }
                        if (! empty($data['date_to'])) {
                            $filters['date_to'] = Carbon::parse($data['date_to'])->format('d/m/Y');
                        }

                        $svc = app(TemplatedPdfService::class);
                        $pdf = $svc->generateSystemPdf('pdf.deliveries-by-product', [
                            'tenant' => $tenant,
                            'title' => 'Relatório de Entregas Avulsas por Produto',
                            'subtitle' => 'Entregas não vinculadas a projetos',
                            'generated_at' => now()->format('d/m/Y H:i'),
                            'filters' => $filters,
                            'groups' => $groups,
                            'totals' => $totals,
                        ], array_merge(
                            $svc->systemPdfOptions('pdf.deliveries-by-product', 'Entregas por Produto'),
                            ['paper' => 'a4', 'orientation' => 'landscape']
                        ));

                        return Response::streamDownload(function () use ($pdf) {
                            echo $pdf->output();
                        }, 'avulsas-por-produto-'.now()->format('Y-m-d').'.pdf', ['Content-Type' => 'application/pdf']);
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ExpensesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProductionDeliveries::route('/'),
            'view' => Pages\ViewProductionDelivery::route('/{record}'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    public static function getNavigationBadge(): ?string
    {
        return null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }
}
