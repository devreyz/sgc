@extends('layouts.campo')
@section('title', 'Planejamento do projeto')
@section('page-title', 'Planejamento')
@section('page-subtitle', $project->title)
@section('user-role', 'Registrador')
@section('content')
@include('delivery._campo-style')
<div class="delivery-campo">

@php
    $projectStatusValue = $project->status instanceof \BackedEnum ? $project->status->value : (string) ($project->status ?? '');
    $bentoNavigation = \App\Support\PortalNavigation::make(
        'delivery',
        'planning',
        $currentTenant->slug ?? request()->route('tenant'),
        ['project_id' => $project->id, 'project_active' => $projectStatusValue === 'active']
    );
    $base = route('delivery.projects.planning', ['tenant' => $currentTenant->slug, 'project' => $project->id]);
    $store = fn($action) => route('delivery.projects.planning.store', ['tenant' => $currentTenant->slug, 'project' => $project->id, 'action' => $action]);
    $num = fn($value) => $value === null ? 'Não calculável' : number_format((float) $value, 4, ',', '.');
@endphp
<style>
.planning{display:grid;gap:1rem;width:100%;max-width:var(--app-workspace-max,1760px);margin:auto;color:var(--ui-color-text)}
.planning section,.planning details{position:relative;padding:1.15rem 1.25rem;margin:0;background:var(--ui-color-surface);border:1px solid var(--ui-color-border);border-radius:var(--ui-radius-card,1.25rem);box-shadow:var(--ui-shadow-sm);overflow:hidden}
.planning section:first-of-type::before{content:"";position:absolute;inset:0 0 auto;height:3px;background:var(--theme-gradient-accent-bar,var(--ui-color-accent))}
.planning details{margin:.65rem 0;padding:.9rem 1rem;background:var(--ui-color-surface-soft)}
.planning h2{font-size:1.12rem;font-weight:800;letter-spacing:-.02em;margin:0 0 .75rem;color:var(--ui-color-text)}
.planning summary{cursor:pointer;font-weight:750;color:var(--ui-color-text)}
.planning .fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:.8rem;margin:.85rem 0}
.planning label{display:flex;flex-direction:column;gap:.35rem;font-size:.82rem;font-weight:700;color:var(--ui-color-text-secondary)}
.planning :is(input,select,textarea){border:1px solid var(--ui-color-border-strong,var(--ui-color-border));border-radius:var(--ui-radius-control,12px);padding:.55rem .75rem;background:var(--ui-color-surface);color:var(--ui-color-text);min-width:0;min-height:42px;font:inherit;font-size:.88rem}
.planning :is(input,select,textarea):focus{border-color:var(--ui-color-primary);box-shadow:0 0 0 3px color-mix(in srgb,var(--ui-color-primary) 16%,transparent);outline:none}
.planning textarea{min-height:80px;resize:vertical}
.planning :is(button,.link){display:inline-flex;align-items:center;justify-content:center;gap:.45rem;min-height:42px;padding:.58rem 1rem;border-radius:var(--ui-radius-control,12px);background:var(--theme-gradient-brand,var(--ui-color-primary));color:var(--theme-on-emerald,var(--ui-color-surface));border:0;cursor:pointer;font-weight:750;font-size:.84rem;text-decoration:none;box-shadow:var(--ui-shadow-primary,none);transition:filter .15s,transform .15s}
.planning :is(button,.link):hover{filter:brightness(1.06);transform:translateY(-1px)}
.planning table{width:100%;border-collapse:collapse;font-size:.82rem}
.planning :is(td,th){padding:.65rem .75rem;text-align:left;border-bottom:1px solid var(--ui-color-border);color:var(--ui-color-text)}
.planning th{background:var(--ui-color-table-head,var(--ui-color-surface-soft));color:var(--ui-color-text-secondary);font-size:.74rem;font-weight:800;text-transform:uppercase;letter-spacing:.04em}
.planning tbody tr:hover{background:var(--ui-color-row-hover,var(--ui-color-surface-soft))}
.planning .scroll{overflow:auto;border:1px solid var(--ui-color-border);border-radius:14px;background:var(--ui-color-surface)}
.planning .muted{font-size:.84rem;color:var(--ui-color-text-secondary)}
.planning .error{padding:.85rem 1rem;border-radius:12px;background:var(--ui-color-danger-soft);border:1px solid color-mix(in srgb,var(--ui-color-danger) 25%,transparent);color:var(--ui-color-danger-strong,var(--ui-color-danger));font-weight:600}
.planning nav{display:flex;gap:.45rem;flex-wrap:nowrap;overflow-x:auto;padding:.35rem .1rem .55rem;scrollbar-width:thin}
.planning nav a{flex:0 0 auto;display:inline-flex;align-items:center;min-height:38px;padding:.45rem .9rem;border-radius:999px;border:1px solid var(--ui-color-border);background:var(--ui-color-surface);color:var(--ui-color-text-secondary);font-size:.8rem;font-weight:700;text-decoration:none;white-space:nowrap;transition:background .15s,border-color .15s,color .15s}
.planning nav a:hover{border-color:var(--ui-color-primary);background:var(--ui-color-brand-soft,var(--ui-color-primary-soft));color:var(--ui-color-primary)}
.planning form{margin:.6rem 0}
.planning :target{outline:2px solid var(--ui-color-primary);outline-offset:3px}
</style>
<div class="planning">
@if(in_array(strtolower((string) $project->type), ['paa', 'pnae'], true) && auth()->user()?->can('view_accounting_processes'))
    <a class="link" href="{{ route('accounting.program-documents.index', ['tenant' => $currentTenant->slug, 'project' => $project->id]) }}">Documentos de fornecimento</a>
