@extends('layouts.campo')

@section('title', 'Faturamento '.$receiptNumber)
@section('page-title', 'Dossiê do faturamento')
@section('page-subtitle', $tenant->name)
@section('user-role', 'Contabilidade')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('accounting', 'processes', $tenant->slug);
@endphp

@push('styles')
    @vite('resources/css/accounting-portal.css')
@endpush

@section('content')
<main
    class="acc-shell accounting-dossier accounting-dossier-v3 ui-page"
    data-accounting-page="dossier"
    data-receipt-id="{{ $receiptId }}"
    data-receipt-number="{{ $receiptNumber }}"
    data-process-data-url="{{ route('accounting.data.processes.show', ['tenant' => $tenant->slug, 'receipt' => $receiptId]) }}"
    @can('create', \App\Models\AssociateReceipt::class)
        data-regularize-receipts-url="{{ route('accounting.billings.member-receipts', ['tenant' => $tenant->slug, 'receipt' => $receiptId, 'focus' => 'missing']) }}"
    @endcan
    data-authorization-send-url="{{ route('accounting.data.processes.authorization.send', ['tenant' => $tenant->slug, 'receipt' => $receiptId]) }}"
    data-authorization-access-url="{{ route('accounting.data.processes.authorization.access', ['tenant' => $tenant->slug, 'receipt' => $receiptId]) }}"
    data-document-upload-url="{{ route('accounting.data.processes.documents.store', ['tenant' => $tenant->slug, 'receipt' => $receiptId]) }}"
    data-can-send-authorization="{{ auth()->user()?->can('send_accounting_authorizations') ? '1' : '0' }}"
>
    <header
        class="acc-topbar dossier-topbar ui-section"
        aria-labelledby="accounting-dossier-title"
    >
        <div class="dossier-heading">
            <span
                class="dossier-head-icon ui-icon-box"
                data-tone="violet"
                aria-hidden="true"
            >
                <i class="ph-fill ph-receipt"></i>
            </span>

            <div class="dossier-head-copy">
                <p class="acc-eyebrow">Dossiê contábil</p>
                <h1 id="accounting-dossier-title">
                    Faturamento {{ $receiptNumber }}
                </h1>

                <div class="dossier-meta">
                    <span>
                        <i class="ph-fill ph-buildings" aria-hidden="true"></i>
                        <span class="dossier-meta-text">
                            {{ $tenant->name }}
                        </span>
                    </span>

                    <span class="dossier-meta-secondary">
                        <i class="ph-fill ph-file-text" aria-hidden="true"></i>
                        Conferência, anexos e recebimento
                    </span>
                </div>
            </div>
        </div>

        <div class="dossier-head-actions">
            <button
                class="acc-button dossier-copy-number"
                type="button"
                data-copy-value="{{ $receiptNumber }}"
                aria-label="Copiar número do faturamento"
            >
                <i class="ph-fill ph-copy" aria-hidden="true"></i>
                <span data-copy-label>Copiar número</span>
            </button>

            <a
                class="acc-button dossier-back"
                href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug]) }}"
            >
                <i class="ph-fill ph-arrow-left" aria-hidden="true"></i>
                <span>Faturamentos</span>
            </a>
        </div>
    </header>

    @if(session('warning'))
        <div class="acc-error dossier-flash" role="alert">
            <i class="ph-fill ph-warning-circle" aria-hidden="true"></i>
            <span>{{ session('warning') }}</span>
        </div>
    @endif

    @if(session('success'))
        <div class="acc-alert dossier-flash" role="status">
            <i class="ph-fill ph-check-circle" aria-hidden="true"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    <div
        class="acc-dossier-grid"
        data-dossier
        aria-live="polite"
    ></div>
</main>

<x-campo-modal
    id="acc-payment-modal"
    title="Confirmar recebimento"
    subtitle="Registre a entrada do pagamento na conta da organização e notifique o comprador."
    icon="ph-wallet"
    variant="sheet"
    size="md"
>
    <form id="acc-payment-form" data-acc-payment-form style="display:grid;gap:.8rem">
        <div class="acc-pay-summary" data-acc-pay-summary></div>
        <div class="acc-pay-quick">
            <button type="button" class="acc-button" data-acc-pay-fill="full">Valor total restante</button>
            <button type="button" class="acc-button" data-acc-pay-fill="half">Metade do saldo</button>
        </div>
        <div class="acc-pay-grid">
            <label class="acc-field">Valor recebido (R$)
                <input type="number" name="amount" step="0.01" min="0.01" inputmode="decimal" required>
            </label>
            <label class="acc-field">Data do recebimento
                <input type="date" name="payment_date" value="{{ now()->toDateString() }}" required>
            </label>
            <label class="acc-field">Forma de recebimento
                <select name="payment_method" required>
                    <option value="pix">PIX</option>
                    <option value="transfer">Transferência bancária</option>
                    <option value="cash">Dinheiro</option>
                    <option value="check">Cheque</option>
                    <option value="card">Cartão</option>
                    <option value="other">Outro</option>
                </select>
            </label>
            <label class="acc-field">Conta bancária
                <select name="bank_account_id" data-acc-bank-accounts>
                    <option value="">Não especificada</option>
                </select>
            </label>
        </div>
        <label class="acc-field">Nº do comprovante / documento (opcional)
            <input type="text" name="document_number" maxlength="100" placeholder="Ex.: ID PIX, TED ou recibo">
        </label>
        <label class="acc-field">Observações (opcional)
            <textarea name="notes" maxlength="1000" rows="2" placeholder="Informações úteis para o histórico financeiro..."></textarea>
        </label>
        <div class="acc-action-feedback" data-payment-feedback aria-live="polite"></div>
    </form>
    <x-slot:footer>
        <button class="campo-modal-btn" type="button" data-campo-modal-close>Cancelar</button>
        <button class="campo-modal-btn is-primary" type="submit" form="acc-payment-form" data-acc-payment-submit>Confirmar recebimento</button>
    </x-slot:footer>
</x-campo-modal>

<x-campo-modal
    id="acc-send-buyer-modal"
    title="Enviar para conferência do comprador"
    subtitle="O cliente receberá a relação de entregas, valores e notas fiscais anexadas no Portal de Compras."
    icon="ph-paper-plane-tilt"
    variant="sheet"
    size="md"
>
    <div data-acc-send-buyer-body style="display:grid;gap:.8rem"></div>
    <div class="acc-action-feedback" data-acc-send-buyer-feedback aria-live="polite"></div>
    <x-slot:footer>
        <button class="campo-modal-btn" type="button" data-campo-modal-close>Voltar</button>
        <button class="campo-modal-btn is-primary" type="button" data-acc-confirm-send-buyer>Confirmar e enviar ao comprador</button>
    </x-slot:footer>
</x-campo-modal>

<x-campo-modal
    id="acc-attachment-preview-modal"
    title="Visualizar anexo"
    subtitle="Prévia do documento anexado ao faturamento."
    icon="ph-eye"
    variant="sheet"
    size="lg"
>
    <div class="acc-preview-body" data-acc-preview-body></div>
    <x-slot:footer>
        <button class="campo-modal-btn" type="button" data-campo-modal-close>Fechar</button>
        <a class="campo-modal-btn is-primary" data-acc-preview-download href="#">Baixar arquivo</a>
    </x-slot:footer>
</x-campo-modal>
@endsection

@push('scripts')
    @vite('resources/js/accounting-portal.js')
@endpush
