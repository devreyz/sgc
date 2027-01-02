@extends('layouts.campo')

@section('title', 'Solicitar Pagamento')
@section('page-title', 'Solicitar Pagamento')
@section('user-role', 'Prestador de Serviço')

@php($bentoNavigation = \App\Support\PortalNavigation::make('provider', 'financial', $currentTenant->slug ?? request()->route('tenant')))

@section('content')

<div class="bento-grid provider-portal">

    <!-- Header -->
    <div class="bento-card col-span-full">
        <div class="flex justify-between items-center flex-wrap gap-4">
            <div>
                <h2 class="font-bold text-2xl">Solicitar Pagamento</h2>
                <p class="text-muted text-sm">Ordem #{{ $order->number }}</p>
            </div>
            <a href="{{ route('provider.orders.show', ['tenant' => $currentTenant->slug, 'order' => $order->id]) }}" class="btn btn-outline">← Voltar</a>
        </div>
    </div>

    @if($existingRequest)
    <!-- Alerta de solicitação pendente -->
    <div class="bento-card col-span-full provider-notice provider-warning">
        <div class="flex gap-4 items-start">
            <i data-lucide="alert-triangle" class="size-6 shrink-0 provider-value"></i>
            <div>
                <p class="provider-value font-semibold mb-2">Solicitação Pendente</p>
                <p class="provider-value">Você já possui uma solicitação de pagamento pendente para esta ordem no valor de <strong>R$ {{ number_format($existingRequest->amount, 2, ',', '.') }}</strong>, enviada em {{ $existingRequest->request_date->format('d/m/Y H:i') }}.</p>
                @if($existingRequest->description)
                <p class="provider-value mt-2 text-sm">Descrição: {{ $existingRequest->description }}</p>
                @endif
            </div>
        </div>
    </div>
    @endif

    <!-- Informações da Ordem -->
    <div class="bento-card col-span-full md:col-span-6">
        <h3 class="font-bold mb-3 text-lg">
            <i data-lucide="file-text" class="size-4 inline align-text-bottom"></i>
            Detalhes da Ordem
        </h3>
        <div class="info-grid">
            <div class="info-item">
                <span class="info-label">Número</span>
                <span class="info-value">#{{ $order->number }}</span>
            </div>
            <div class="info-item">
                <span class="info-label">Serviço</span>
                <span class="info-value">{{ $order->service->name }}</span>
            </div>
            <div class="info-item">
                <span class="info-label">Data Execução</span>
                <span class="info-value">{{ $order->execution_date ? $order->execution_date->format('d/m/Y') : '-' }}</span>
            </div>
            <div class="info-item">
                <span class="info-label">Status</span>
                <span class="info-value">{{ $order->status->getLabel() }}</span>
            </div>
        </div>
    </div>

    <!-- Informações Financeiras -->
    <div class="bento-card col-span-full md:col-span-6">
        <h3 class="font-bold mb-3 text-lg">
            <i data-lucide="dollar-sign" class="size-4 inline align-text-bottom"></i>
            Valores
        </h3>
        <div class="info-grid">
            <div class="info-item">
                <span class="info-label">Saldo Disponível</span>
                <span class="info-value text-2xl provider-value provider-success">R$ {{ number_format($order->provider_remaining, 2, ',', '.') }}</span>
            </div>
            <div class="info-item">
                <span class="info-label">Valor Total da OS</span>
                <span class="info-value">R$ {{ number_format($order->provider_payment ?? 0, 2, ',', '.') }}</span>
            </div>
        </div>
    </div>

    <!-- Formulário de Solicitação -->
    @if($order->provider_remaining > 0 && !$existingRequest)
    <div class="bento-card col-span-full">
        <h3 class="font-bold mb-3 text-lg">
            <i data-lucide="receipt" class="size-4 inline align-text-bottom"></i>
            Nova Solicitação de Pagamento
        </h3>

        <form action="{{ route('provider.financial.store-request', ['tenant' => $currentTenant->slug, 'order' => $order->id]) }}" method="POST">
            @csrf

            <div class="form-grid">
                <div class="form-group">
                    <label for="amount" class="form-label">Valor a Solicitar *</label>
                    <input type="number" 
                           name="amount" 
                           id="amount" 
                           class="form-input @error('amount') error @enderror" 
                           step="0.01" 
                           min="0.01" 
                           max="{{ $order->provider_remaining }}"
                           value="{{ old('amount', $order->provider_remaining) }}" 
                           required>
                    <span class="form-help">Máximo: R$ {{ number_format($order->provider_remaining, 2, ',', '.') }}</span>
                    @error('amount')
                        <span class="form-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="bank_info" class="form-label">Dados Bancários *</label>
                    <textarea name="bank_info" 
                              id="bank_info" 
                              class="form-input @error('bank_info') error @enderror" 
                              rows="4"
                              placeholder="Ex: 
Banco: 001 - Banco do Brasil
Agência: 1234-5
Conta: 12345678-9
CPF: 123.456.789-00
PIX: seu@email.com"
                              required>{{ old('bank_info', $provider->pix_key ? 'PIX: ' . $provider->pix_key : '') }}</textarea>
                    @error('bank_info')
                        <span class="form-error">{{ $message }}</span>
                    @enderror
                </div>
            </div>

            <div class="form-group">
                <label for="description" class="form-label">Descrição / Observações</label>
                <textarea name="description" 
                          id="description" 
                          class="form-input @error('description') error @enderror" 
                          rows="3"
                          placeholder="Adicione informações relevantes sobre esta solicitação...">{{ old('description') }}</textarea>
                @error('description')
                    <span class="form-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="mt-6 flex flex-wrap gap-4 justify-end">
                <a href="{{ route('provider.financial', ['tenant' => $currentTenant->slug]) }}" class="btn btn-outline">Cancelar</a>
                <button type="submit" class="btn btn-primary">
                    <i data-lucide="send" class="size-4"></i>
                    Enviar Solicitação
                </button>
            </div>
        </form>
    </div>
    @elseif($order->provider_remaining <= 0 && !$existingRequest)
    <div class="bento-card col-span-full provider-notice provider-success">
        <p class="provider-success provider-value font-medium">
            <i data-lucide="check-circle" class="size-4 inline align-text-bottom"></i>
            Não há valores disponíveis para solicitar. Você já solicitou ou recebeu o valor total desta ordem.
        </p>
    </div>
    @endif

</div>

@endsection

