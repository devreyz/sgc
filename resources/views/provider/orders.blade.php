@extends('layouts.campo')

@section('title', 'Ordens de Serviço')
@section('page-title', 'Ordens de Serviço')
@section('user-role', 'Prestador de Serviço')

@php
    $routeTenant = request()->route('tenant');
    $routeSlug = is_string($routeTenant) ? $routeTenant : (is_object($routeTenant) ? ($routeTenant->slug ?? null) : null);
    $tenantSlug = $currentTenant?->slug ?? session('tenant_slug') ?? $routeSlug ?? null;
@endphp

@php $bentoNavigation = \App\Support\PortalNavigation::make('provider', 'orders', $tenantSlug); @endphp

@section('content')
<div class="bento-grid provider-portal">
    @include('dot.shortcuts', ['commands' => ['Agenda de hoje' => 'Minhas ordens de hoje', 'Próxima ordem' => 'Próxima ordem']])

    @if(session('success'))
    <div class="bento-card col-span-full provider-notice provider-success">
        <p class="provider-success provider-value font-medium">✓ {{ session('success') }}</p>
    </div>
    @endif

    <!-- Header -->
    <div class="bento-card col-span-full">
        <div class="flex justify-between items-center flex-wrap gap-4">
            <div>
                <h2 class="font-bold text-2xl">Minhas Ordens de Serviço</h2>
                <p class="text-muted text-sm">{{ $orders->total() }} ordens encontradas</p>
            </div>
            <a href="{{ $tenantSlug ? route('provider.orders.create', ['tenant' => $tenantSlug]) : url('/') }}" class="btn btn-primary">
                <i data-lucide="plus" class="size-4"></i> Nova Ordem
            </a>
        </div>
    </div>

    <!-- Filtros -->
    <div class="bento-card col-span-full">
        <form method="GET" class="flex gap-4 items-center flex-wrap">
            <div class="flex-1 min-w-50">
                <label class="form-label">Status</label>
                <select name="status" class="form-select" onchange="this.form.submit()">
                    <option value="">Todos</option>
                    @foreach(\App\Enums\ServiceOrderStatus::cases() as $s)
                        <option value="{{ $s->value }}" {{ request('status') === $s->value ? 'selected' : '' }}>
                            {{ $s->getLabel() }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="mt-auto">
                <a href="{{ $tenantSlug ? route('provider.orders', ['tenant' => $tenantSlug]) : url('/') }}" class="btn btn-outline">Limpar</a>
            </div>
        </form>
    </div>

    <!-- Tabela -->
    <div class="bento-card col-span-full">
        @if($orders->isEmpty())
            <p class="text-muted">Nenhuma ordem encontrada.</p>
        @else
        <div class="table-container">
            <table class="table">
                <thead>
                    <tr>
                        <th>Número</th>
                        <th>Data</th>
                        <th>Serviço</th>
                        <th>Cliente</th>
                        <th>Local</th>
                        <th>Qtd. Est.</th>
                        <th>Valor Cliente</th>
                        <th>Seu Valor</th>
                        <th>Status</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($orders as $order)
                    <tr>
                        <td class="font-semibold">{{ $order->number }}</td>
                        <td>{{ $order->scheduled_date?->format('d/m/Y') }}</td>
                        <td>
                            <div class="font-semibold">{{ optional($order->service)->name ?? '-' }}</div>
                            <div class="text-xs text-muted">{{ $order->unit }}</div>
                        </td>
                        <td>
                            @if($order->associate_id)
                                {{ optional(optional($order->associate)->user)->name ?? optional($order->associate)->name ?? '-' }}
                            @else
                                @php
                                    $avulsoName = 'Avulso';
                                    if (preg_match('/\[PESSOA AVULSA\]\nNome:\s*(.+)/m', $order->notes ?? '', $m)) {
                                        $avulsoName = trim($m[1]);
                                    }
                                @endphp
                                {{ $avulsoName }}
                                <span class="text-xs text-muted">avulso</span>
                            @endif
                        </td>
                        <td class="text-xs">{{ $order->location }}</td>
                        <td class="text-xs text-muted">
                            @if($order->quantity)
                                {{ number_format($order->quantity, 1, ',', '.') }} {{ $order->unit }}
                            @else
                                -
                            @endif
                        </td>
                        <td class="font-semibold">R$ {{ number_format($order->final_price ?? 0, 2, ',', '.') }}</td>
                        <td class="font-semibold text-primary">R$ {{ number_format($order->provider_payment ?? 0, 2, ',', '.') }}</td>
                        <td>
                            @php
                                $badgeMap = [
                                    'scheduled' => 'badge-info',
                                    'in_progress' => 'badge-warning',
                                    'awaiting_payment' => 'badge-warning',
                                    'completed' => 'badge-success',
                                    'paid' => 'badge-success',
                                    'cancelled' => 'badge-danger',
                                    'billed' => 'badge-secondary',
                                ];
                            @endphp
                            <span class="badge {{ $badgeMap[$order->status->value] ?? 'badge-secondary' }}">
                                {{ $order->status->getLabel() }}
                            </span>
                        </td>
                        <td>
                            <div class="flex gap-2 flex-wrap">
                                <a href="{{ $tenantSlug ? route('provider.orders.show', ['tenant' => $tenantSlug, 'order' => $order->id]) : url('/') }}" class="btn btn-outline text-xs">
                                    Ver
                                </a>
                                @if(in_array($order->status->value, ['scheduled', 'in_progress']))
                                <a href="{{ $tenantSlug ? route('provider.orders.show', ['tenant' => $tenantSlug, 'order' => $order->id]) : url('/') }}#complete" class="btn btn-primary text-xs">
                                    Concluir
                                </a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $orders->appends(request()->query())->links() }}
        </div>
        @endif
    </div>
</div>
@endsection

