@extends('layouts.campo')

@section('title', 'Comprovantes dos membros · '.$billing->formatted_number)
@section('page-title', 'Comprovantes dos membros')
@section('page-subtitle', $tenant->name)
@section('user-role', 'Contabilidade')
@php
    $bentoNavigation = \App\Support\PortalNavigation::make('accounting', 'processes', $tenant->slug);
    $routeArgs = ['tenant' => $tenant->slug, 'receipt' => $billing->id];
    $availableCount = $reasons->filter(fn ($reason) => $reason === null)->count();
    $previousSelection = (array) old('distribution_ids', []);
@endphp
@push('styles')
    @vite('resources/css/accounting-portal.css')
    <style>
        .member-receipt-selection-total{display:grid;gap:.2rem;min-width:0}.member-receipt-selection-total strong{font-size:1.15rem;color:#166534}.member-receipt-selection-total small{color:#64748b;line-height:1.5;overflow-wrap:anywhere}.member-receipt-group-total{margin-bottom:.7rem;padding:.65rem .8rem;border-radius:10px;background:#f0fdf4}.member-receipt-group-total strong{font-size:.95rem}.member-receipt-toolbar .member-receipt-selection-total{flex:1 1 220px}
        .member-receipt-workspace{display:grid;gap:1rem}.member-receipt-head{display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap}.member-receipt-workspace h1{font-size:1.3rem;margin:0}.member-receipt-workspace p{color:var(--text-secondary,#64748b);font-size:.85rem;line-height:1.5}.member-receipt-group{padding:1rem;border:1px solid #dde5ec;border-radius:16px;background:var(--surface,#fff)}.member-receipt-group h2{font-size:1rem;margin:0}.member-receipt-group header{display:flex;justify-content:space-between;gap:.7rem;align-items:center;flex-wrap:wrap;margin-bottom:.8rem}.member-receipt-row{display:flex;align-items:flex-start;gap:.75rem;padding:.85rem 0;border-top:1px solid #e5eaf0}.member-receipt-row input{flex:none;margin-top:.25rem;width:19px;height:19px;accent-color:#6d28d9}.member-receipt-row>span{flex:1;min-width:0}.member-receipt-row small{display:block;margin-top:.25rem;color:#64748b;line-height:1.5}.member-receipt-row.is-unavailable{opacity:.7}.member-receipt-toolbar{position:sticky;bottom:.5rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.8rem;padding:1rem;border:1px solid #dce3ed;border-radius:14px;background:var(--surface,#fff);box-shadow:0 5px 25px #17255418}.member-receipt-toolbar input{padding:.5rem;border:1px solid #cbd5e1;border-radius:8px}.member-receipt-result{display:flex;gap:.5rem;flex-wrap:wrap}.member-receipt-checkall{display:flex;align-items:center;gap:.5rem;font-size:.85rem}.member-receipt-workspace .acc-error{padding:.8rem}
    </style>
@endpush

@section('content')
<main class="acc-shell member-receipt-workspace">
    <header class="member-receipt-head">
        <div><h1>{{ $missingOnly ? 'Regularizar comprovantes pendentes' : 'Comprovantes dos membros' }}</h1><p>Faturamento {{ $billing->formatted_number }} · {{ $availableCount }} distribuição(ões) apta(s) para emissão.</p></div>
        <div class="member-receipt-result">
            <a class="acc-button" href="{{ route('accounting.processes.show', $routeArgs + ['tab' => 'reconciliation']) }}">Voltar à conferência</a>
            @if($missingOnly)
                <a class="acc-button" href="{{ route('accounting.billings.member-receipts', $routeArgs) }}">Ver todas as distribuições da folha</a>
            @else
                <a class="acc-button" href="{{ route('accounting.billings.member-receipts', $routeArgs + ['focus' => 'missing']) }}">Ver somente pendências da conferência</a>
            @endif
        </div>
    </header>
    <p>Confira as distribuições e as quantidades selecionadas. Quando a folha ainda não foi emitida, dê preferência ao comprovante editável da própria folha indicado para cada membro e projeto.</p>
    @if($missingOnly && $reasons->count() > $availableCount)
        <div class="acc-alert">{{ $reasons->count() - $availableCount }} distribuição(ões) precisa(m) de revisão antes da emissão. Veja o motivo junto de cada item bloqueado.</div>
    @endif
    @if($outsideSelection)
        <div class="acc-alert">{{ $outsideSelection }} distribuição(ões) pendente(s) sem registro ativo e compatível com a seleção da folha. Revise os vínculos no painel de conferência.</div>
    @endif
    @if($billing->status === \App\Enums\CustomerReceiptStatus::DRAFT)
        <div class="acc-alert">Este faturamento está em rascunho. A seleção usa os itens salvos; alterações futuras no faturamento não alteram automaticamente os comprovantes dos membros.</div>
    @endif
    @if(session('success'))<div class="acc-alert" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="acc-error" role="alert">{{ $errors->first() }}</div>@endif
    @if(session('created_member_receipts'))
        <section class="member-receipt-group"><h2>Comprovantes salvos</h2><p>Os documentos já estão disponíveis para conferir e imprimir.</p>
            <div class="member-receipt-result">@foreach(session('created_member_receipts') as $created)
                <a class="acc-button" href="{{ $created['url'] }}" data-sgc-pdf target="_blank" rel="noopener">Visualizar {{ $created['number'] }}</a>
            @endforeach</div>
        </section>
    @endif
    <form method="post" action="{{ route('accounting.billings.member-receipts.store', $routeArgs) }}" class="member-receipt-workspace" id="member-receipt-form">
        @csrf
        @if($availableCount)
            <label class="member-receipt-checkall"><input type="checkbox" data-select-all checked> Selecionar todas as disponíveis</label>
        @endif
        @forelse($groups as $key => $group)
            @php($first = $group->first())
            <section class="member-receipt-group">
                <header><div><h2>{{ $names[$first->associate?->user_id] ?? $first->associate?->nickname ?? 'Membro não identificado' }}</h2><small>{{ $first->salesProject?->title }} · {{ $group->count() }} distribuição(ões)</small></div>
                    <label class="member-receipt-checkall"><input type="checkbox" data-select-group checked> Selecionar disponíveis</label>
                </header>
                <div class="member-receipt-selection-total member-receipt-group-total" data-group-selection-total role="status" aria-live="polite">
                    <strong data-selection-gross></strong>
                    <small data-selection-quantities></small>
                </div>
                @if($targets->has($key) && $group->contains(fn ($row) => $reasons[$row->id] === null))
                    @php($recommended = $targets[$key]->count() === 1 ? $targets[$key]->first()->id : '')
                    @php($destination = old('target_receipts.'.$key, $recommended))
                    <label>Destino das distribuições selecionadas
                        <select name="target_receipts[{{ $key }}]" data-receipt-target>
                            @if($recommended === '')
                                <option value="" @selected($destination === null || $destination === '') disabled>Escolha um comprovante desta folha ou crie outro</option>
                            @endif
                            @foreach($targets[$key] as $receipt)
                                <option value="{{ $receipt->id }}" @selected((string) $destination === (string) $receipt->id)>Adicionar a {{ $receipt->formatted_number }} ({{ $receipt->distributions_count }} itens)</option>
                            @endforeach
                            <option value="0" @selected((string) $destination === '0')>Criar novo comprovante</option>
                        </select>
                    </label>
                @endif
                @foreach($group as $row)
                    @php($reason = $reasons[$row->id])
                    <label class="member-receipt-row {{ $reason ? 'is-unavailable' : '' }}">
                        <input type="checkbox" name="distribution_ids[]" value="{{ $row->id }}" data-gross="{{ (float) $row->gross_value > 0 ? $row->gross_value : bcmul((string) $row->quantity, (string) $row->unit_price, 8) }}" data-quantity="{{ $row->quantity }}" data-unit="{{ $row->product?->unit ?: 'un' }}" @disabled($reason !== null) @checked($reason === null && (!session()->hasOldInput('distribution_ids') || in_array($row->id, $previousSelection)))>
                        <span><strong><x-campo-product-icon :name="$row->product?->name" :size="26" /> {{ $row->product?->name ?? 'Produto não identificado' }}</strong>
                            <small>#{{ $row->id }} · {{ $row->delivery_date?->format('d/m/Y') }} · {{ $row->customer?->trade_name ?: $row->customer?->name }}</small>
                            <small>{{ number_format((float) $row->quantity, 4, ',', '.') }} {{ $row->product?->unit }} × R$ {{ number_format((float) $row->unit_price, 2, ',', '.') }} · Bruto R$ {{ number_format((float) $row->gross_value, 2, ',', '.') }}</small>
                            @if($reason)<small>{{ $reason }}</small>@endif
                            @if($row->associateReceipt && !in_array($row->associateReceipt->status, [\App\Enums\ReceiptStatus::CANCELLED, \App\Enums\ReceiptStatus::OBSOLETE], true))
                                <a class="acc-button" data-sgc-pdf target="_blank" rel="noopener" href="{{ route('accounting.billings.member-receipts.print', $routeArgs + ['associateReceipt' => $row->associate_receipt_id]) }}">Visualizar comprovante do membro</a>
                            @endif
                        </span>
                    </label>
                @endforeach
            </section>
        @empty
            <div class="acc-alert">{{ $missingOnly ? 'Nenhuma pendência disponível para regularização nesta seleção.' : 'Nenhuma distribuição ativa disponível neste faturamento.' }}</div>
        @endforelse
        @if($availableCount)
            <footer class="member-receipt-toolbar">
                <div class="member-receipt-selection-total" role="status" aria-live="polite">
                    <small data-selection-count></small>
                    <strong data-selection-gross></strong>
                    <small data-selection-quantities></small>
                    <small>Valor bruto entregue, antes das taxas do membro.</small>
                </div>
                <label>Emissão dos novos comprovantes <input type="date" name="issued_at" value="{{ old('issued_at', today()->format('Y-m-d')) }}" required></label>
                <button type="submit" class="acc-button primary" data-create-receipts>{{ $targets->isNotEmpty() ? 'Salvar comprovantes' : 'Emitir novos comprovantes' }}</button>
            </footer>
        @endif
    </form>
</main>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.getElementById('member-receipt-form');
    if (!form) return;
    const available = scope => [...scope.querySelectorAll('input[name="distribution_ids[]"]:not(:disabled)')];
    const money = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
    const quantity = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 4 });
    const renderTotals = (target, selected) => {
        if (!target) return;
        let gross = 0;
        const quantities = new Map();
        selected.forEach(input => {
            // As distribuições guardam quatro casas decimais. Somar em escala
            // inteira evita acumular erros binários na apresentação do total.
            gross += Math.round(Number(input.dataset.gross || 0) * 10000);
            const unit = input.dataset.unit || 'un';
            quantities.set(unit, (quantities.get(unit) || 0) + Math.round(Number(input.dataset.quantity || 0) * 10000));
        });
        target.querySelector('[data-selection-gross]').textContent = `Bruto selecionado: ${money.format(gross / 10000)}`;
        target.querySelector('[data-selection-quantities]').textContent = quantities.size
            ? `Quantidade: ${[...quantities].map(([unit, amount]) => `${quantity.format(amount / 10000)} ${unit}`).join(' · ')}`
            : 'Nenhuma distribuição selecionada';
    };
    const sync = () => {
        const selected = available(form).filter(input => input.checked);
        renderTotals(form.querySelector('.member-receipt-toolbar'), selected);
        form.querySelectorAll('[data-group-selection-total]').forEach(target => {
            renderTotals(target, available(target.closest('section')).filter(input => input.checked));
        });
        const counter = form.querySelector('[data-selection-count]');
        const groups = [...new Set(selected.map(input => input.closest('.member-receipt-group')))];
        const chosenTargets = groups.map(group => group.querySelector('[data-receipt-target]')?.value ?? '0');
        const pending = chosenTargets.filter(value => value === '').length;
        if (counter) {
            const updates = chosenTargets.filter(value => Number(value) > 0).length;
            const creates = chosenTargets.filter(value => value === '0').length;
            counter.textContent = `${selected.length} distribuição(ões) · ${creates} novo(s) · ${updates} atualização(ões)`;
            if (pending) counter.textContent += ` · ${pending} destino(s) a escolher`;
        }
        const button = form.querySelector('[data-create-receipts]');
        if (button) button.disabled = !selected.length || pending > 0;
        form.querySelectorAll('[data-select-all], [data-select-group]').forEach(input => {
            const rows = available(input.hasAttribute('data-select-group') ? input.closest('section') : form);
            input.disabled = !rows.length;
            input.checked = rows.length > 0 && rows.every(row => row.checked);
            input.indeterminate = rows.some(row => row.checked) && !input.checked;
        });
    };
    form.addEventListener('change', event => {
        if (event.target.matches('[data-select-all], [data-select-group]')) {
            const scope = event.target.hasAttribute('data-select-group') ? event.target.closest('section') : form;
            available(scope).forEach(input => input.checked = event.target.checked);
        }
        sync();
    });
    form.addEventListener('submit', () => {
        const button = form.querySelector('[data-create-receipts]');
        if (button) { button.disabled = true; button.textContent = 'Salvando comprovantes…'; }
    });
    sync();
})();
</script>
@endpush
