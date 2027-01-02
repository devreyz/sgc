@extends('layouts.campo')

@section('title', 'Registrar Serviço')
@section('page-title', 'Registrar Serviço')
@section('user-role', 'Prestador de Serviço')

@php($bentoNavigation = \App\Support\PortalNavigation::make('provider', 'orders', request()->route('tenant')))

@section('content')
<div class="bento-grid provider-portal">
    <!-- Order Info -->
    <div class="bento-card col-span-4">
        <h2 class="font-bold mb-4 text-xl">Informações da Ordem</h2>
        
        <div class="flex flex-col gap-4">
            <div>
                <div class="text-xs text-muted">Projeto</div>
                <div class="font-semibold">{{ optional($order->project)->title ?? '-' }}</div>
            </div>

            <div>
                <div class="text-xs text-muted">Cliente</div>
                <div class="font-semibold">{{ optional(optional($order->project)->customer)->name ?? '-' }}</div>
            </div>

            <div>
                <div class="text-xs text-muted">Associado</div>
                <div class="font-semibold">{{ optional($order->associate)->name ?? '-' }}</div>
            </div>

            <div>
                <div class="text-xs text-muted">Equipamento</div>
                <div class="font-semibold">{{ $order->equipment->name ?? '-' }}</div>
            </div>

            <div>
                <div class="text-xs text-muted">Data Agendada</div>
                <div class="font-semibold">{{ $order->scheduled_date ? $order->scheduled_date->format('d/m/Y') : '-' }}</div>
            </div>

            <div>
                <div class="text-xs text-muted">Valor Estimado</div>
                <div class="font-semibold text-primary">R$ {{ number_format($order->estimated_value ?? 0, 2, ',', '.') }}</div>
            </div>

            @if($order->description)
            <div>
                <div class="text-xs text-muted">Observações</div>
                <div class="text-sm">{{ $order->description }}</div>
            </div>
            @endif
        </div>
    </div>

    <!-- Work Form -->
    <div class="bento-card col-span-8">
        <h2 class="font-bold mb-4 text-xl">Registrar Serviço Prestado</h2>

        @if ($errors->any())
            <div class="mb-4 provider-notice provider-danger mb-4">
                <p class="text-danger font-semibold mb-2">Erros encontrados:</p>
                <ul class="list-disc ml-6">
                    @foreach ($errors->all() as $error)
                        <li class="text-danger text-sm">{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('provider.work.store', $order->id) }}" enctype="multipart/form-data">
            @csrf

            <div class="form-group">
                <label class="form-label">Data do Serviço *</label>
                <input type="date" name="work_date" class="form-input" value="{{ old('work_date', date('Y-m-d')) }}" required>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="form-group">
                    <label class="form-label">Horas Trabalhadas *</label>
                    <input type="number" name="hours_worked" class="form-input" step="0.5" min="0" value="{{ old('hours_worked') }}" placeholder="Ex: 8.5" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Valor (R$) *</label>
                    <input type="number" name="value" class="form-input" step="0.01" min="0" value="{{ old('value', $order->estimated_value) }}" placeholder="0.00" required>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Descrição do Serviço *</label>
                <textarea name="description" class="form-textarea" required placeholder="Descreva detalhadamente o serviço realizado...">{{ old('description') }}</textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Comprovante (PDF, JPG, PNG - máx 5MB)</label>
                <input type="file" name="receipt_path" class="form-input" accept=".pdf,.jpg,.jpeg,.png">
                <p class="text-xs text-muted mt-2">Envie fotos ou documentos que comprovem o serviço realizado.</p>
            </div>

            <div class="flex flex-wrap gap-4 mt-8">
                <button type="submit" class="btn btn-primary flex-1">
                    ✅ Registrar Serviço
                </button>
                <a href="{{ route('provider.orders') }}" class="btn btn-outline flex-1">
                    ❌ Cancelar
                </a>
            </div>
        </form>
    </div>
</div>
@endsection

