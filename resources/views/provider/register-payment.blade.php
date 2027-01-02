@extends('layouts.campo')

@section('title', 'Registrar Pagamento')
@section('page-title', 'Registrar Pagamento')
@section('user-role', 'Prestador de Serviço')

@php $bentoNavigation = \App\Support\PortalNavigation::make('provider', 'orders', $currentTenant->slug ?? request()->route('tenant')); @endphp

@section('content')

<div class="bento-grid provider-portal">

    <!-- Header -->
    <div class="bento-card col-span-full">
        <div class="flex justify-between items-center flex-wrap gap-4">
            <div>
                <h2 class="font-bold text-2xl">Registrar Pagamento do Cliente</h2>
                <p class="text-muted text-sm">Ordem #{{ $order->number }}</p>
            </div>
            <a href="{{ route('provider.orders.show', ['tenant' => $currentTenant->slug, 'order' => $order->id]) }}" class="btn btn-outline">← Voltar</a>
        </div>
    </div>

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
                <span class="info-label">Cliente</span>
                <span class="info-value">
                    @if($order->associate)
                        {{ optional($order->associate->user)->name ?? $order->associate->property_name ?? "#{$order->associate->id}" }}
                    @else
                        @php
                            preg_match('/\[PESSOA AVULSA\]\nNome:\s*(.+)/m', $order->notes ?? '', $matches);
                        @endphp
                        {{ $matches[1] ?? 'Avulso' }}
                    @endif
                </span>
            </div>
            <div class="info-item">
                <span class="info-label">Data Execução</span>
                <span class="info-value">{{ $order->execution_date ? $order->execution_date->format('d/m/Y') : '-' }}</span>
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
                <span class="info-label">Valor Total da Ordem</span>
                <span class="info-value text-xl provider-primary provider-value">R$ {{ number_format($order->final_price, 2, ',', '.') }}</span>
            </div>
            <div class="info-item">
                <span class="info-label">Já Recebido do Cliente</span>
                <span class="info-value">R$ {{ number_format($totalPaid, 2, ',', '.') }}</span>
            </div>
            <div class="info-item">
                <span class="info-label">Falta Receber</span>
                <span class="info-value text-xl provider-warning provider-value">R$ {{ number_format($clientRemaining, 2, ',', '.') }}</span>
            </div>
            <div class="info-item">
                <span class="info-label">Seu Valor (Prestador)</span>
                <span class="info-value provider-success provider-value">R$ {{ number_format($order->provider_payment, 2, ',', '.') }}</span>
            </div>
        </div>
    </div>

    <!-- Alerta Informativo -->
    <div class="bento-card col-span-full provider-notice provider-info">
        <div class="flex gap-4 items-start">
            <i data-lucide="info" class="size-6 shrink-0 text-ui-info"></i>
            <div>
                <p class="provider-info provider-value font-medium">Como funciona?</p>
                <p class="provider-info provider-value">
                    Registre aqui os pagamentos que o cliente fizer a você. Se for PIX/transferência, anexe o comprovante. 
                    Se for dinheiro, você pode registrar agora e depois enviar o comprovante de depósito quando entregar/depositar o valor na cooperativa.
                    A administração confirmará o recebimento.
                </p>
            </div>
        </div>
    </div>

    <!-- Formulário de Registro de Pagamento -->
    @if($clientRemaining > 0)
    <div class="bento-card col-span-full">
        <h3 class="font-bold mb-3 text-lg">
            <i data-lucide="credit-card" class="size-4 inline align-text-bottom"></i>
            Registrar Novo Pagamento
        </h3>

        <form action="{{ route('provider.orders.store-payment', ['tenant' => $currentTenant->slug, 'order' => $order->id]) }}" method="POST" enctype="multipart/form-data">
            @csrf

            <div class="form-grid">
                <div class="form-group">
                    <label for="amount" class="form-label">Valor Recebido *</label>
                    <input type="number" 
                           name="amount" 
                           id="amount" 
                           class="form-input @error('amount') error @enderror" 
                           step="0.01" 
                           min="0.01" 
                           max="{{ $clientRemaining }}"
                           value="{{ old('amount', $clientRemaining) }}" 
                           required>
                    <span class="form-help">Máximo: R$ {{ number_format($clientRemaining, 2, ',', '.') }}</span>
                    @error('amount')
                        <span class="form-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="payment_date" class="form-label">Data do Pagamento *</label>
                    <input type="date" 
                           name="payment_date" 
                           id="payment_date" 
                           class="form-input @error('payment_date') error @enderror" 
                           value="{{ old('payment_date', date('Y-m-d')) }}" 
                           required>
                    @error('payment_date')
                        <span class="form-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="payment_method" class="form-label">Forma de Pagamento *</label>
                    <select name="payment_method" 
                            id="payment_method" 
                            class="form-input @error('payment_method') error @enderror" 
                            required>
                        <option value="">Selecione...</option>
                        <option value="dinheiro" {{ old('payment_method') == 'dinheiro' ? 'selected' : '' }}>Dinheiro</option>
                        <option value="pix" {{ old('payment_method') == 'pix' ? 'selected' : '' }}>PIX</option>
                        <option value="transferencia" {{ old('payment_method') == 'transferencia' ? 'selected' : '' }}>Transferência</option>
                        <option value="cartao" {{ old('payment_method') == 'cartao' ? 'selected' : '' }}>Cartão</option>
                        <option value="cheque" {{ old('payment_method') == 'cheque' ? 'selected' : '' }}>Cheque</option>
                        <option value="boleto" {{ old('payment_method') == 'boleto' ? 'selected' : '' }}>Boleto</option>
                    </select>
                    @error('payment_method')
                        <span class="form-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="discount" class="form-label">Desconto</label>
                    <input type="number" 
                           name="discount" 
                           id="discount" 
                           class="form-input @error('discount') error @enderror" 
                           step="0.01" 
                           min="0"
                           value="{{ old('discount', '0.00') }}">
                    <span class="form-help">Desconto concedido ao cliente (se houver)</span>
                    @error('discount')
                        <span class="form-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="fees" class="form-label">Taxas/Encargos</label>
                    <input type="number" 
                           name="fees" 
                           id="fees" 
                           class="form-input @error('fees') error @enderror" 
                           step="0.01" 
                           min="0"
                           value="{{ old('fees', '0.00') }}">
                    <span class="form-help">Taxas de cartão, transferência, etc.</span>
                    @error('fees')
                        <span class="form-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="receipt" class="form-label">Comprovante</label>
                    <input type="file" 
                           name="receipt" 
                           id="receipt" 
                           class="form-input @error('receipt') error @enderror" 
                           accept="image/*,application/pdf"
                           data-compress-image
                           data-preview-container="#receipt-preview">
                    <span class="form-help">Opcional. Pode ser enviado depois.</span>
                    @error('receipt')
                        <span class="form-error">{{ $message }}</span>
                    @enderror
                    <div id="receipt-preview" class="preview-container"></div>
                </div>
            </div>

            <div class="form-group">
                <label for="notes" class="form-label">Observações</label>
                <textarea name="notes" 
                          id="notes" 
                          class="form-input @error('notes') error @enderror" 
                          rows="3"
                          placeholder="Ex: Cliente pagou em espécie, vou depositar amanhã...">{{ old('notes') }}</textarea>
                @error('notes')
                    <span class="form-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="mt-6 flex flex-wrap gap-4 justify-end">
                <a href="{{ route('provider.orders.show', ['tenant' => $currentTenant->slug, 'order' => $order->id]) }}" class="btn btn-outline">Cancelar</a>
                <button type="submit" class="btn btn-primary" id="paymentSubmitBtn">
                    <i data-lucide="check" class="size-4"></i>
                    <span class="btn-text">Registrar Pagamento</span>
                    <span class="btn-spinner ml-2" hidden>Enviando...</span>
                </button>
            </div>
        </form>
    </div>
    @else
    <div class="bento-card col-span-full provider-notice provider-success">
        <p class="provider-success provider-value font-medium">
            <i data-lucide="check-circle" class="size-4 inline align-text-bottom"></i>
            O cliente já pagou o valor total desta ordem!
        </p>
    </div>
    @endif

</div>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.querySelector('form[action^="/provider/orders/"]');
    const submitBtn = document.getElementById('paymentSubmitBtn');
    if (form && submitBtn) {
        form.addEventListener('submit', function() {
            submitBtn.disabled = true;
            const text = submitBtn.querySelector('.btn-text');
            const spinner = submitBtn.querySelector('.btn-spinner');
            if (text) text.style.display = 'none';
            if (spinner) spinner.hidden = false;
        });
    }
});
</script>
@endpush

