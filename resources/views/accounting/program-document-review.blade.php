@extends('layouts.campo')

@section('title', 'Conferência documental')
@section('page-title', 'Conferência documental')
@section('page-subtitle', $tenant->name)
@section('user-role', 'Contabilidade')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('accounting', 'program-documents', $tenant->slug);
    $isInvoice = $snapshot['source'] === 'xml';
    $format = $isInvoice ? 'XML' : 'PDF';
    $externalProducts = collect($snapshot['external']['rows'])->unique(fn ($row) => ($row['code'] ?? '')."\n".$row['product']);
    $localProducts = collect($snapshot['report']['members'])->pluck('rows')->collapse()->unique('product_id')->sortBy('product');
    $labels = ['matched' => 'Coincidente', 'divergent' => 'Divergência', 'ambiguous' => 'Produto ambíguo', 'identity_mismatch' => 'CPF inválido', 'missing_external' => 'Ausente no '.$format, 'missing_internal' => 'Ausente no Sinorb'];
    $badgeClass = static fn (string $status): string => match ($status) {
        'matched' => 'acc-badge-success',
        'divergent', 'ambiguous' => 'acc-badge-warning',
        'identity_mismatch', 'missing_external', 'missing_internal' => 'acc-badge-danger',
        default => '',
    };
    $display = static function ($value) {
        if (is_array($value)) {
            $scale = max(4, strlen(rtrim(explode('.', $value['quantity'], 2)[1] ?? '', '0')));
            return \App\Services\Documents\ProgramDeliveryReport::decimal($value['quantity'], $scale).' '.$value['unit']
                .' · R$ '.\App\Services\Documents\ProgramDeliveryReport::decimal($value['gross'], 2);
        }
        return $value !== null && $value !== '' ? (string) $value : '—';
    };
@endphp

@push('styles')
    @vite('resources/css/accounting-portal.css')
@endpush

