@extends('layouts.campo')

@section('title', 'Negociação de cobranças')
@section('page-title', 'Negociação de cobranças')
@section('user-role', 'Financeiro')

@php
    $tenantSlug = $tenant->slug;
    $bentoNavigation = \App\Support\PortalNavigation::make('services', 'agreements', $tenantSlug);
    $listUrl = route('services.management.agreements', $tenantSlug);
    $createUrl = route('services.management.agreements.create', $tenantSlug);
    $previousUrl = $previous ? route('services.management.agreements.show', [$tenantSlug, $previous]) : null;
    $orderUrl = $origin && auth()->user()->checkPermissionTo('view_service_management')
        ? route('services.management.show', [$tenantSlug, $origin]) : null;
    $status = fn ($record) => match ($record->plan?->status ?? $record->status) {
        'active' => 'Em aberto', 'completed' => 'Quitado', 'superseded' => 'Renegociado', 'cancelled' => 'Cancelado', default => 'Sem cronograma',
    };
    $money = fn ($amount) => 'R$ '.number_format((float) $amount, 2, ',', '.');
    $canPay = auth()->user()->checkPermissionTo('manage_service_receivables');
    $canReverse = auth()->user()->checkPermissionTo('reverse_service_payment');
    $uuid = fn () => (string) \Illuminate\Support\Str::uuid();
@endphp
@section('content')
@include('services._campo-style')

<div class="services-campo billing-workspace" id="service-billing">
    <header class="billing-card billing-stack">
        @if($orderUrl || $creating || $agreement)
            <a href="{{ $orderUrl ?? $previousUrl ?? $listUrl }}" class="billing-muted"><i class="ph ph-arrow-left" aria-hidden="true"></i> {{ $orderUrl ? 'Voltar à '.$origin->number : ($previousUrl ? 'Voltar ao acordo anterior' : 'Voltar aos acordos') }}</a>
        @endif
        <div class="billing-actions justify-between">
            <div>
                @if($agreement)<p class="billing-muted">{{ $agreement->number }} · {{ $status($agreement) }}</p>@endif
                <h1>{{ $agreement ? (data_get($agreement->terms_snapshot, 'party.name') ?: 'Beneficiário') : ($previous ? 'Renegociar saldo' : ($creating ? 'Negociar cobrança' : 'Acordos de cobrança')) }}</h1>
                @if($creating)<p class="billing-muted">{{ $tenant->name }}</p>@endif
            </div>
            @if(! $creating && ! $agreement)
                <a href="{{ $createUrl }}" class="billing-button primary" data-next-agreement><i class="ph ph-plus" data-next-icon aria-hidden="true"></i> Nova negociação</a>
            @endif
        </div>
    </header>

    @if(session('success'))
        <p class="billing-card" role="status">{{ session('success') }}
            @if(session('received_payment_id') && $canPay)
                <a data-sgc-pdf class="underline" href="{{ route('services.management.payments.receipt', [$tenantSlug, session('received_payment_id'), 'inline' => 1]) }}">Abrir recibo</a>
            @endif
        </p>
    @endif
    @if($errors->any())
        <ul class="billing-card billing-error" role="alert">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif

    @if($creating)
        @include('services._agreement-create')
    @elseif($agreement)
        @include('services._agreement-detail')
    @else
        <section class="billing-card billing-stack" aria-label="Acordos registrados">
            @forelse($agreements as $record)
                <a class="billing-row" href="{{ route('services.management.agreements.show', [$tenantSlug, $record]) }}" data-next-agreement>
                    <span>
                        <strong>{{ data_get($record->terms_snapshot, 'party.name') ?: 'Beneficiário' }}</strong>
                        <span class="billing-muted block">{{ $record->number }} · {{ $record->created_at?->format('d/m/Y') }}</span>
                    </span>
                    <span class="billing-muted">{{ $status($record) }}</span>
                    <strong>{{ $money($record->negotiated_amount) }} <i class="ph ph-caret-right" data-next-icon aria-hidden="true"></i></strong>
                </a>
            @empty
                <p>Nenhuma negociação registrada.</p>
            @endforelse
            @if($agreements->hasPages())
                <nav class="billing-actions justify-between" aria-label="Páginas de acordos">
                    @if($agreements->previousPageUrl())<a class="billing-button" href="{{ $agreements->previousPageUrl() }}">Anterior</a>@endif
                    <span class="billing-muted">Página {{ $agreements->currentPage() }} de {{ $agreements->lastPage() }}</span>
                    @if($agreements->nextPageUrl())<a class="billing-button" href="{{ $agreements->nextPageUrl() }}">Próxima</a>@endif
                </nav>
            @endif
        </section>
    @endif
</div>
<script>
(() => {
    const root = document.getElementById('service-billing');
    root.addEventListener('click', (event) => {
        const open = event.target.closest('[data-billing-open]');
        if (open) document.getElementById(open.dataset.billingOpen)?.showModal();
        const close = event.target.closest('[data-billing-close]');
        if (close) close.closest('dialog').close();
        const next = event.target.closest('[data-next-agreement]');
        if (next) {
            next.setAttribute('aria-busy', 'true');
            const icon = next.querySelector('[data-next-icon]');
            icon.dataset.previousClass = icon.className;
            icon.className = 'ph ph-circle-notch animate-spin';
        }
    });
    root.addEventListener('submit', (event) => {
        if (event.defaultPrevented || !event.submitter || !event.target.matches('[data-billing-submit]')) return;
        event.submitter.dataset.previousLabel = event.submitter.textContent;
        event.submitter.disabled = true;
        event.submitter.textContent = 'Salvando…';
        event.target.setAttribute('aria-busy', 'true');
    });
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        root.querySelectorAll('[aria-busy=true]').forEach(element => element.removeAttribute('aria-busy'));
        root.querySelectorAll('[data-previous-class]').forEach(icon => icon.className = icon.dataset.previousClass);
        root.querySelectorAll('[data-previous-label]').forEach(button => {
            button.disabled = false;
            button.textContent = button.dataset.previousLabel;
        });
    });
})();
</script>
@endsection
