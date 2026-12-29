<?php

namespace App\Filament\Resources\PriceTableResource\Pages;

use App\Filament\Resources\PriceTableResource;
use App\Models\PriceTable;
use App\Models\PriceTableItem;
use App\Models\Product;
use App\Services\PriceTablePublication;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManagePriceTableItems extends Page
{
    use InteractsWithRecord;

    protected static string $resource = PriceTableResource::class;

    protected static string $view = 'filament.resources.price-table.manage-items';

    protected static ?string $title = 'Gerenciar Preços';

    // ── Estado da planilha ────────────────────────────────────────────────────

    /**
     * Array keyed by product_id.
     * Each entry: ['active' => bool, 'sale_price' => string, 'cost_price' => string, ...]
     */
    public array $rows = [];

    /** IDs dos produtos marcados para incluir na tabela (modal de seleção) */
    public array $selectedProducts = [];

    /** Controle do modal de seleção de produtos */
    public bool $showProductModal = false;

    /** Filtro de busca dentro da planilha */
    public string $search = '';

    // ── Lifecycle ────────────────────────────────────────────────────────────

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->authorize('update', $this->record);
        abort_unless((int) $this->record->tenant_id === (int) session('tenant_id'), 403);
        $this->loadRows();
    }

    public function isReadOnly(): bool
    {
        return ! $this->record->isEditable();
    }

    public function lockReason(): ?string
    {
        return $this->record->editLockReason();
    }

    private function formatPriceForInput(?string $value): string
    {
        if ($value === null || trim($value) === '') {
            return '';
        }

        $normalized = trim($value);
        if (! str_contains($normalized, '.')) {
            return $normalized;
        }

        [$int, $dec] = explode('.', $normalized, 2);
        $trimmedDec = rtrim($dec, '0');
        $trimmedDec = str_pad($trimmedDec, 2, '0');

        return $int.'.'.$trimmedDec;
    }

    private function normalizeDecimalInput(mixed $raw): string
    {
        $value = trim((string) ($raw ?? ''));
        if ($value === '') {
            return '';
        }

        if (str_contains($value, '.') && str_contains($value, ',')) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } else {
            $value = str_replace(',', '.', $value);
        }

        return $value;
    }

    private function loadRows(): void
    {
        $tenantId = (int) $this->record->tenant_id;

        // Todos os produtos ativos do tenant
        $products = Product::where('tenant_id', $tenantId)
            ->where('status', true)
            ->with('globalProduct')
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'global_product_id', 'icon_key']);

        // Itens já cadastrados nesta tabela
        $existing = PriceTableItem::where('price_table_id', $this->record->id)
            ->get()
            ->keyBy('product_id');

        $this->rows = [];
        foreach ($products as $product) {
            $item = $existing->get($product->id);
            $this->rows[$product->id] = [
                'product_id'   => $product->id,
                'product_name' => $product->name,
                'unit'         => $product->unit,
                'icon_url'     => $product->icon_url,
                'active'       => $item !== null,
                'sale_price'   => $item ? $this->formatPriceForInput((string) $item->sale_price) : '',
                'cost_price'   => $item && $item->cost_price !== null ? $this->formatPriceForInput((string) $item->cost_price) : '',
                'item_id'      => $item?->id,
            ];
        }
    }

    // ── Ações de linha ───────────────────────────────────────────────────────

    public function toggleActive(int $productId): void
    {
        if ($this->isReadOnly()) {
            return;
        }

        if (isset($this->rows[$productId])) {
            $this->rows[$productId]['active'] = ! $this->rows[$productId]['active'];
            if (! $this->rows[$productId]['active']) {
                // Desativar = remover preços da UI para clareza
                $this->rows[$productId]['sale_price'] = '';
                $this->rows[$productId]['cost_price'] = '';
            }
        }
    }

    // ── Salvar ───────────────────────────────────────────────────────────────

    public function saveAll(): void
    {
        $this->resetErrorBag();
        Gate::authorize('update', $this->record);
        abort_unless((int) $this->record->tenant_id === (int) session('tenant_id'), 403);

        $tenantProducts = Product::where('tenant_id', $this->record->tenant_id)
            ->whereIn('id', array_keys($this->rows))
            ->pluck('id')
            ->all();
        abort_if(array_diff(array_keys($this->rows), $tenantProducts), 422);

        $priceTableId = $this->record->id;
        $saved = 0;
        $removed = 0;

        try {
            DB::transaction(function () use ($priceTableId, &$saved, &$removed) {
                $lockedTable = PriceTable::where('tenant_id', $this->record->tenant_id)
                    ->lockForUpdate()
                    ->findOrFail($priceTableId);
                $lockedTable->assertEditable();

                $errors = [];
                $normalized = [];

                foreach ($this->rows as $productId => $row) {
                    if (! ($row['active'] ?? false)) {
                        continue;
                    }

                    $salePrice = $this->normalizeDecimalInput($row['sale_price'] ?? '');
                    if (! preg_match('/\A\d{1,6}(?:\.\d{1,4})?\z/', $salePrice) || bccomp($salePrice, '0', 4) <= 0) {
                        $errors['rows.'.$productId.'.sale_price'] = 'Informe um preço positivo com até quatro casas decimais.';
                    }

                    $costPrice = $this->normalizeDecimalInput($row['cost_price'] ?? '');
                    if ($costPrice !== '' && ! preg_match('/\A\d{1,6}(?:\.\d{1,4})?\z/', $costPrice)) {
                        $errors['rows.'.$productId.'.cost_price'] = 'Preço de custo inválido.';
                    }

                    $normalized[$productId] = [
                        'sale_price' => $salePrice,
                        'cost_price' => $costPrice === '' ? null : $costPrice,
                    ];
                }

                if (! empty($errors)) {
                    throw ValidationException::withMessages($errors);
                }

                foreach ($this->rows as $productId => $row) {
                    if ($row['active'] ?? false) {
                        $values = $normalized[$productId];

                        // withTrashed(): evita UniqueConstraintViolation quando o item
                        // foi soft-deleted (produto desativado) e está sendo reativado.
                        $item = PriceTableItem::withTrashed()
                            ->where('price_table_id', $priceTableId)
                            ->where('product_id', $productId)
                            ->first();

                        if ($item) {
                            if ($item->trashed()) {
                                $item->restore();
                            }
                            $item->update($values);
                        } else {
                            PriceTableItem::create([
                                'price_table_id' => $priceTableId,
                                'product_id'     => $productId,
                                'sale_price'     => $values['sale_price'],
                                'cost_price'     => $values['cost_price'],
                            ]);
                        }
                        $saved++;
                    } else {
                        // Remover se existia
                        $deleted = PriceTableItem::where('price_table_id', $priceTableId)
                            ->where('product_id', $productId)
                            ->first()?->delete();
                        if ($deleted) {
                            $removed++;
                        }
                    }
                }
            });
        } catch (ValidationException $e) {
            $firstError = collect($e->errors())->flatten()->first() ?? 'Confira os valores informados.';

            Notification::make()
                ->title('Não foi possível salvar as alterações')
                ->body($firstError)
                ->danger()
                ->persistent()
                ->send();

            throw $e;
        }

        $this->record->refresh();
        $this->loadRows();

        Notification::make()
            ->title("Preços salvos: {$saved} produto(s). Removidos: {$removed}.")
            ->success()
            ->send();
    }

    public function createRevision(): mixed
    {
        Gate::authorize('update', $this->record);
        Gate::authorize('create', PriceTable::class);

        try {
            $revision = $this->record->revisionForEditing((int) auth()->id());
        } catch (ValidationException $e) {
            $firstError = collect($e->errors())->flatten()->first() ?? 'Não foi possível criar a revisão.';

            Notification::make()
                ->title('Não foi possível criar a revisão')
                ->body($firstError)
                ->danger()
                ->persistent()
                ->send();

            throw $e;
        }

        Notification::make()
            ->title('Revisão criada em rascunho. Edite os preços e publique quando finalizar.')
            ->success()
            ->send();

        return redirect(PriceTableResource::getUrl('manage-items', ['record' => $revision]));
    }

    public function publishTable(): void
    {
        Gate::authorize('update', $this->record);
        if ($this->record->predecessor_id) {
            Gate::authorize('update', PriceTable::where('tenant_id', $this->record->tenant_id)->findOrFail($this->record->predecessor_id));
        }

        try {
            app(PriceTablePublication::class)->publish($this->record);
        } catch (ValidationException $e) {
            $firstError = collect($e->errors())->flatten()->first() ?? 'Não foi possível publicar a tabela.';

            Notification::make()
                ->title('Não foi possível publicar a tabela')
                ->body($firstError)
                ->danger()
                ->persistent()
                ->send();

            throw $e;
        }

        $this->record->refresh();
        $this->loadRows();

        Notification::make()
            ->title('Tabela publicada com sucesso.')
            ->success()
            ->send();
    }

    // ── Filtro de busca ──────────────────────────────────────────────────────

    public function getFilteredRowsProperty(): array
    {
        if ($this->search === '') {
            return $this->rows;
        }
        $term = mb_strtolower($this->search);

        return array_filter(
            $this->rows,
            fn ($row) => str_contains(mb_strtolower($row['product_name']), $term)
        );
    }

    // ── Header actions ───────────────────────────────────────────────────────

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('← Voltar')
                ->url(fn () => $this->isReadOnly()
                    ? PriceTableResource::getUrl('index')
                    : PriceTableResource::getUrl('edit', ['record' => $this->record]))
                ->color('gray'),

            Action::make('revise')
                ->label('Criar revisão')
                ->icon('heroicon-o-document-duplicate')
                ->color('gray')
                ->visible(fn () => $this->record->published_at && ! $this->record->superseded_at && PriceTableResource::canCreate())
                ->requiresConfirmation()
                ->action('createRevision'),

            Action::make('save')
                ->label('Salvar Alterações')
                ->visible(fn () => ! $this->isReadOnly())
                ->icon('heroicon-o-check')
                ->action('saveAll')
                ->color('success'),

            Action::make('publish')
                ->label('Publicar Tabela')
                ->visible(fn () => ! $this->record->published_at && ! $this->isReadOnly())
                ->icon('heroicon-o-rocket-launch')
                ->color('primary')
                ->requiresConfirmation()
                ->action('publishTable'),
        ];
    }
}
