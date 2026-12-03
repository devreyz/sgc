@extends('layouts.campo')

@section('title', 'Meus serviços')
@section('page-title', 'Meus serviços')
@section('user-role', 'Associado')

@include('associate._campo')

@push('styles')
<style>
    .member-service-payment { border-top: 1px solid var(--member-line); }
    .member-service-amounts { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .member-service-amounts .member-metric { background: var(--member-soft); }
    .member-service-amounts .member-metric.is-due { background: var(--ui-color-warning-soft); }
    .member-service-paid { color: var(--ui-color-success-strong); }
    @media (max-width: 359px) { .member-service-amounts { grid-template-columns: 1fr; } }
</style>
@endpush

@section('content')
<main class="member-page ui-page">
    @include('associate._heading', ['headingTitle' => 'Serviços recebidos', 'headingIcon' => 'ph-briefcase', 'headingDescription' => 'Acompanhe seus atendimentos e os pagamentos de cada serviço.'])

    <div class="grid gap-3 md:grid-cols-2" aria-label="Histórico de serviços">
        @forelse($services as $service)
            <article class="member-panel grid content-start gap-3">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0 break-words">
                        <p class="text-xs">OS {{ $service['number'] }}</p>
                        <h2>{{ $service['name'] }}</h2>
                    </div>
                    <span class="member-chip">{{ $service['state'] }}</span>
                </div>
                <div class="min-w-0 break-words text-sm">
                    @if($service['date'])<p>{{ $service['date_label'] }} {{ $service['date'] }}</p>@endif
                    @if($service['provider'])<p>Prestador {{ $service['provider'] }}</p>@endif
                    @if($service['quantity'] !== null)
                        <p>Quantidade {{ rtrim(rtrim(number_format((float) $service['quantity'], 4, ',', '.'), '0'), ',') }} {{ $service['unit'] }}</p>
                    @endif
                </div>
                <div class="member-service-payment grid gap-2 pt-3">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                        <span>Pagamento</span>
                        <strong @class(['member-service-paid' => $service['payment'] === 'Pago'])>{{ $service['payment'] }}</strong>
                    </div>
                    @if($service['amounts'])
                        <dl class="member-service-amounts grid gap-2">
                            @foreach(['total' => 'Valor do serviço', 'paid' => 'Total pago', 'due' => 'Em aberto'] as $key => $label)
                                <div @class(['member-metric rounded-lg p-2', 'is-due' => $key === 'due' && $service['is_due']])>
                                    <dt>{{ $label }}</dt>
                                    <dd class="tabular-nums">R$ {{ number_format($service['amounts'][$key] / 100, 2, ',', '.') }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                </div>
            </article>
        @empty
            <p class="member-panel md:col-span-2">Você ainda não tem serviços registrados nesta organização.</p>
        @endforelse
    </div>
    @if($services->hasPages())
        <nav class="member-actions justify-between" aria-label="Páginas do histórico de serviços">
            @if($services->previousPageUrl())
                <a class="member-button member-button--quiet" href="{{ $services->previousPageUrl() }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Anterior</a>
            @endif
            @if($services->nextPageUrl())
                <a class="member-button member-button--quiet ml-auto" href="{{ $services->nextPageUrl() }}">Próxima <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
            @endif
        </nav>
    @endif
</main>
@endsection
