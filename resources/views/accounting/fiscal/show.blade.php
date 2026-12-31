@extends('layouts.campo')

@section('title', 'Resumo para Emissão')
@section('page-title', 'Resumo fiscal')
@section('page-subtitle', $tenant->name)
@section('user-role', 'Contabilidade')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('accounting', 'fiscal', $tenant->slug);
    $lines = data_get($snapshot, 'lines', []);
@endphp

@push('styles')
    @vite('resources/css/accounting-portal.css')
@endpush

@section('content')
<main class="acc-shell" data-fiscal-preparation>
    <header class="acc-topbar acc-topbar--stack">
        <div class="acc-hero-row">
            <div class="acc-heading">
                <p class="acc-eyebrow">Resumo auxiliar para emissão externa</p>
                <h1>{{ $receipt->formatted_number }}</h1>
                <p>Consulta de apoio para copiar dados durante a emissão. O documento oficial deste fluxo é o faturamento completo em PDF.</p>
            </div>
            <div class="acc-inline-actions">
                <a class="acc-button" href="{{ route('accounting.processes.show', ['tenant' => $tenant->slug, 'receipt' => $receipt]) }}">
                    <i class="ph ph-arrow-left" aria-hidden="true"></i> Faturamento
                </a>
                <a class="acc-button acc-button-accent" data-sgc-pdf title="Faturamento {{ $receipt->formatted_number }}" href="{{ route('accounting.fiscal.billing-sheet', ['tenant' => $tenant->slug, 'receipt' => $receipt]) }}">
                    <i class="ph ph-printer" aria-hidden="true"></i> Abrir faturamento completo
                </a>
            </div>
        </div>
        <div class="acc-hero-kpis">
            <div class="acc-hero-kpi"><span>Projeto</span><strong>{{ data_get($snapshot, 'identity.project.name') ?: '—' }}</strong></div>
            <div class="acc-hero-kpi"><span>Autorização</span><strong>{{ $gate['authorization'] ? 'Rodada '.$gate['authorization']->sequence : 'Não exigida' }}</strong></div>
            <div class="acc-hero-kpi"><span>Documento</span><strong>{{ $gate['document_type_label'] }}</strong></div>
            <div class="acc-hero-kpi"><span>Valor fiscal esperado</span><strong>R$ {{ number_format((float) $gate['expected_fiscal_amount'], 2, ',', '.') }}</strong></div>
        </div>
    </header>

    @if(session('success'))
        <div class="acc-alert" role="status">{{ session('success') }}</div>
    @endif

    <section class="acc-panel">
        <header class="acc-panel-head">
            <div>
                <h2>Identificação para emissão</h2>
                <p>Copie os dados cadastrais do emitente e destinatário com um clique.</p>
            </div>
        </header>
        <div class="acc-panel-body">
            <div class="acc-detail-grid">
                <div class="acc-detail">
                    <span>Emitente</span>
                    <strong>{{ $tenant->legal_name ?: $tenant->name }}</strong>
                    <button class="acc-copy" type="button" data-copy="{{ $tenant->legal_name ?: $tenant->name }} | CNPJ: {{ $tenant->cnpj }} | {{ $tenant->full_address }}">Copiar</button>
                </div>
                <div class="acc-detail">
                    <span>Destinatário</span>
                    <strong>{{ data_get($snapshot, 'recipient.name') }}</strong>
                    <button class="acc-copy" type="button" data-copy="{{ data_get($snapshot, 'recipient.name') }} | Documento: {{ data_get($snapshot, 'recipient.document') }} | {{ data_get($snapshot, 'recipient.address') }}">Copiar</button>
                </div>
                <div class="acc-detail">
                    <span>Período</span>
                    <strong>{{ data_get($snapshot, 'identity.period.from') }} a {{ data_get($snapshot, 'identity.period.to') }}</strong>
                </div>
            </div>
        </div>
    </section>

    @if($guide ?? null)
        @include('accounting.fiscal.guide')
    @endif

    <section class="acc-panel">
        <header class="acc-panel-head">
            <div>
                <h2>Itens do faturamento ({{ count($lines) }})</h2>
                <p>Quantidades, unidades e valores consolidados usados na nota fiscal.</p>
            </div>
        </header>

        <div class="acc-desktop-table">
            <div class="acc-table-wrap acc-table-wrap--always">
                <table class="acc-table">
                    <thead>
                        <tr>
                            <th>Produto</th>
                            <th>Quantidade</th>
                            <th>Unidade</th>
                            <th>Preço</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($lines as $line)
                            <tr>
                                <td><span style="display:inline-flex;align-items:center;gap:.45rem"><x-campo-product-icon :name="data_get($line, 'product.name')" :size="26" /> {{ data_get($line, 'product.name') }}</span></td>
                                <td>{{ number_format((float) data_get($line, 'quantity'), 3, ',', '.') }}</td>
                                <td>{{ data_get($line, 'product.unit') }}</td>
                                <td>R$ {{ number_format((float) data_get($line, 'unit_price'), 4, ',', '.') }}</td>
                                <td><strong>R$ {{ number_format((float) data_get($line, 'gross'), 2, ',', '.') }}</strong></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="acc-mobile-cards">
            @foreach($lines as $line)
                <article class="acc-mcard">
                    <div class="acc-mcard-head">
                        <div style="display:flex;align-items:center;gap:.55rem;min-width:0">
                            <x-campo-product-icon :name="data_get($line, 'product.name')" :size="28" />
                            <div class="min-w-0">
                                <strong>{{ data_get($line, 'product.name') }}</strong>
                                <small>{{ number_format((float) data_get($line, 'quantity'), 3, ',', '.') }} {{ data_get($line, 'product.unit') }}</small>
                            </div>
                        </div>
                        <strong style="font-variant-numeric:tabular-nums;white-space:nowrap">R$ {{ number_format((float) data_get($line, 'gross'), 2, ',', '.') }}</strong>
                    </div>
                    <div class="acc-mcard-grid">
                        <div><span>Preço unitário</span><strong>R$ {{ number_format((float) data_get($line, 'unit_price'), 4, ',', '.') }}</strong></div>
                        <div><span>Unidade</span><strong>{{ data_get($line, 'product.unit') }}</strong></div>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="acc-action-box">
            <div class="acc-detail-grid">
                <div class="acc-detail"><span>Valor bruto do faturamento</span><strong>R$ {{ number_format((float) data_get($snapshot, 'totals.gross'), 2, ',', '.') }}</strong></div>
                <div class="acc-detail"><span>Ajustes</span><strong>R$ {{ number_format((float) data_get($snapshot, 'totals.fees'), 2, ',', '.') }}</strong></div>
                <div class="acc-detail"><span>Valor indicado para emissão</span><strong>R$ {{ number_format((float) $gate['expected_fiscal_amount'], 2, ',', '.') }}</strong></div>
            </div>
            @if($gate['profile']->standard_notes)
                <div class="acc-detail">
                    <span>Instruções para emissão</span>
                    <strong>{{ $gate['profile']->standard_notes }}</strong>
                    <button class="acc-copy" type="button" data-copy="{{ $gate['profile']->standard_notes }}">Copiar</button>
                </div>
            @endif
        </div>
    </section>

    <section class="acc-panel acc-print-control">
        <header class="acc-panel-head">
            <div>
                <h2>Controle de emissão e conferência</h2>
                <p>Preenchimento após a emissão no sistema externo.</p>
            </div>
        </header>
        <div class="acc-panel-body">
            <div class="acc-settings-grid">
                <div class="acc-detail"><span>Número da nota/documento emitido</span><strong>________________________________</strong></div>
                <div class="acc-detail"><span>Data da emissão</span><strong>____/____/________</strong></div>
                <div class="acc-detail"><span>Responsável pela emissão</span><strong>________________________________</strong></div>
                <div class="acc-detail"><span>Conferência</span><strong>☐ Dados conferidos &nbsp; ☐ Correção necessária</strong></div>
                <div class="acc-detail acc-span"><span>Arquivos recebidos</span><strong>☐ PDF &nbsp; ☐ XML &nbsp; ☐ Outro comprovante</strong></div>
                <div class="acc-detail acc-span"><span>Observações</span><strong>________________________________________________________________________________</strong></div>
            </div>
        </div>
    </section>
</main>
@endsection

@push('scripts')
<script>
document.addEventListener('click', async e => {
    const b = e.target.closest('[data-copy]');
    if (!b) return;
    const original = b.textContent;
    try {
        await navigator.clipboard.writeText(b.dataset.copy);
        b.textContent = 'Copiado';
        setTimeout(() => b.textContent = original, 1200);
    } catch {
        const t = document.createElement('textarea');
        t.value = b.dataset.copy;
        document.body.append(t);
        t.select();
        document.execCommand('copy');
        t.remove();
        b.textContent = 'Copiado';
    }
});
</script>
@endpush
