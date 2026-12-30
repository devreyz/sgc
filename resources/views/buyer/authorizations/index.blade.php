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
<main class="buyer-page">
    <header class="bp-hero">
        <div class="bp-hero-row">
            <div>
                <span class="bp-eyebrow"><i class="ph-fill ph-seal-check" aria-hidden="true"></i> Aprovação de cobranças</span>
                <h1>Cobranças para análise</h1>
                <p>Consulte e responda às versões de faturamento enviadas para sua organização.</p>
            </div>
        </div>
    </header>

    <section class="bp-panel">
        @if($organizations->count() > 1)
            <nav style="display:flex;gap:.45rem;overflow-x:auto;padding-bottom:.2rem" aria-label="Organização representada">
                @foreach($organizations as $availableOrganization)
                    <a class="bp-btn {{ $availableOrganization->is($organization) ? 'bp-btn--primary' : '' }}" style="min-height:34px;padding:0 11px;font-size:.78rem" href="{{ route('buyer.authorizations.index', ['tenant' => $tenantSlug, 'organization' => $availableOrganization->id]) }}">{{ $availableOrganization->short_name ?: $availableOrganization->name }}</a>
                @endforeach
            </nav>
        @endif

        <div class="bp-grid-cards">
            @forelse($rounds as $round)
                <a class="bp-item" style="flex-direction:column;align-items:stretch" href="{{ route('buyer.authorizations.show', ['tenant' => $tenantSlug, 'billingAuthorization' => $round->id]) }}">
                    <div style="display:flex;justify-content:space-between;gap:.6rem;align-items:flex-start">
                        <div>
                            <strong>{{ $round->receipt?->formatted_number }} · versão {{ $round->sequence }}</strong>
                            <small>{{ $round->receipt?->project?->title }}</small>
                        </div>
                        <span class="bp-badge is-info">{{ $round->status->label() }}</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;align-items:baseline;padding-top:.45rem;border-top:1px solid var(--bp-line);font-size:.82rem">
                        <span style="color:var(--bp-muted)">{{ $round->sent_at?->format('d/m/Y H:i') }}</span>
                        <strong style="font-size:1rem;font-variant-numeric:tabular-nums">R$ {{ number_format((float) data_get($round->snapshot, 'totals.net', 0), 2, ',', '.') }}</strong>
                    </div>
                </a>
            @empty
                <p style="color:var(--bp-muted);font-size:.88rem">Nenhuma cobrança foi enviada para análise.</p>
            @endforelse
        </div>
        {{ $rounds->links('vendor.pagination.bento') }}
    </section>
</main>
@endsection
