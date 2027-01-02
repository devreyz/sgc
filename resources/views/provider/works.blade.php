@extends('layouts.campo')

@section('title', 'Histórico de Serviços')
@section('page-title', 'Meus Serviços')
@section('user-role', 'Prestador de Serviço')

@php($bentoNavigation = \App\Support\PortalNavigation::make('provider', 'orders', request()->route('tenant')))

@section('content')
<div class="bento-grid provider-portal">
    <!-- Filters -->
    <div class="bento-card col-span-full">
        <form method="GET" class="flex gap-4 items-center flex-wrap">
            <div class="flex-1 min-w-50">
                <label class="form-label">Data Inicial</label>
                <input type="date" name="start_date" class="form-input" value="{{ request('start_date') }}">
            </div>
            <div class="flex-1 min-w-50">
                <label class="form-label">Data Final</label>
                <input type="date" name="end_date" class="form-input" value="{{ request('end_date') }}">
            </div>
            <div class="mt-auto flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary">Filtrar</button>
                <a href="{{ route('provider.works') }}" class="btn btn-outline">Limpar</a>
            </div>
        </form>
    </div>

    <!-- Total Value -->
    <div class="bento-card col-span-full">
        <div class="stat-card">
            <div class="stat-label">Valor Total do Período</div>
            <div class="stat-value text-primary">R$ {{ number_format($totalValue, 2, ',', '.') }}</div>
        </div>
    </div>

    <!-- Works Table -->
    <div class="bento-card col-span-full">
        <h2 class="font-bold mb-4 text-xl">Histórico de Serviços ({{ $works->total() }})</h2>

        @if($works->count() > 0)
            <div class="table-container">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Ordem de Serviço</th>
                            <th>Descrição</th>
                            <th>Horas</th>
                            <th>Valor</th>
                            <th>Comprovante</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($works as $work)
                        <tr>
                            <td>{{ $work->work_date->format('d/m/Y') }}</td>
                            <td>
                                @if($work->serviceOrder)
                                    <div class="font-semibold">{{ $work->serviceOrder->project->title ?? '-' }}</div>
                                    <div class="text-xs text-muted">{{ $work->serviceOrder->equipment->name ?? '-' }}</div>
                                @else
                                    -
                                @endif
                            </td>
                            <td>
                                <div class="text-sm">{{ Str::limit($work->description, 80) }}</div>
                            </td>
                            <td>{{ $work->hours_worked }}h</td>
                            <td class="font-semibold text-success">R$ {{ number_format($work->value, 2, ',', '.') }}</td>
                            <td>
                                @if($work->receipt_path)
                                    <a href="{{ Storage::url($work->receipt_path) }}" target="_blank" class="text-ui-primary text-sm underline">
                                        📎 Ver
                                    </a>
                                @else
                                    <span class="text-xs text-muted">-</span>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            @if($works->hasPages())
                <div class="mt-6 flex justify-center">
                    {{ $works->links() }}
                </div>
            @endif
        @else
            <div class="text-center p-12">
                <p class="text-muted text-lg">Nenhum serviço registrado no período.</p>
                <p class="text-muted text-sm mt-2">Comece registrando serviços nas suas ordens.</p>
                <a href="{{ route('provider.orders') }}" class="btn btn-primary mt-4">
                    Ver Ordens de Serviço
                </a>
            </div>
        @endif
    </div>
</div>
@endsection