@endif
<nav><a href="{{ route('delivery.projects.deliveries', ['tenant' => $currentTenant->slug, 'project' => $project->id]) }}">← Entregas</a><a href="#publico">Público</a><a href="#produtos">Produtos</a><a href="#criterios">Critérios</a><a href="#atendimento">Atendimento</a><a href="#consumo">Consumo e conformidade</a><a href="#nutricao">Nutrição</a><a href="#cardapios">Receitas e cardápios</a></nav>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<section><h2>Visão geral</h2><p>Registre o atendimento das distribuições para calcular consumo por período.</p><p class="muted">População de referência é contexto. Público atendido e cobertura determinam pessoa-dias. Durabilidade é uma restrição independente da cobertura.</p>
<form method="post" action="{{ $store('settings') }}">@csrf<div class="fields"><label>Cobertura padrão do projeto (dias)<input type="number" min="1" max="3660" name="default_coverage_days" value="{{ $settings?->default_coverage_days }}"></label></div><button>Salvar padrão</button></form></section>
<section id="publico"><h2>Público e população histórica</h2>
<form method="post" action="{{ $store('groups') }}">@csrf<div class="fields"><label>Nome do grupo<input name="name" required maxlength="255"></label><label>Tipo<input name="type" maxlength="100"></label><label>Unidade recebedora (opcional)<select name="customer_id"><option value="">Sem vínculo específico</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }}</option>@endforeach</select></label></div><button>Cadastrar grupo</button></form>
@foreach($groups as $group)<details><summary>{{ $group->name }}</summary><ul>@foreach($group->populationPeriods as $period)<li>{{ $period->effective_from->format('d/m/Y') }} a {{ $period->effective_to?->format('d/m/Y') ?? 'em aberto' }}: {{ $period->population }} pessoas · {{ $period->source }}</li>@endforeach</ul>
<form method="post" action="{{ $store('population') }}">@csrf<input type="hidden" name="beneficiary_group_id" value="{{ $group->id }}"><div class="fields"><label>População de referência<input type="number" name="population" min="0" required></label><label>Vigência inicial<input type="date" name="effective_from" required></label><label>Vigência final<input type="date" name="effective_to"></label><label>Fonte<input name="source" required maxlength="255"></label></div><p class="muted">Um novo período fecha o anterior em aberto. Intervalos sobrepostos são recusados.</p><button>Adicionar período</button></form></details>@endforeach
</section>
<section id="produtos"><h2>Cobertura, durabilidade e conversão de produtos</h2><p class="muted">Fator de conversão em gramas por unidade física. Informe apenas com fonte confiável; kg e g já têm conversão. Novas configurações aplicam-se quando o atendimento é salvo; relatórios emitidos preservam seus parâmetros.</p>
<form method="post" action="{{ $store('products') }}">@csrf<div class="fields"><label>Produto<select data-campo-search="Buscar produto" name="product_id" required>@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }} ({{ $product->unit }})</option>@endforeach</select></label><label>Cobertura padrão (dias)<input name="default_coverage_days" type="number" min="1" max="3660"></label><label>Durabilidade (dias)<input name="shelf_life_days" type="number" min="1" max="3660"></label><label>Gramas por unidade<input name="mass_conversion_factor" type="number" min="0.00000001" step="0.00000001"></label><label>Armazenamento<input name="storage_condition" maxlength="255"></label><label>Fonte<input name="source" required maxlength="255"></label><label>Vigência inicial<input name="effective_from" type="date" required></label><label>Vigência final<input name="effective_to" type="date"></label></div><button>Adicionar configuração</button></form>
<div class="scroll"><table><thead><tr><th>Produto</th><th>Vigência</th><th>Cobertura</th><th>Durabilidade</th><th>g/unidade</th><th>Fonte</th></tr></thead><tbody>@foreach($productProfiles as $profile)<tr><td>{{ $products->firstWhere('id', $profile->product_id)?->name }}</td><td>{{ $profile->effective_from->format('d/m/Y') }} a {{ $profile->effective_to?->format('d/m/Y') ?? 'em aberto' }}</td><td>{{ $profile->default_coverage_days ?? '—' }}</td><td>{{ $profile->shelf_life_days ?? 'padrão do produto' }}</td><td>{{ $profile->mass_conversion_factor ?? '—' }}</td><td>{{ $profile->source }}</td></tr>@endforeach</tbody></table></div></section>
<section id="criterios"><h2>Critérios versionados</h2><p class="muted">Cada versão é um conjunto completo de critérios. A versão mais recente com vigência compatível é usada na prévia. Emissões preservam as regras utilizadas. Adicione todos os critérios desejados antes de salvar a nova versão.</p>
<form method="post" action="{{ $store('rules') }}">@csrf<div class="fields"><label>Nome do conjunto<input name="name" required maxlength="255"></label><label>Origem<select name="source_type"><option value="internal">Interna</option><option value="project">Projeto</option><option value="notice">Edital</option><option value="agreement">Convênio</option><option value="municipal">Municipal</option><option value="state">Estadual</option><option value="federal">Federal</option><option value="other">Outra</option></select></label><label>Referência da fonte<input name="source_reference" required maxlength="255"></label><label>Vigência inicial<input type="date" name="effective_from" required></label><label>Vigência final<input type="date" name="effective_to"></label></div>
<div id="planning-rules"><div class="fields" data-planning-rule><label>Nome do critério<input name="rules[0][name]" required maxlength="255"></label><label>Métrica<select name="rules[0][metric]"><option value="daily_per_capita_g">g/pessoa/dia</option><option value="coverage_days_vs_shelf_life">Cobertura versus durabilidade</option></select></label><label>Operador<select name="rules[0][operator]"><option value="<=">≤</option><option value=">=">≥</option><option value="between">Entre</option></select></label><label>Limite (g/pessoa/dia)<input name="rules[0][value]" type="number" min="0" step="0.00000001"></label><label>Limite máximo (entre)<input name="rules[0][value_max]" type="number" min="0" step="0.00000001"></label><label>Escopo<select name="rules[0][evaluation_scope]"><option value="consumption_cycle">Ciclo completo</option><option value="report_period">Período consolidado</option></select></label><label>Severidade<select name="rules[0][severity]"><option value="warning">Atenção</option><option value="critical">Crítico</option><option value="info">Informação</option></select></label><label>Política<select name="rules[0][blocking_policy]"><option value="warning_only">Somente alerta</option><option value="report_block">Bloquear emissão do relatório</option></select></label></div></div><button type="button" id="planning-add-rule">Adicionar critério</button> <button>Criar nova versão</button></form>
@foreach($ruleSets as $set)<details><summary>{{ $set->name }} — versão {{ $set->version }} · {{ $set->effective_from->format('d/m/Y') }} a {{ $set->effective_to?->format('d/m/Y') ?? 'em aberto' }}</summary><p>{{ $set->source_type }}: {{ $set->source_reference }}</p>@foreach($set->rules as $rule)<p>{{ $rule->name }} · {{ $rule->metric }} {{ $rule->operator }} {{ $rule->value }} · {{ $rule->evaluation_scope }} · {{ $rule->severity }} · {{ $rule->blocking_policy }}</p>@endforeach</details>@endforeach
</section>
<section id="atendimento"><h2>Atendimento e consumo por distribuição</h2><p class="muted">Informe pessoas efetivamente atendidas. Pessoas únicas não são inferidas. Datas explícitas prevalecem sobre padrões. Validade real do estoque prevalece sobre validade manual. A edição registra o responsável na auditoria.</p>
@forelse($distributions as $distribution)
@php $profile = $distribution->consumptionProfile; @endphp
<details id="distribution-{{ $distribution->id }}"><summary>#{{ $distribution->id }} · {{ $distribution->delivery_date->format('d/m/Y') }} · {{ $distribution->product?->name }} · {{ $distribution->customer?->name }} · {{ $distribution->quantity }} {{ $distribution->product?->unit }} @if(!$profile) — atendimento pendente @endif</summary>
<form method="post" action="{{ $store('consumption') }}">@csrf<input type="hidden" name="distribution_id" value="{{ $distribution->id }}"><div class="fields">
<label>Grupo<select name="beneficiary_group_id"><option value="">Sem grupo</option>@foreach($groups as $group)<option value="{{ $group->id }}" @selected($profile?->beneficiary_group_id == $group->id)>{{ $group->name }}</option>@endforeach</select></label>
<label>Método de contagem<select name="count_method">@foreach(['served_people' => 'Público fixo', 'daily_attendance' => 'Atendimento diário', 'person_days_direct' => 'Pessoa-dias informados', 'not_applicable' => 'Não aplicável'] as $value => $label)<option value="{{ $value }}" @selected(($profile?->count_method ?? 'served_people') === $value)>{{ $label }}</option>@endforeach</select></label>
<label>Pessoas atendidas<input type="number" name="served_people" min="1" value="{{ $profile?->served_people }}"></label><label>Atendimentos (opcional)<input type="number" name="service_events" min="0" value="{{ $profile?->service_events }}"></label><label>Pessoa-dias diretos<input name="person_days_direct" type="number" min="0.00000001" step="0.00000001" value="{{ $profile?->person_days_direct }}"></label><label>Cobertura em dias<input type="number" name="coverage_days" min="1" max="3660"></label><label>Início do consumo<input type="date" name="coverage_start_date" value="{{ $profile?->coverage_start_date?->format('Y-m-d') }}"></label><label>Fim do consumo<input type="date" name="coverage_end_date" value="{{ $profile?->coverage_end_date?->format('Y-m-d') }}"></label><label>Validade manual<input type="date" name="expires_at" value="{{ $profile?->expiry_source === 'manual' ? $profile?->expires_at?->format('Y-m-d') : '' }}"></label>
</div><p class="muted">Durabilidade registrada: {{ $profile?->shelf_life_days_snapshot ?? $distribution->product?->shelf_life_days ?? 'não informada' }} dias. Validade detectada: {{ $profile?->expires_at?->format('d/m/Y') ?? 'não informada' }} ({{ match ($profile?->expiry_source) { 'stock' => 'estoque', 'manual' => 'informada', 'estimated_shelf_life' => 'estimada pela durabilidade', default => 'sem fonte' } }}). Para recalcular a cobertura por dias, limpe a data final.</p><label>Atendimento diário: uma linha por data, no formato AAAA-MM-DD;pessoas (inclua os dias com zero)<textarea name="daily_audiences_text" placeholder="2026-10-01;80">{{ $profile?->dailyAudiences->map(fn($row) => $row->date->format('Y-m-d').';'.$row->served_people)->implode("\n") }}</textarea></label><label>Observações<textarea name="notes" maxlength="5000">{{ $profile?->notes }}</textarea></label><button>Salvar atendimento</button></form></details>
@empty<p>Nenhuma distribuição ativa.</p>@endforelse
{{ $distributions->withQueryString()->links() }}
</section>
@include('delivery.partials.nutrition-planning')
@include('delivery.partials.menu-planning')
<section id="consumo"><h2>Consumo e conformidade por período</h2><form method="get" action="{{ $base }}#consumo"><div class="fields"><label>Data inicial<input type="date" name="date_from" value="{{ request('date_from') }}" required></label><label>Data final<input type="date" name="date_to" value="{{ request('date_to') }}" required></label><label>Análise<select name="analysis_mode"><option value="consumption">Consumo</option><option value="compliance" @selected(request('analysis_mode') === 'compliance')>Conformidade</option><option value="nutrition" @selected(request('analysis_mode') === 'nutrition')>Nutrição</option></select></label><label>Cliente/unidade<select name="customer_ids[]" multiple>@foreach($customers as $customer)<option value="{{ $customer->id }}" @selected(in_array($customer->id, (array) request('customer_ids', [])))>{{ $customer->name }}</option>@endforeach</select></label><label>Grupo<select name="beneficiary_group_ids[]" multiple>@foreach($groups as $group)<option value="{{ $group->id }}" @selected(in_array($group->id, (array) request('beneficiary_group_ids', [])))>{{ $group->name }}</option>@endforeach</select></label><label>Competência<select name="competency"><option value="consumption">Consumo (interseção dos ciclos)</option><option value="delivery" @selected(request('competency') === 'delivery')>Distribuição (data física)</option></select></label></div><button>Calcular prévia</button></form>
@if($report)
<p>{{ $report['summary']['calculated_cycles'] }} ciclos calculáveis · {{ $report['summary']['not_calculable_cycles'] }} precisam de informação · Estado: {{ $report['summary']['status'] }}</p>
<p>{{ $num($report['summary']['quantity_g']) }} g · {{ $num($report['summary']['person_days']) }} pessoa-dias · {{ $num($report['summary']['daily_per_capita_g']) }} g/pessoa/dia</p><p>Pessoas únicas: não disponível.</p>
<div class="scroll"><table><thead><tr><th>Distribuição</th><th>Produto</th><th>Quantidade física</th><th>Gramas atribuídas</th><th>Pessoa-dias</th><th>g/pessoa/dia</th><th>Pendências</th></tr></thead><tbody>@foreach($report['rows'] as $row)<tr><td><a href="{{ $base }}?distribution={{ $row['id'] }}#distribution-{{ $row['id'] }}">#{{ $row['id'] }}</a></td><td><x-campo-product-icon :name="$row['product']" :size="26" /> {{ $row['product'] }}</td><td>{{ $row['physical_quantity'] }} {{ $row['unit'] }}</td><td>{{ $num($row['quantity_g']) }}</td><td>{{ $num($row['person_days']) }}</td><td>{{ $num($row['daily_per_capita_g']) }}</td><td>{{ \App\Services\Planning\ConsumptionReportService::reasonLabel($row['reason']) }} @foreach($row['issues'] as $issue) {{ \App\Services\Planning\ConsumptionReportService::reasonLabel($issue) }}; @endforeach</td></tr>@endforeach</tbody></table></div>
<h2>Conformidade</h2><p>@foreach($report['compliance_counts'] as $state => $count) {{ $state }}: {{ $count }} · @endforeach</p>
@forelse($report['evaluations'] as $evaluation)<p>{{ $evaluation['rule']['name'] }} · versão {{ $evaluation['source']['version'] }} · {{ $evaluation['source']['source_reference'] }} · {{ $num($evaluation['actual']) }} {{ $evaluation['rule']['operator'] }} {{ $num($evaluation['limit']) }} · {{ $evaluation['status'] }}</p>@empty<p>Nenhum critério com vigência compatível.</p>@endforelse
@include('pdf.partials.nutrition-report')
<p class="muted">{{ $report['methodology'] }}</p>
@foreach(['pdf' => 'PDF', 'xlsx' => 'XLSX'] as $format => $label)<a class="link" href="{{ route('delivery.projects.reports.export', ['tenant' => $currentTenant->slug, 'project' => $project->id] + $report['filters'] + ['type' => 'product', 'format' => $format]) }}">Exportar {{ $label }}</a> @endforeach
@endif
<h2>Emissões preservadas</h2>@forelse($snapshots as $snapshot)<p><a href="{{ route('delivery.projects.planning.snapshot', ['tenant' => $currentTenant->slug, 'project' => $project->id, 'snapshot' => $snapshot->id]) }}">Snapshot #{{ $snapshot->id }} · {{ $snapshot->created_at->format('d/m/Y H:i') }} · {{ $snapshot->parameters['date_from'] }} a {{ $snapshot->parameters['date_to'] }}</a></p>@empty<p>A exportação preserva parâmetros, regras, origens e resultados.</p>@endforelse
</section></div>
<script>
(function () {
    const list = document.getElementById('planning-rules');
    document.getElementById('planning-add-rule').addEventListener('click', function () {
        const count = list.children.length;
        if (count >= 100) return;
        const row = list.firstElementChild.cloneNode(true);
        row.querySelectorAll('[name]').forEach(function (field) {
            field.name = field.name.replace(/rules\[\d+\]/, 'rules[' + count + ']');
            if (field.tagName === 'INPUT') field.value = '';
        });
        list.appendChild(row);
    });
    function openTarget() {
        const target = document.getElementById(location.hash.slice(1));
        if (target?.tagName === 'DETAILS') target.open = true;
    }
    openTarget();
    window.addEventListener('hashchange', openTarget);
})();
</script>
</div>
@endsection
