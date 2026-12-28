@extends('layouts.campo')

@section('title', 'Configurar PDF')
@section('page-title', 'Configurar PDF')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('secretary', 'system', $tenant->slug);
    $sections = $definition['sections'] ?? [];
    $columns = $definition['columns'] ?? [];
    $control = 'secretary-control text-sm';
    $panel = 'secretary-panel grid gap-3 p-4';
    $sampleUrl = in_array($template->system_template_key, \App\Services\SecretarySystemPdfSample::SUPPORTED, true)
        ? route('secretary.system.preview', ['tenant' => $tenant->slug, 'key' => $template->system_template_key])
        : null;
@endphp

@section('content')
@include('secretary.workspace-style')
<main class="secretary-workspace mx-auto grid max-w-6xl gap-4">
    <header class="secretary-heading secretary-panel">
        <a class="secretary-heading-icon" href="{{ route('secretary.system.index', ['tenant' => $tenant->slug]) }}" aria-label="Voltar aos documentos do sistema"><i class="ph ph-arrow-left" aria-hidden="true"></i></a>
        <div class="secretary-heading-main">
            <h1>{{ $definition['label'] }}</h1>
            <p>{{ $definition['description'] }}</p>
        </div>
    </header>
    <div class="flex flex-wrap items-center gap-2 lg:hidden" aria-label="Área de trabalho">
        <button type="button" data-pdf-tab="options" aria-pressed="true" class="secretary-action">Opções</button>
        <button type="button" data-pdf-tab="preview" aria-pressed="false" class="secretary-action">Prévia PDF</button>
    </div>
    <div class="system-pdf-workspace">
        <form id="system-pdf-form" class="grid min-w-0 gap-3" method="post" action="{{ $template->exists
            ? route('secretary.templates.update', ['tenant' => $tenant->slug, 'template' => $template])
            : route('secretary.system.store', ['tenant' => $tenant->slug, 'key' => $template->system_template_key]) }}">
            @csrf
            @if($template->exists) @method('PUT') @endif
            <section class="{{ $panel }}">
                <h2 class="font-bold">Identificação</h2>
                <label class="grid gap-1 text-sm">Nome da configuração<input class="{{ $control }}" name="name" maxlength="180" value="{{ $template->name }}" required></label>
                <label class="grid gap-1 text-sm">Descrição<textarea class="{{ $control }}" name="description" maxlength="500" rows="2">{{ $template->description }}</textarea></label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" @checked($template->is_active)> Usar esta configuração na emissão</label>
                @if(\App\Models\DocumentTemplate::supportsVerificationQr($definition['blade_view']))
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show_verification_qr" @checked($template->show_verification_qr ?? true)> Exibir seção de validação (QR Code e código)</label>
                @endif
                @if(\App\Models\DocumentTemplate::supportsIssuedDate($definition['blade_view']))
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show_issued_date" @checked($template->show_issued_date ?? true)> Exibir data de emissão</label>
                @endif
                @if($definition['type'] === 'receipt')
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show_generation_timestamp" @checked($template->show_generation_timestamp ?? true)> Exibir data e hora de geração no rodapé</label>
                @endif
            </section>
            @if(isset($definition['transaction_date_label']))
                <section class="{{ $panel }}">
                    <h2 class="font-bold">Datas no comprovante</h2>
                    <p class="text-sm">Estas opções alteram a impressão. Os registros continuam com as datas originais.</p>
                    <label class="grid gap-1 text-sm">{{ $definition['transaction_date_label'] }}
                        <select class="{{ $control }}" id="receipt-transaction-mode">
                            @foreach(\App\Services\ReceiptDatePresentation::MODES as $mode => $label)
                                <option value="{{ $mode }}" @selected(($template->receipt_dates['transaction_mode'] ?? 'original') === $mode)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm" id="receipt-transaction-date-field">Data personalizada
                        <input type="date" class="{{ $control }}" id="receipt-transaction-date" value="{{ $template->receipt_dates['transaction_date'] ?? '' }}">
                    </label>
                    <label class="grid gap-1 text-sm">Data de emissão personalizada (opcional)
                        <input type="date" class="{{ $control }}" id="receipt-issued-date" value="{{ $template->receipt_dates['issued_date'] ?? '' }}">
                    </label>
                </section>
            @endif
            @foreach(['visible_sections' => ['Seções', $sections, $template->visible_sections ?? ($definition['default_sections'] ?? array_keys($sections))], 'visible_columns' => ['Colunas', $columns, $template->visible_columns ?? ($definition['default_columns'] ?? array_keys($columns))]] as $field => [$label, $choices, $selected])
                @continue(!$choices)
                <fieldset class="{{ $panel }}">
                    <legend class="px-1 font-bold">{{ $label }}</legend>
                    @foreach($choices as $key => $name)
                        <label class="flex min-h-8 items-center gap-2 text-sm"><input type="checkbox" name="{{ $field }}" value="{{ $key }}" @checked(in_array($key, $selected, true))> {{ $name }}</label>
                    @endforeach
                </fieldset>
            @endforeach
            <details class="{{ $panel }}" @if($definition['print_only'] ?? false) hidden @endif>
                <summary>Papel, cabeçalho e rodapé <i class="ph ph-caret-down" aria-hidden="true"></i></summary>
                <div class="mt-3 grid gap-3">
                    @foreach([
                        'paper_size' => ['Papel', \App\Models\DocumentTemplate::PAPER_SIZES, $template->paper_size ?? 'a4'],
                        'paper_orientation' => ['Orientação', \App\Models\DocumentTemplate::PAPER_ORIENTATIONS, $template->paper_orientation ?? 'portrait'],
                        'table_scale' => ['Escala da tabela', [70 => '70%', 80 => '80%', 90 => '90%', 100 => '100%'], $template->table_scale ?? 100],
                        'color_theme' => ['Tema', \App\Models\DocumentTemplate::COLOR_THEMES, $template->color_theme ?? 'org'],
                    ] as $field => [$name, $choices, $selected])
                        <label class="grid gap-1 text-sm">{{ $name }}<select class="{{ $control }}" name="{{ $field }}">
                            @foreach($choices as $key => $label)<option value="{{ $key }}" @selected((string) $selected === (string) $key)>{{ $label }}</option>@endforeach
                        </select></label>
                    @endforeach
                    <a class="text-sm font-semibold underline" href="{{ route('secretary.index', ['tenant' => $tenant->slug, 'section' => 'layouts']) }}" target="_blank" rel="noopener">Gerenciar cabeçalhos e rodapés</a>
                    @foreach(['header' => 'Cabeçalho', 'footer' => 'Rodapé'] as $kind => $label)
                        @php $field = $kind.'_layout_id'; @endphp
                        <label class="grid gap-1 text-sm">{{ $label }}<select class="{{ $control }}" name="{{ $field }}">
                            <option value="">Padrão do documento</option>
                            @foreach($layouts->whereIn('layout_type', [$kind, 'both']) as $layout)
                                <option value="{{ $layout->id }}" @selected((int) $template->{$field} === $layout->id)>{{ $layout->name }}</option>
                            @endforeach
                        </select></label>
                    @endforeach
                </div>
            </details>
            <details class="{{ $panel }}">
                <summary>Contexto e textos opcionais <i class="ph ph-caret-down" aria-hidden="true"></i></summary>
                <div class="mt-3 grid gap-3 text-sm">
                    <label class="grid gap-1">Tipo de projeto<input class="{{ $control }}" name="project_type" value="{{ $template->project_type }}" maxlength="80" placeholder="Todos"></label>
                    @foreach($reportScopes as $field => $choices)
                        <label class="grid gap-1">{{ ['sales_project_id' => 'Projeto específico', 'customer_id' => 'Cliente específico', 'organization_id' => 'Organização compradora'][$field] }}
                            <select class="{{ $control }}" name="{{ $field }}"><option value="">Todos</option>
                                @foreach($choices as $key => $label)<option value="{{ $key }}" @selected((int) $template->{$field} === $key)>{{ $label }}</option>@endforeach
                            </select>
                        </label>
                    @endforeach
                    @if($reportScopes)
                        <label class="grid gap-1">Ordem das seções<input class="{{ $control }}" name="section_order" value="{{ implode(', ', $template->section_order ?? []) }}" placeholder="{{ implode(', ', array_keys($sections)) }}"></label>
                        @foreach(\App\Services\Accounting\BillingDossierReportService::CONTENT_SLOTS as $slot => $label)
                            <label class="grid gap-1">{{ $label }}<textarea class="{{ $control }}" data-report-content="{{ $slot }}" rows="2">{{ $reportContents[$slot] ?? '' }}</textarea></label>
                        @endforeach
                    @endif
                    @foreach(['consent_enabled' => 'Exibir declaração', 'show_recipient_signature' => 'Assinatura do destinatário', 'show_representative_signature' => 'Assinatura do representante'] as $field => $label)
                        <label class="flex min-h-8 items-center gap-2"><input type="checkbox" name="{{ $field }}" @checked($template->{$field})> {{ $label }}</label>
                    @endforeach
                    <label class="grid gap-1">Posição da declaração<select class="{{ $control }}" name="consent_position">
                        @foreach(['before' => 'Antes da tabela', 'after' => 'Depois da tabela', 'both' => 'Antes e depois'] as $key => $label)
                            <option value="{{ $key }}" @selected(($template->consent_position ?? 'after') === $key)>{{ $label }}</option>
                        @endforeach
                    </select></label>
                    @foreach(['consent_content_before' => 'Declaração antes da tabela', 'consent_content' => 'Declaração depois da tabela'] as $field => $label)
                        <label class="grid gap-1">{{ $label }}<textarea class="{{ $control }}" name="{{ $field }}" rows="2">{{ $template->{$field} }}</textarea></label>
                    @endforeach
                </div>
            </details>
            <div class="flex flex-wrap items-center gap-3">
                <button class="rounded-lg bg-[#d6ef74] px-4 py-2 text-sm font-bold text-[#203519]" type="submit">Salvar configuração</button>
                <p id="system-pdf-status" class="text-sm" role="status"></p>
            </div>
        </form>
        <section id="system-pdf-preview" class="{{ $panel }} min-w-0">
            <div>
                <h2 class="font-bold">Prévia visual</h2>
                <p class="text-sm text-[var(--color-text-secondary)]">{{ $sampleUrl ? 'A amostra usa dados fictícios e aplica as opções atuais ao PDF.' : 'A amostra em PDF ainda não está disponível para este tipo.' }}</p>
            </div>
            @if($sampleUrl)
                <button type="button" id="system-pdf-sample" class="justify-self-start rounded-lg border border-[var(--color-border)] px-3 py-2 text-sm font-semibold"><i class="ph ph-file-pdf" aria-hidden="true"></i> Abrir amostra em PDF</button>
                <p id="system-pdf-sample-status" class="text-sm" role="status"></p>
            @endif
        </section>
    </div>
