<x-filament-panels::page>
    @php
        $isReadOnly = $this->isReadOnly();
        $isLockedByContract = $this->record->isLockedByContract();
        $lockReason = $this->lockReason();
        $activeCount = collect($rows)->filter(fn ($r) => $r['active'])->count();
        $canCreateRevision = $this->record->published_at && ! $this->record->superseded_at && ! $isLockedByContract && \App\Filament\Resources\PriceTableResource::canCreate();
    @endphp

    {{-- Cabeçalho da tabela --}}
    <div class="flex flex-wrap items-center gap-3 mb-4">
        <div class="flex-1 min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-lg font-bold text-gray-900 dark:text-white">{{ $this->record->name }}</h2>
                @if($this->record->superseded_at)
                    <span class="px-2 py-0.5 rounded text-xs font-semibold bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200">Substituída</span>
                @elseif($this->record->published_at)
                    <span class="px-2 py-0.5 rounded text-xs font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200">Publicada</span>
                    @if($isLockedByContract)
                        <span class="px-2 py-0.5 rounded text-xs font-semibold bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">Fixada em contrato</span>
                    @endif
                @else
                    <span class="px-2 py-0.5 rounded text-xs font-semibold bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">Rascunho</span>
                @endif
                @if(!$this->record->active)
                    <span class="px-2 py-0.5 rounded text-xs font-semibold bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-200">Inativa</span>
                @endif
            </div>
            <p class="text-sm text-gray-500 dark:text-gray-400">
                @if($this->record->code) Código: <strong>{{ $this->record->code }}</strong> ·@endif
                Ano: <strong>{{ $this->record->year }}</strong> ·
                <span class="text-primary-600 font-semibold">{{ $activeCount }} produto(s) com preço</span>
                de {{ count($rows) }} cadastrados
            </p>
        </div>
    </div>

    {{-- Aviso quando a tabela é somente leitura (substituída ou fixada em contrato) --}}
    @if($isReadOnly)
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-start gap-2.5 flex-1 min-w-0">
                    <x-heroicon-o-lock-closed class="w-5 h-5 shrink-0 text-amber-600 dark:text-amber-400 mt-0.5" />
                    <div>
                        <p class="font-semibold">
                            {{ $this->record->superseded_at ? 'Tabela substituída (somente leitura)' : 'Tabela fixada em contrato (somente leitura)' }}
                        </p>
                        <p class="mt-0.5 text-amber-800 dark:text-amber-200">
                            {{ $lockReason }}
                        </p>
                    </div>
                </div>
                @if($canCreateRevision)
                    <button
                        type="button"
                        wire:click="createRevision"
                        wire:loading.attr="disabled"
                        class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-white bg-amber-600 rounded-lg hover:bg-amber-700 disabled:opacity-50 transition shrink-0"
                    >
                        <x-heroicon-o-document-duplicate class="w-4 h-4" />
                        <span>Criar revisão</span>
                    </button>
                @endif
            </div>
        </div>
    @elseif($this->record->published_at)
        <div class="mb-4 rounded-lg border border-sky-200 bg-sky-50 p-3.5 text-sm text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-100">
            <div class="flex items-start gap-2.5">
                <x-heroicon-o-information-circle class="w-5 h-5 shrink-0 text-sky-600 dark:text-sky-400 mt-0.5" />
                <p>
                    <strong>Edição direta liberada:</strong> alterar os preços aqui afeta apenas novas distribuições e vendas.
                    Registros já lançados mantêm o valor original e toda mudança fica registrada na auditoria.
                </p>
            </div>
        </div>
    @endif

    {{-- Alerta de erros de validação --}}
    @if($errors->any())
        <div role="alert" class="mb-4 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-900 dark:border-red-700 dark:bg-red-950/40 dark:text-red-100">
            <div class="flex items-start gap-2.5">
                <x-heroicon-o-exclamation-triangle class="w-5 h-5 shrink-0 text-red-600 dark:text-red-400 mt-0.5" />
                <div>
                    <p class="font-semibold">Não foi possível salvar as alterações:</p>
                    <ul class="mt-1 list-disc list-inside space-y-0.5">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    {{-- Barra de busca + botão salvar --}}
    <div class="flex flex-wrap items-center gap-3 mb-4">
        <div class="relative flex-1 max-w-xs">
            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Filtrar produto…"
                class="w-full pl-9 pr-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 dark:bg-gray-800 dark:border-gray-600 dark:text-white"
            >
            <x-heroicon-o-magnifying-glass class="absolute left-2.5 top-2.5 w-4 h-4 text-gray-400" />
        </div>
        @if(!$isReadOnly)
            <button
                type="button"
                wire:click="saveAll"
                wire:loading.attr="disabled"
                class="flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-white bg-success-600 rounded-lg hover:bg-success-700 disabled:opacity-50 transition"
            >
                <x-heroicon-o-check class="w-4 h-4" />
                <span wire:loading.remove wire:target="saveAll">Salvar Alterações</span>
                <span wire:loading wire:target="saveAll">Salvando…</span>
            </button>
        @endif
    </div>

    {{-- Legenda --}}
    @if(!$isReadOnly)
        <p class="text-xs text-gray-500 mb-3">
            Marque a coluna <strong>Ativo</strong> para incluir um produto nesta tabela. Digite o preço de venda (até 4 casas decimais) e, opcionalmente, o custo.
            Clique em <strong>Salvar Alterações</strong> para confirmar.
        </p>
    @endif

    {{-- Tabela inline --}}
    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700 shadow-sm">
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-gray-50 dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700">
                    <th class="py-3 px-4 text-left font-semibold text-gray-600 dark:text-gray-300 w-8">Ativo</th>
                    <th class="py-3 px-4 text-left font-semibold text-gray-600 dark:text-gray-300">Produto</th>
                    <th class="py-3 px-4 text-center font-semibold text-gray-600 dark:text-gray-300 w-16">Un.</th>
                    <th class="py-3 px-4 text-right font-semibold text-gray-600 dark:text-gray-300 w-48">Preço de Venda (R$)</th>
                    <th class="py-3 px-4 text-right font-semibold text-gray-600 dark:text-gray-300 w-48">Custo (R$) <span class="font-normal text-gray-400">opcional</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse($this->filteredRows as $productId => $row)
                @php
                    $saleErrorKey = 'rows.'.$productId.'.sale_price';
                    $costErrorKey = 'rows.'.$productId.'.cost_price';
                    $hasSaleError = $errors->has($saleErrorKey);
                    $hasCostError = $errors->has($costErrorKey);
                    $inputDisabled = $isReadOnly || ! $row['active'];
                @endphp
                <tr
                    wire:key="price-row-{{ $productId }}"
                    class="{{ $row['active'] ? 'bg-white dark:bg-gray-900' : 'bg-gray-50 dark:bg-gray-800 opacity-60' }} hover:bg-primary-50 dark:hover:bg-gray-750 transition-colors"
                >
                    {{-- Toggle Ativo --}}
                    <td class="py-2.5 px-4">
                        <button
                            type="button"
                            wire:click="toggleActive({{ $productId }})"
                            @if($isReadOnly) disabled @endif
                            title="{{ $isReadOnly ? 'Somente leitura' : ($row['active'] ? 'Remover desta tabela' : 'Adicionar à tabela') }}"
                            class="w-6 h-6 rounded flex items-center justify-center transition {{ $row['active'] ? 'bg-success-500 text-white' : 'bg-gray-200 dark:bg-gray-600 text-gray-400' }} {{ $isReadOnly ? 'opacity-60 cursor-not-allowed' : '' }}"
                        >
                            @if($row['active'])
                            <x-heroicon-o-check class="w-3.5 h-3.5" />
                            @else
                            <x-heroicon-o-plus class="w-3.5 h-3.5" />
                            @endif
                        </button>
                    </td>

                    {{-- Nome --}}
                    <td class="py-2.5 px-4 font-medium text-gray-800 dark:text-gray-200">
                        <span class="flex items-center gap-2"><img src="{{ $row['icon_url'] ?? \App\Support\CampoProductIcons::url() }}" width="36" height="36" loading="lazy" alt="">{{ $row['product_name'] }}</span>
                    </td>

                    {{-- Unidade --}}
                    <td class="py-2.5 px-4 text-center text-gray-500">{{ $row['unit'] }}</td>

                    {{-- Preço de venda --}}
                    <td class="py-2 px-4 align-top">
                        <div class="flex flex-col items-end">
                            <div class="flex items-center justify-end gap-1">
                                <span class="text-gray-400 text-xs">R$</span>
                                <input
                                    type="number"
                                    wire:model="rows.{{ $productId }}.sale_price"
                                    step="0.0001"
                                    min="0"
                                    placeholder="0,00"
                                    @if($inputDisabled) disabled @endif
                                    class="w-32 text-right px-2 py-1.5 text-sm border rounded focus:ring-2 focus:ring-primary-400
                                        {{ $hasSaleError ? 'border-red-500 ring-1 ring-red-500 bg-red-50 dark:bg-red-950/30 text-gray-900 dark:text-white' : (! $inputDisabled ? 'border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white' : 'border-transparent bg-transparent text-gray-500 dark:text-gray-400 cursor-not-allowed') }}"
                                >
                            </div>
                            @error($saleErrorKey)
                                <span class="mt-1 text-xs text-red-600 dark:text-red-400 text-right">{{ $message }}</span>
                            @enderror
                        </div>
                    </td>

                    {{-- Custo --}}
                    <td class="py-2 px-4 align-top">
                        <div class="flex flex-col items-end">
                            <div class="flex items-center justify-end gap-1">
                                <span class="text-gray-400 text-xs">R$</span>
                                <input
                                    type="number"
                                    wire:model="rows.{{ $productId }}.cost_price"
                                    step="0.0001"
                                    min="0"
                                    placeholder="0,00"
                                    @if($inputDisabled) disabled @endif
                                    class="w-32 text-right px-2 py-1.5 text-sm border rounded focus:ring-2 focus:ring-primary-400
                                        {{ $hasCostError ? 'border-red-500 ring-1 ring-red-500 bg-red-50 dark:bg-red-950/30 text-gray-900 dark:text-white' : (! $inputDisabled ? 'border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white' : 'border-transparent bg-transparent text-gray-500 dark:text-gray-400 cursor-not-allowed') }}"
                                >
                            </div>
                            @error($costErrorKey)
                                <span class="mt-1 text-xs text-red-600 dark:text-red-400 text-right">{{ $message }}</span>
                            @enderror
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="py-10 text-center text-gray-400">
                        @if($search)
                        Nenhum produto encontrado para "{{ $search }}"
                        @else
                        Nenhum produto cadastrado no sistema.
                        @endif
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Rodapé: botão salvar --}}
    @if(!$isReadOnly && count($rows) > 10)
    <div class="flex justify-end mt-4">
        <button
            type="button"
            wire:click="saveAll"
            wire:loading.attr="disabled"
            class="flex items-center gap-1.5 px-5 py-2.5 text-sm font-semibold text-white bg-success-600 rounded-lg hover:bg-success-700 disabled:opacity-50 transition"
        >
            <x-heroicon-o-check class="w-4 h-4" />
            <span wire:loading.remove wire:target="saveAll">Salvar Alterações</span>
            <span wire:loading wire:target="saveAll">Salvando…</span>
        </button>
    </div>
    @endif

</x-filament-panels::page>
