@extends('layouts.campo')

@section('title', 'Nova Ordem de Serviço')
@section('page-title', 'Nova Ordem de Serviço')
@section('user-role', 'Prestador de Serviço')

@php
    $routeTenant = request()->route('tenant');
    $routeSlug = is_string($routeTenant) ? $routeTenant : (is_object($routeTenant) ? ($routeTenant->slug ?? null) : null);
    $tenantSlug = $currentTenant?->slug ?? session('tenant_slug') ?? $routeSlug ?? null;
@endphp

@php $bentoNavigation = \App\Support\PortalNavigation::make('provider', 'orders', $tenantSlug); @endphp

{{-- tenantSlug já definido acima com fallback robusto --}}

@section('content')

<div class="bento-grid provider-portal">
    <div class="bento-card col-span-full">
        <a href="{{ route('provider.orders', ['tenant' => $tenantSlug]) }}" class="btn btn-outline mb-4">← Voltar</a>

        @if ($errors->any())
        <div class="provider-notice provider-danger mb-4">
            @foreach ($errors->all() as $e)
                <p class="text-danger text-sm">{{ $e }}</p>
            @endforeach
        </div>
        @endif

        <!-- Wizard Steps Indicator -->
        <div class="wizard-steps">
            <div class="wizard-step active" data-step="1">1. Serviço</div>
            <div class="wizard-step" data-step="2">2. Cliente</div>
            <div class="wizard-step" data-step="3">3. Detalhes</div>
        </div>

        <form method="POST" action="{{ route('provider.orders.store', ['tenant' => $tenantSlug]) }}" id="orderForm">
            @csrf
            <input type="hidden" name="service_id" id="service_id" value="{{ old('service_id') }}">
            <input type="hidden" name="client_type" id="client_type" value="{{ old('client_type') }}">
            <input type="hidden" name="associate_id" id="associate_id" value="{{ old('associate_id') }}">

            <!-- STEP 1: Serviço -->
            <div class="step-content active" data-step="1">
                <h3 class="font-bold mb-4 text-lg">Selecione o Serviço</h3>

                @if($services->isEmpty())
                    <div class="p-8 text-center bg-ui-soft rounded-ui">
                        <p class="text-muted">Nenhum serviço cadastrado para você.</p>
                        <p class="text-sm text-muted">Solicite ao administrador que vincule serviços ao seu perfil.</p>
                    </div>
                @else
                <div class="provider-summary">
                    @foreach($services as $service)
                    <div class="service-card" data-service-id="{{ $service->id }}" onclick="selectService(this)">
                        <div class="font-bold text-base">{{ $service->name }}</div>
                        <div class="text-xs text-muted my-1">{{ $service->unit }} · {{ $service->type?->getLabel() ?? '' }}</div>
                        <div class="flex justify-between mt-2">
                            <div>
                                <div class="text-xs text-muted">Associado</div>
                                <div class="font-semibold text-sm">R$ {{ number_format($service->associate_price ?? $service->base_price ?? 0, 2, ',', '.') }}/{{ $service->unit }}</div>
                            </div>
                            <div>
                                <div class="text-xs text-muted">Avulso</div>
                                <div class="font-semibold text-sm">R$ {{ number_format($service->non_associate_price ?? $service->base_price ?? 0, 2, ',', '.') }}/{{ $service->unit }}</div>
                            </div>
                        </div>
                        <div class="mt-2 pt-2 border-t border-ui-border">
                            <div class="text-xs text-muted">Você recebe</div>
                            <div class="font-semibold text-primary text-sm">
                                R$ {{ number_format($service->pivot_hourly ?? $service->pivot_daily ?? $service->pivot_unit ?? 0, 2, ',', '.') }}/{{ $service->unit }}
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>
                @endif

                <div class="flex justify-end mt-6">
                    <button type="button" class="btn btn-primary btn-nav" onclick="goToStep(2)" id="btnStep1Next" disabled>
                        Próximo <i data-lucide="arrow-right" class="size-4"></i>
                    </button>
                </div>
            </div>

            <!-- STEP 2: Cliente -->
            <div class="step-content" data-step="2">
                <h3 class="font-bold mb-4 text-lg">Tipo de Cliente</h3>

                <div class="grid grid-cols-2 gap-4 max-w-lg">
                    <div class="client-type-card" onclick="selectClientType('associate')">
                        <i data-lucide="users" class="size-8 mb-2 text-ui-primary"></i>
                        <div class="font-bold">Associado</div>
                        <div class="text-xs text-muted">Cooperado cadastrado</div>
                    </div>
                    <div class="client-type-card" onclick="selectClientType('non_associate')">
                        <i data-lucide="user" class="size-8 mb-2 text-ui-secondary"></i>
                        <div class="font-bold">Pessoa Avulsa</div>
                        <div class="text-xs text-muted">Não é cooperado</div>
                    </div>
                </div>

                <!-- Associado Fields -->
                <div class="sub-fields" id="associate-fields">
                    <label class="form-label">Selecione o Associado</label>
                    <select class="form-select" onchange="document.getElementById('associate_id').value=this.value">
                        <option value="">-- Selecione --</option>
                        @foreach($associates as $assoc)
                            <option value="{{ $assoc->id }}">{{ optional($assoc->user)->name ?? $assoc->name }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Non-Associate Fields -->
                <div class="sub-fields" id="non-associate-fields">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="form-group col-span-full">
                            <label class="form-label">Nome *</label>
                            <input type="text" name="non_associate_name" class="form-input" placeholder="Nome completo">
                        </div>
                        <div class="form-group">
                            <label class="form-label">CPF/CNPJ</label>
                            <input type="text" name="non_associate_doc" class="form-input" placeholder="000.000.000-00">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Telefone</label>
                            <input type="text" name="non_associate_phone" class="form-input" placeholder="(00) 00000-0000">
                        </div>
                    </div>
                </div>

                <div class="flex justify-between gap-2 flex-wrap mt-6">
                    <button type="button" class="btn btn-outline btn-nav" onclick="goToStep(1)">
                        <i data-lucide="arrow-left" class="size-4"></i> Voltar
                    </button>
                    <button type="button" class="btn btn-primary btn-nav" onclick="goToStep(3)" id="btnStep2Next" disabled>
                        Próximo <i data-lucide="arrow-right" class="size-4"></i>
                    </button>
                </div>
            </div>

            <!-- STEP 3: Detalhes -->
            <div class="step-content" data-step="3">
                <h3 class="font-bold mb-4 text-lg">Detalhes da Ordem</h3>

                <!-- Resumo -->
                <div id="summary" class="p-4 bg-ui-soft rounded-ui mb-6">
                    <div class="font-semibold" id="summary-service">-</div>
                    <div class="text-sm text-muted" id="summary-client">-</div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="form-group">
                        <label class="form-label">Data Agendada *</label>
                        <input type="date" name="scheduled_date" class="form-input" required value="{{ old('scheduled_date', date('Y-m-d')) }}">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Local *</label>
                        <input type="text" name="location" class="form-input" required placeholder="Local do serviço" value="{{ old('location') }}">
                    </div>
                    <div class="form-group col-span-full">
                        <label class="form-label">Equipamento</label>
                        <select name="asset_id" class="form-select">
                            <option value="">Nenhum</option>
                            @foreach($equipment as $eq)
                                <option value="{{ $eq->id }}">{{ $eq->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-span-full">
                        <label class="form-label">Observações</label>
                        <textarea name="notes" class="form-textarea" rows="3" placeholder="Informações adicionais...">{{ old('notes') }}</textarea>
                    </div>
                </div>

                <div class="flex justify-between gap-2 flex-wrap mt-6">
                    <button type="button" class="btn btn-outline btn-nav" onclick="goToStep(2)">
                        <i data-lucide="arrow-left" class="size-4"></i> Voltar
                    </button>
                    <button type="submit" class="btn btn-primary btn-nav" id="orderSubmitBtn">
                        <i data-lucide="check" class="size-4"></i>
                        <span class="btn-text">Criar Ordem de Serviço</span>
                        <span class="btn-spinner ml-2" hidden>Enviando...</span>
                    </button>
                </div>
            </div>

        </form>
    </div>
</div>

<script>
const servicesData = @json($services->map(fn($s) => ['id' => $s->id, 'name' => $s->name, 'unit' => $s->unit]));
let selectedServiceId = null;
let selectedClientType = null;

function selectService(el) {
    document.querySelectorAll('.service-card').forEach(c => c.classList.remove('selected'));
    el.classList.add('selected');
    selectedServiceId = el.dataset.serviceId;
    document.getElementById('service_id').value = selectedServiceId;
    document.getElementById('btnStep1Next').disabled = false;
}

function selectClientType(type) {
    selectedClientType = type;
    document.getElementById('client_type').value = type;
    document.querySelectorAll('.client-type-card').forEach(c => c.classList.remove('selected'));
    event.currentTarget.classList.add('selected');

    document.getElementById('associate-fields').classList.toggle('active', type === 'associate');
    document.getElementById('non-associate-fields').classList.toggle('active', type === 'non_associate');

    if (type === 'non_associate') {
        document.getElementById('associate_id').value = '';
        document.getElementById('btnStep2Next').disabled = false;
    } else {
        // Enable next when associate is selected
        checkAssociateSelected();
    }
}

function checkAssociateSelected() {
    if (selectedClientType === 'associate') {
        const assocId = document.getElementById('associate_id').value;
        document.getElementById('btnStep2Next').disabled = !assocId;
    }
}

// Listen for associate select changes
document.addEventListener('DOMContentLoaded', function() {
    const assocSelect = document.querySelector('#associate-fields select');
    if (assocSelect) {
        assocSelect.addEventListener('change', checkAssociateSelected);
    }
});

function goToStep(step) {
    // Hide all steps
    document.querySelectorAll('.step-content').forEach(s => s.classList.remove('active'));
    document.querySelectorAll('.wizard-step').forEach(s => {
        s.classList.remove('active', 'done');
    });

    // Show target step
    document.querySelector(`.step-content[data-step="${step}"]`).classList.add('active');

    // Update indicators
    document.querySelectorAll('.wizard-step').forEach(s => {
        const sStep = parseInt(s.dataset.step);
        if (sStep < step) s.classList.add('done');
        if (sStep === step) s.classList.add('active');
    });

    // Update summary on step 3
    if (step === 3) {
        const svc = servicesData.find(s => s.id == selectedServiceId);
        document.getElementById('summary-service').textContent = svc ? `Serviço: ${svc.name} (${svc.unit})` : '-';

        let clientText = 'Avulso';
        if (selectedClientType === 'associate') {
            const opt = document.querySelector('#associate-fields select');
            clientText = 'Associado: ' + (opt.selectedOptions[0]?.text || '-');
        }
        document.getElementById('summary-client').textContent = clientText;
    }

    // Re-init Lucide icons
    if (typeof lucide !== 'undefined') lucide.createIcons();
}

// Disable submit to avoid double-submit and show loading state
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('orderForm');
    const submitBtn = document.getElementById('orderSubmitBtn');
    const nextBtns = document.querySelectorAll('.btn-nav');

    if (form && submitBtn) {
        form.addEventListener('submit', function(e) {
            // Disable all navigation buttons
            nextBtns.forEach(b => b.disabled = true);

            // Show loading text
            const text = submitBtn.querySelector('.btn-text');
            const spinner = submitBtn.querySelector('.btn-spinner');
            if (text) text.style.display = 'none';
            if (spinner) spinner.hidden = false;
            submitBtn.disabled = true;
        });
    }
});
</script>
@endsection