@section('content')
<main class="acc-shell">
    <header class="acc-topbar acc-topbar--stack">
        <div class="acc-hero-row">
            <div class="acc-heading">
                <p class="acc-eyebrow">Conferência documental</p>
                <h1>{{ $document->title }}</h1>
                <p>{{ $isInvoice ? 'Nota '.$snapshot['external']['number'].' · série '.$snapshot['external']['series'] : $snapshot['external']['cpr'] }}</p>
            </div>
            <div class="acc-inline-actions">
                <a class="acc-button" href="{{ route('accounting.program-documents.index', $tenant->slug) }}">
                    <i class="ph ph-arrow-left" aria-hidden="true"></i> Documentos
                </a>
                <a class="acc-button acc-button-accent" href="{{ route('accounting.program-documents.file', [$tenant->slug, $document->id]) }}">
                    <i class="ph ph-download-simple" aria-hidden="true"></i> Baixar {{ $format }} original
                </a>
            </div>
        </div>
        <div class="acc-hero-kpis">
            <div class="acc-hero-kpi">
                <span>Documento</span>
                <strong>{{ $isInvoice ? 'NF '.$snapshot['external']['number'].' / '.$snapshot['external']['series'] : $snapshot['external']['cpr'] }}</strong>
            </div>
            <div class="acc-hero-kpi">
                <span>Coincidentes</span>
                <strong>{{ $matched }}</strong>
            </div>
            <div class="acc-hero-kpi">
                <span>Divergências</span>
                <strong>{{ $differences }}</strong>
            </div>
            <div class="acc-hero-kpi">
                <span>Status</span>
                <strong>{{ match ($document->status) { 'approved' => 'Aprovada', 'cancelled' => 'Cancelada', default => 'Em revisão' } }}</strong>
            </div>
        </div>
    </header>

    @if($errors->any())<div class="acc-error" role="alert">{{ $errors->first() }}</div>@endif
    @if(session('status'))<div class="acc-alert" role="status">{{ session('status') }}</div>@endif

    <section class="acc-panel">
        <div class="acc-state-strip">
            <div class="acc-state-item">
                <span>Documento</span>
                <strong>{{ $isInvoice ? 'Nota '.$snapshot['external']['number'].' · série '.$snapshot['external']['series'] : $snapshot['external']['cpr'] }}</strong>
            </div>
            <div class="acc-state-item">
                <span>Coincidentes</span>
                <strong>{{ $matched }}</strong>
            </div>
            <div class="acc-state-item">
                <span>Divergências</span>
                <strong>{{ $differences }}</strong>
            </div>
            <div class="acc-state-item">
                <span>Status</span>
                <strong>{{ match ($document->status) { 'approved' => 'Aprovada', 'cancelled' => 'Cancelada', default => 'Em revisão' } }}</strong>
            </div>
        </div>
        <div class="acc-panel-body grid gap-3">
            @if($isInvoice)
                <p class="acc-help">{{ $snapshot['external']['issuer']['name'] }} → {{ $snapshot['external']['recipient']['name'] }}</p>
                <p class="acc-help">Conferência interna. A situação fiscal deve ser consultada na SEFAZ.</p>
            @elseif(filled($snapshot['external']['delivery_code']))
                <p class="acc-help">Código da entrega {{ $snapshot['external']['delivery_code'] }}</p>
            @endif
            @if(! $isInvoice && filled($snapshot['external']['organization'] ?? null))
                <p class="acc-help">{{ $snapshot['external']['organization'] }}</p>
            @endif

            @if($document->status === 'approved')
                <div class="acc-alert" role="status">Conferência aprovada.</div>
            @elseif($document->status === 'cancelled')
                <div class="acc-error" role="status">Conferência cancelada · {{ $document->document_settings['reason'] }}</div>
            @elseif($canManage && $differences === 0)
                <form method="POST" action="{{ route('accounting.program-documents.approve', [$tenant->slug, $document->id]) }}">
                    @csrf
                    <button class="acc-button acc-button-primary" type="submit">
                        <i class="ph ph-check-circle" aria-hidden="true"></i> Aprovar conferência
                    </button>
                </form>
            @endif

            @if($canManage && $document->status === 'review' && $differences > 0)
                <details class="acc-disclosure">
                    <summary><i class="ph ph-link" aria-hidden="true"></i> Relacionar produto do {{ $format }} ao Sinorb</summary>
                    <div class="acc-disclosure-body">
                        <form method="POST" class="grid gap-3" action="{{ route('accounting.program-documents.map-product', [$tenant->slug, $document->id]) }}">
                            @csrf
                            <label class="acc-field">
                                <span>Produto no {{ $format }}</span>
                                <select class="acc-select" name="external_row" required>
                                    @foreach($externalProducts as $index => $line)<option value="{{ $index }}">{{ $line['product'] }} {{ isset($line['code']) ? '· '.$line['code'] : '' }}</option>@endforeach
                                </select>
                            </label>
                            <label class="acc-field">
                                <span>Produto no projeto</span>
                                <select class="acc-select" name="product_id" required>
                                    @foreach($localProducts as $line)<option value="{{ $line['product_id'] }}">{{ $line['product'] }} · #{{ $line['product_id'] }}</option>@endforeach
                                </select>
                            </label>
                            <label class="acc-field">
                                <span>Motivo</span>
                                <input class="acc-input" name="reason" maxlength="500" required>
                            </label>
                            <div>
                                <button class="acc-button acc-button-primary" type="submit">Salvar vínculo</button>
                            </div>
                        </form>
                    </div>
                </details>
            @endif

            @if(!empty($snapshot['product_mapping_history']))
                <details class="acc-disclosure">
                    <summary><i class="ph ph-clock-counter-clockwise" aria-hidden="true"></i> Histórico de vínculos de produtos</summary>
                    <div class="acc-disclosure-body">
                        <ul class="acc-simple-list">
                            @foreach(array_reverse($snapshot['product_mapping_history']) as $entry)
                                <li class="acc-simple-item"><strong>{{ $entry['external_name'] }} → {{ $entry['internal_name'] }}</strong><span>{{ $entry['reason'] }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                </details>
            @endif

            @if($canManage && in_array($document->status, ['review', 'approved'], true))
                <details class="acc-disclosure">
                    <summary><i class="ph ph-x-circle" aria-hidden="true"></i> Cancelar conferência</summary>
                    <div class="acc-disclosure-body">
                        <form class="grid gap-3" method="POST" action="{{ route('accounting.program-documents.cancel', [$tenant->slug, $document->id]) }}">
                            @csrf
                            <label class="acc-field">
                                <span>Motivo</span>
                                <input class="acc-input" name="reason" maxlength="500" required>
                            </label>
                            <div>
                                <button type="submit" class="acc-button acc-button-danger">Confirmar cancelamento</button>
                            </div>
                        </form>
                    </div>
                </details>
            @endif
        </div>
    </section>

    <nav class="acc-filter-pills" aria-label="Filtrar resultado">
        @foreach(['all' => 'Todos', 'differences' => 'Divergências', 'matched' => 'Coincidentes'] as $key => $label)
            <a class="acc-filter-pill" @if($key === $filter) aria-current="page" @endif href="{{ route('accounting.program-documents.review', [$tenant->slug, $document->id, 'filter' => $key]) }}">{{ $label }}</a>
        @endforeach
    </nav>

    <section class="acc-panel">
        <div class="acc-desktop-table">
            <div class="acc-table-wrap acc-table-wrap--always">
                <table class="acc-table">
                    <thead><tr><th>Registro</th><th>Sinorb</th><th>{{ $format }}</th><th>Resultado</th></tr></thead>
                    <tbody>
                    @forelse($results as $item)
                        <tr>
                            <th scope="row">
                                <strong>{{ $item['label'] }}</strong>
                                @if(! $isInvoice && is_array($item['expected'] ?? $item['actual']) && isset(($item['expected'] ?? $item['actual'])['cpf']))
                                    <small class="block">CPF {{ \App\Support\DocumentMask::forDisplay(($item['expected'] ?? $item['actual'])['cpf']) }}</small>
                                @endif
                                @if(!empty($item['expected']['distribution_ids']) && is_array($item['expected']))<small class="block">Distribuições {{ implode(', ', $item['expected']['distribution_ids']) }}</small>@endif
                                @if(!empty($item['actual']['sources']) && is_array($item['actual']))
                                    <small class="block">{{ $format }} · {{ implode(', ', $item['actual']['sources']) }}</small>
                                @endif
                            </th>
                            <td>{{ $display($item['expected']) }}</td>
                            <td>{{ $display($item['actual']) }}</td>
                            <td><span class="acc-badge {{ $badgeClass($item['status']) }}">{{ $labels[$item['status']] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><div class="acc-empty">Nenhum registro para este filtro.</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="acc-mobile-cards">
            @forelse($results as $item)
                <article class="acc-mcard">
                    <div class="acc-mcard-head">
                        <div class="min-w-0">
                            <strong>{{ $item['label'] }}</strong>
                            @if(! $isInvoice && is_array($item['expected'] ?? $item['actual']) && isset(($item['expected'] ?? $item['actual'])['cpf']))
                                <small>CPF {{ \App\Support\DocumentMask::forDisplay(($item['expected'] ?? $item['actual'])['cpf']) }}</small>
                            @endif
                        </div>
                        <span class="acc-badge {{ $badgeClass($item['status']) }}">{{ $labels[$item['status']] }}</span>
                    </div>
                    <div class="acc-mcard-grid">
                        <div><span>Sinorb</span><strong>{{ $display($item['expected']) }}</strong></div>
                        <div><span>{{ $format }}</span><strong>{{ $display($item['actual']) }}</strong></div>
                    </div>
                </article>
            @empty
                <div class="acc-empty-box">
                    <i class="ph-duotone ph-magnifying-glass" aria-hidden="true"></i>
                    <strong>Nenhum registro para este filtro</strong>
                </div>
            @endforelse
        </div>
        @if($results->hasPages())
            <div class="acc-pagination">{{ $results->links('vendor.pagination.bento') }}</div>
        @endif
    </section>
</main>
@endsection
