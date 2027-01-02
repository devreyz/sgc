@extends('layouts.campo')

@section('title', 'Dashboard')
@section('page-title', 'Dashboard')
@section('user-role', 'Prestador de Serviço')

@php
    // Fallback robusto para slug do tenant: aceita string (route param) ou model (obj)
    $routeTenant = request()->route('tenant');
    $routeSlug = is_string($routeTenant) ? $routeTenant : (is_object($routeTenant) ? ($routeTenant->slug ?? null) : null);
    $tenantSlug = $currentTenant?->slug ?? session('tenant_slug') ?? $routeSlug ?? null;
@endphp

@php $bentoNavigation = \App\Support\PortalNavigation::make('provider', 'dashboard', $tenantSlug); @endphp

@section('content')
<div class="bento-grid provider-portal">
    @include('dot.shortcuts', ['commands' => ['Agenda de hoje' => 'Minhas ordens de hoje', 'Próxima ordem' => 'Próxima ordem']])

   

    <!-- Resumo Financeiro Consolidado -->
    <div class="bento-card col-span-full lg:col-span-8">
        <div class="flex justify-between items-center mb-6 flex-wrap gap-4">
            <h2 class="font-bold text-xl">
                <i data-lucide="wallet" class="size-5 inline align-text-bottom"></i>
                Resumo Financeiro
            </h2>
            <a href="{{ $tenantSlug ? route('provider.financial', ['tenant' => $tenantSlug]) : url('/') }}" class="btn btn-outline text-sm">
                <i data-lucide="arrow-right" class="size-4"></i>
                Ver Detalhes
            </a>
        </div>

        <div class="provider-summary">
            <div class="provider-metric provider-info">
                <div class="text-sm text-ui-secondary mb-2">A Receber</div>
                <div class="provider-metric-value">
                    R$ {{ number_format($stats['pending_receivable'], 2, ',', '.') }}
                </div>
                @if($stats['pending_receivable'] > 0)
                <div class="text-ui-muted mt-1 text-xs">
                    Cliente pagou, aguardando saque
                </div>
                @endif
            </div>

            <div class="provider-metric provider-success">
                <div class="text-sm text-ui-secondary mb-2">Disponível p/ Saque</div>
                <div class="provider-metric-value">
                    R$ {{ number_format($stats['available_withdrawal'], 2, ',', '.') }}
                </div>
                @if($stats['pending_requests'] > 0)
                <div class="text-ui-muted mt-1 text-xs">
                    R$ {{ number_format($stats['pending_requests'], 2, ',', '.') }} em análise
                </div>
                @endif
            </div>

            <div class="provider-metric">
                <div class="text-sm text-ui-secondary mb-2">Total Recebido</div>
                <div class="provider-metric-value">
                    R$ {{ number_format($stats['total_received'], 2, ',', '.') }}
                </div>
                <div class="text-ui-muted mt-1 text-xs">
                    Todos os tempos
                </div>
            </div>
        </div>
    </div>

    <!-- Ações Rápidas -->
    <div class="bento-card col-span-full lg:col-span-4">
        <h2 class="font-bold mb-4 text-lg">Ações Rápidas</h2>
        <div class="flex flex-col gap-3">
            <a href="{{ $tenantSlug ? route('provider.orders.create', ['tenant' => $tenantSlug]) : url('/') }}" class="btn btn-primary w-full justify-center">
                <i data-lucide="plus" class="size-4"></i> Nova Ordem
            </a>
            <a href="{{ $tenantSlug ? route('provider.orders', ['tenant' => $tenantSlug]) : url('/') }}" class="btn btn-outline w-full justify-center">
                <i data-lucide="list" class="size-4"></i> Todas as Ordens
            </a>
            <a href="{{ $tenantSlug ? route('provider.financial', ['tenant' => $tenantSlug]) : url('/') }}" class="btn btn-outline w-full justify-center">
                <i data-lucide="banknote" class="size-4"></i> Solicitar Saque
            </a>
        </div>

        <div class="mt-6 pt-6 border-t border-ui-border">
            <div class="grid grid-cols-2 gap-4 text-center">
                <div>
                    <div class="text-2xl font-bold provider-warning provider-value">{{ $stats['awaiting_payment'] }}</div>
                    <div class="text-xs text-ui-muted">Aguardando Pgto</div>
                </div>
                <div>
                    <div class="text-2xl font-bold text-ui-secondary">{{ $stats['completed_month'] }}</div>
                    <div class="text-xs text-ui-muted">Concluídas (mês)</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Agenda de Ordens Agendadas -->
    @if(!$upcomingOrders->isEmpty())
    <div class="bento-card col-span-full">
        <h2 class="font-bold mb-4 text-xl">
            <i data-lucide="calendar-days" class="size-5 inline align-text-bottom"></i>
            Agenda (Próximos 30 dias)
        </h2>

        <div class="grid gap-4">
            @php
                $groupedOrders = $upcomingOrders->groupBy(fn($o) => $o->scheduled_date->format('Y-m-d'));
            @endphp

            @foreach($groupedOrders as $date => $ordersOnDate)
                @php
                    $dateObj = \Carbon\Carbon::parse($date);
                    $isToday = $dateObj->isToday();
                    $isTomorrow = $dateObj->isTomorrow();
                @endphp
                
                <div class="provider-notice provider-success mb-4">
                    <div class="flex justify-between items-start mb-3 flex-wrap gap-2">
                        <div>
                            <div class="font-bold text-lg text-ui-text">
                                {{ $dateObj->format('d/m/Y') }} · {{ ucfirst($dateObj->locale('pt_BR')->translatedFormat('l')) }}
                            </div>
                            @if($isToday)
                                <span class="badge badge-success mt-1">HOJE</span>
                            @elseif($isTomorrow)
                                <span class="badge badge-warning mt-1">AMANHÃ</span>
                            @else
                                <div class="text-ui-muted mt-1 text-sm">
                                    {{ $dateObj->diffForHumans() }}
                                </div>
                            @endif
                        </div>
                        <div class="text-sm text-ui-secondary font-semibold">
                            {{ $ordersOnDate->count() }} {{ $ordersOnDate->count() === 1 ? 'ordem' : 'ordens' }}
                        </div>
                    </div>

                    <div class="grid gap-3">
                        @foreach($ordersOnDate as $order)
                            <div class="flex justify-between items-center p-3 bg-ui-soft rounded-ui gap-4 flex-wrap">
                                <div class="flex-1 min-w-50">
                                    <div class="flex items-center gap-2 mb-1">
                                        @if($order->start_time)
                                            <span class="font-bold provider-info provider-value text-sm">
                                                {{ \Carbon\Carbon::parse($order->start_time)->format('H:i') }}
                                            </span>
                                        @endif
                                        <span class="font-semibold text-ui-text">
                                            {{ $order->service->name ?? '-' }}
                                        </span>
                                    </div>
                                    <div class="text-sm text-ui-secondary">
                                        Cliente: {{ $order->associate ? (optional($order->associate->user)->name ?? $order->associate->property_name ?? "#{$order->associate->id}") : 'Avulso' }}
                                    </div>
                                    @if($order->location)
                                        <div class="text-ui-muted mt-1 text-xs">
                                            <i data-lucide="map-pin" class="undefined inline align-text-bottom"></i>
                                            {{ $order->location }}
                                        </div>
                                    @endif
                                </div>
                                <a href="{{ $tenantSlug ? route('provider.orders.show', ['tenant' => $tenantSlug, 'order' => $order->id]) : url('/') }}" class="btn btn-outline text-sm">
                                    Ver Detalhes
                                </a>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @else
        <div class="bento-card col-span-full">
            <div class="text-center p-8">
                <i data-lucide="calendar-x" class="size-12 text-ui-muted mx-auto mb-4"></i>
                <p class="text-ui-muted">Nenhuma ordem agendada para os próximos 30 dias</p>
                <a href="{{ $tenantSlug ? route('provider.orders.create', ['tenant' => $tenantSlug]) : url('/') }}" class="btn btn-primary mt-4">
                    <i data-lucide="plus" class="size-4"></i> Criar Nova Ordem
                </a>
            </div>
        </div>
    @endif

    <!-- Ordens Recentes -->
    @if(!$recentOrders->isEmpty())
    <div class="bento-card col-span-full">
        <h2 class="font-bold mb-4 text-xl">
            <i data-lucide="history" class="size-5 inline align-text-bottom"></i>
            Atividade Recente
        </h2>

        <div class="table-container">
            <table class="table">
                <thead>
                    <tr>
                        <th>Número</th>
                        <th>Data</th>
                        <th>Serviço</th>
                        <th>Cliente</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                @foreach($recentOrders as $order)
                    <tr>
                        <td class="font-semibold">{{ $order->number }}</td>
                        <td>{{ $order->scheduled_date?->format('d/m/Y') ?? '-' }}</td>
                        <td>{{ optional($order->service)->name ?? '-' }}</td>
                        <td>
                            @if($order->associate_id)
                                {{ optional($order->associate->user)->name ?? $order->associate->property_name ?? "#{$order->associate->id}" }}
                            @else
                                Avulso
                            @endif
                        </td>
                        <td>
                            <span class="badge badge-{{ $order->status->value }}">
                                {{ $order->status->getLabel() }}
                            </span>
                        </td>
                        <td>
                            <a href="{{ $tenantSlug ? route('provider.orders.show', ['tenant' => $tenantSlug, 'order' => $order->id]) : url('/') }}" class="btn btn-outline text-xs">
                                Ver
                            </a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection

