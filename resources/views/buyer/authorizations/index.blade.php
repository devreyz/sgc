@extends('layouts.campo')

@section('title', 'Autorizações')
@section('page-title', 'Autorizações')
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'authorizations', $tenantSlug);
@endphp

@include('buyer._campo')

@section('content')
<main class="cx-page buyer-page">
    <x-campo.hero
        eyebrow="Aprovação de cobranças"
        eyebrow-icon="seal-check"
        title="Cobranças para análise"
        subtitle="Consulte e responda às versões de faturamento enviadas pela fornecedora para sua organização."
    />

    <x-campo.stat-strip>
        <x-campo.stat label="Pendentes" :value="$stats['pending'] ?? 0" icon="hourglass-medium" :tone="($stats['pending'] ?? 0) > 0 ? 'warning' : 'neutral'" />
        <x-campo.stat label="Autorizadas" :value="$stats['authorized'] ?? 0" icon="seal-check" tone="success" />
        <x-campo.stat label="Correções" :value="$stats['correction'] ?? 0" icon="warning-circle" tone="danger" />
        <x-campo.stat label="Total enviadas" :value="$stats['total'] ?? 0" icon="files" tone="info" />
    </x-campo.stat-strip>

    <x-campo.card title="Versões enviadas" icon="seal-check" tone="emerald">
        @if($organizations->count() > 1)
            <nav style="display:flex;gap:.45rem;overflow-x:auto;padding-bottom:.2rem" aria-label="Organização representada">
                @foreach($organizations as $availableOrganization)
                    <a class="cx-btn cx-btn--sm cx-btn--pill {{ $availableOrganization->is($organization) ? 'cx-btn--primary' : '' }}" href="{{ route('buyer.authorizations.index', ['tenant' => $tenantSlug, 'organization' => $availableOrganization->id]) }}">{{ $availableOrganization->short_name ?: $availableOrganization->name }}</a>
                @endforeach
            </nav>
        @endif

        <div class="cx-grid-cards">
            @forelse($rounds as $round)
                @php
                    $rTone = match ($round->status->value) {
                        'authorized' => 'success',
                        'sent' => 'warning',
                        'correction_requested', 'invalidated', 'cancelled' => 'danger',
                        default => 'info',
                    };
                @endphp
                <a class="cx-card-item" href="{{ route('buyer.authorizations.show', ['tenant' => $tenantSlug, 'billingAuthorization' => $round->id]) }}">
                    <div class="cx-card-item-head">
                        <div class="min-w-0">
                            <strong>{{ $round->receipt?->formatted_number }} · versão {{ $round->sequence }}</strong>
                            <small>{{ $round->receipt?->project?->title }}</small>
                        </div>
                        <x-campo.pill :tone="$rTone" dot>{{ $round->status->label() }}</x-campo.pill>
                    </div>
                    <div class="cx-card-item-foot">
                        <span>{{ $round->sent_at?->format('d/m/Y H:i') }}</span>
                        <span class="cx-row-value">R$ {{ number_format((float) data_get($round->snapshot, 'totals.net', 0), 2, ',', '.') }}</span>
                    </div>
                </a>
            @empty
                <x-campo.callout
                    style="grid-column:1/-1"
                    icon="info"
                    tone="info"
                    title="Nenhuma cobrança foi enviada para análise ainda"
                    text="Quando a equipe contábil da fornecedora fechar um faturamento e enviá-lo para conferência, ele aparecerá aqui para aprovação formal. Enquanto isso, acompanhe entregas, notas fiscais recebidas e pagamentos em Faturas."
                >
                    <x-slot:actions>
                        <a class="cx-btn cx-btn--primary cx-btn--pill" href="{{ route('buyer.billings.index', ['tenant' => $tenantSlug]) }}">Ver faturas</a>
                    </x-slot:actions>
                </x-campo.callout>
            @endforelse
        </div>
        {{ $rounds->links('vendor.pagination.bento') }}
    </x-campo.card>
</main>
@endsection