</main>
<style>
    .system-pdf-workspace{display:grid;grid-template-columns:minmax(17rem,25rem) minmax(0,1fr);align-items:start;gap:1rem}
    #system-pdf-preview{position:sticky;top:calc(var(--header-height,64px) + .75rem)}
    #system-pdf-form summary{display:flex;align-items:center;justify-content:space-between;gap:.5rem;font-weight:700;list-style:none;cursor:pointer}
    #system-pdf-form summary::-webkit-details-marker{display:none}
    #system-pdf-form details[open] summary i{transform:rotate(180deg)}
    [data-pdf-tab][aria-pressed="true"]{background:#d6ef74;color:#203519}
    @media(max-width:1023px){.system-pdf-workspace{display:block}#system-pdf-preview{position:static}[data-preview-open="true"] #system-pdf-form,.system-pdf-workspace:not([data-preview-open="true"]) #system-pdf-preview{display:none}}
</style>
<script>
(() => {
    const form = document.getElementById('system-pdf-form');
    const transactionMode = document.getElementById('receipt-transaction-mode');
    const transactionDate = document.getElementById('receipt-transaction-date');
    if (transactionMode) {
        const updateDate = () => {
            const custom = transactionMode.value === 'custom';
            const field = document.getElementById('receipt-transaction-date-field');
            field.hidden = !custom;
            field.classList.toggle('grid', custom);
            transactionDate.required = custom;
        };
        transactionMode.addEventListener('change', updateDate);
        updateDate();
    }
    const status = document.getElementById('system-pdf-status');
    const sampleUrl = @js($sampleUrl);
    const value = name => form.elements[name]?.value ?? '';
    const checked = name => Array.from(form.querySelectorAll(`input[name="${name}"]:checked`));
    for (const tab of document.querySelectorAll('[data-pdf-tab]')) tab.addEventListener('click', () => {
        form.closest('.system-pdf-workspace').dataset.previewOpen = String(tab.dataset.pdfTab === 'preview');
        document.querySelectorAll('[data-pdf-tab]').forEach(button => button.setAttribute('aria-pressed', String(button === tab)));
    });
    function settings() {
        const payload = Object.fromEntries(new FormData(form));
        delete payload._token; delete payload._method;
        for (const name of ['visible_sections','visible_columns']) payload[name] = checked(name).map(input => input.value);
        for (const name of ['is_active','consent_enabled','show_recipient_signature','show_representative_signature']) payload[name] = form.elements[name].checked;
        for (const name of ['show_verification_qr','show_issued_date','show_generation_timestamp']) {
            if (form.elements[name]) payload[name] = form.elements[name].checked;
        }
        if (transactionMode) {
            payload.receipt_dates = {
                transaction_mode: transactionMode.value,
                transaction_date: transactionMode.value === 'custom' ? transactionDate.value || null : null,
                issued_date: document.getElementById('receipt-issued-date').value || null,
            };
        }
        if (form.elements.section_order) {
            payload.section_order = value('section_order').split(',').map(item => item.trim()).filter(Boolean);
            payload.report_contents = Object.fromEntries(Array.from(form.querySelectorAll('[data-report-content]'), field => [field.dataset.reportContent, field.value]));
        }
        return payload;
    }
    const headers = {'Content-Type':'application/json', Accept:'application/json', 'X-CSRF-TOKEN':value('_token')};
    const sample = document.getElementById('system-pdf-sample');
    sample?.addEventListener('click', async () => {
        if (!form.reportValidity()) return;
        const feedback = document.getElementById('system-pdf-sample-status');
        sample.disabled = true;
        feedback.textContent = 'Gerando PDF…';
        try {
            const response = await fetch(sampleUrl, {method:'POST', headers, body:JSON.stringify(settings())});
            if (!response.ok || !response.headers.get('Content-Type')?.includes('application/pdf')) {
                const error = await response.json().catch(() => ({}));
                throw new Error(Object.values(error.errors ?? {}).flat()[0] || error.message || 'Erro ao gerar a amostra.');
            }
            await window.SgcDocuments.openPdf(await response.blob(), 'amostra-sistema.pdf', document.querySelector('main h1').textContent);
            feedback.textContent = '';
        } catch (error) { feedback.textContent = error.message; }
        finally { sample.disabled = false; }
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const submit = form.querySelector('button[type=submit]');
        submit.disabled = true;
        status.textContent = 'Salvando…';
        try {
            const response = await fetch(form.action, {method:value('_method') || 'POST', headers, body:JSON.stringify(settings())});
            const result = await response.json();
            if (!response.ok) throw new Error(Object.values(result.errors ?? {}).flat()[0] || result.message || 'Erro ao salvar.');
            status.textContent = result.message;
            if (result.redirect_url) location.assign(result.redirect_url);
        } catch (error) { status.textContent = error.message; }
        finally { submit.disabled = false; }
    });
})();
</script>
@endsection
