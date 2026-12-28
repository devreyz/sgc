@extends('layouts.campo')

@section('title', $config['label'])
@section('page-title', $config['label'])
@section('page-subtitle', $tenant->name)
@section('user-role', 'Financeiro')
@php
    $bentoNavigation = \App\Support\PortalNavigation::make('finance', 'management', $tenant->slug);
    $clientConfig = [
        'label' => $config['label'],
        'columns' => $config['columns'],
        'fields' => collect($config['fields'])->map(fn ($field) => \Illuminate\Support\Arr::except($field, ['rules']))->all(),
        'writable' => $config['writable'],
        'viewable' => $config['viewable'],
        'printable' => $config['printable'],
    ];
@endphp

@section('content')
@include('finance.partials.styles')
<style>
    .fm-toolbar{display:flex;gap:.55rem;align-items:end;justify-content:space-between;flex-wrap:wrap}.fm-search{display:flex;gap:.45rem;flex:1;max-width:560px}.fm-loading{padding:2rem;text-align:center;color:var(--color-text-secondary)}.fm-row-actions{display:flex;gap:.3rem}.fm-row-actions button{width:34px;height:34px}.fm-dialog{width:min(94vw,720px);max-height:88vh;border:1px solid var(--color-border);border-radius:8px;padding:0;background:var(--color-surface);color:var(--color-text)}.fm-dialog::backdrop{background:rgba(12,20,16,.5);backdrop-filter:blur(2px)}.fm-dialog-body{padding:1rem;overflow:auto;max-height:88vh}.fm-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.7rem}.fm-form .wide{grid-column:1/-1}.fm-pagination{display:flex;align-items:center;justify-content:space-between;gap:.7rem;margin-top:.8rem}.fm-readonly{padding:.75rem;border:1px solid var(--color-border);border-radius:7px;background:var(--color-surface-soft);font-size:.78rem;color:var(--color-text-secondary)}
    @media(max-width:640px){.fm-search{max-width:none;width:100%}.fm-form{grid-template-columns:1fr}.fm-form .wide{grid-column:auto}.fm-toolbar>.fin-btn{width:100%}.fin-table{min-width:680px}}
    .fm-page .fm-search {flex-wrap:wrap;max-width:none;align-items:end;min-width:0}
    #fm-options {display:contents}
    #fm-toggle {display:none}
    @media (max-width:640px) {
        .fm-page .fin-head p {display:none}
        #fm-toggle {display:inline-flex}
        #fm-toggle[aria-expanded=false] + #fm-options {display:none}
        #fm-toggle[aria-expanded=true] + #fm-options {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.6rem;flex-basis:100%}
        #fm-options label:has(select) {grid-column:1/-1}
    }
    .fm-page #fm-query {flex:1 1 12rem;min-width:0}
    .fm-page .fm-search label {display:grid;gap:.25rem;flex:1 1 9rem;min-width:0;font-size:.85rem}
    .fm-page .fm-search :is(input,select) {width:100%;min-width:0;min-height:44px}
    .fm-page .fm-pagination {flex-wrap:wrap}
    @media(max-width:640px){.fm-page #fm-query,.fm-page #fm-page{flex-basis:100%}.fm-page #fm-page{order:-1;text-align:center}}
</style>
<main class="fin-shell fm-page">
    <header class="fin-head"><div><h1>{{ $config['label'] }}</h1><p>Consulte os registros ou filtre a lista.</p></div><div class="fin-actions"><a class="fin-btn" href="{{ route('finance.index', ['tenant' => $tenant->slug]) }}"><i data-lucide="arrow-left"></i> Visão financeira</a></div></header>
    <section class="fin-card">
        <div class="fm-toolbar"><form id="fm-search" class="fm-search"><input class="fin-input" id="fm-query" type="search" aria-label="Buscar nesta lista" maxlength="100" name="q" placeholder="Buscar nesta lista">
            @if(!empty($config['list_filters']) || !empty($config['period_column']))
                <button type="button" class="fin-btn" id="fm-toggle" aria-expanded="false" aria-controls="fm-options">Filtros</button>
                <div id="fm-options">
            @foreach($config['list_filters'] ?? [] as $field => $definition)
                <label>{{ $field === 'status' ? 'Situação' : 'Tipo' }}
                    <select name="{{ $field }}" class="fin-select"><option value="">Todos</option>
                        @foreach($definition['options'] as $key => $title)<option value="{{ $key }}">{{ $title }}</option>@endforeach
                    </select>
                </label>
            @endforeach
            @if($config['period_column'] ?? null)
                @php $dateLabel = ['movement_date'=>'Movimento','due_date'=>'Vencimento','issued_at'=>'Emissão','payment_date'=>'Pagamento'][$config['period_column']]; @endphp
                <label>{{ $dateLabel }} de<input type="date" class="fin-input" name="from"></label>
                <label>Até<input type="date" class="fin-input" name="until"></label>
                <x-quick-period start="[name=from]" end="[name=until]" />
            @endif
                </div>
            @endif
            <button class="fin-btn" type="submit"><i data-lucide="search"></i><span>Buscar</span></button><button type="reset" class="fin-btn" hidden id="fm-clear">Limpar</button></form><button class="fin-btn fin-btn-primary" id="fm-create" type="button" hidden><i data-lucide="plus"></i> Novo registro</button></div>
        @if(!$config['writable'])<div class="fm-readonly" style="margin-top:.7rem">Somente leitura. Use a área de origem para faturar, pagar ou cancelar documentos.</div>@endif
        <div id="fm-message" role="status" style="margin-top:.7rem" hidden></div>
        <div class="fin-table-wrap" style="margin-top:.7rem"><table data-quick-table class="fin-table"><thead><tr id="fm-head"></tr></thead><tbody id="fm-body"><tr><td class="fm-loading">Carregando...</td></tr></tbody></table></div>
        <div class="fm-pagination"><button class="fin-btn" id="fm-prev" type="button"><i data-lucide="chevron-left"></i> Anterior</button><span id="fm-page" role="status"></span><button class="fin-btn" id="fm-next" type="button">Próxima <i data-lucide="chevron-right"></i></button></div>
    </section>
</main>
<dialog aria-labelledby="fm-dialog-title" class="fm-dialog" id="fm-dialog"><div class="fm-dialog-body"><div class="fin-section-title"><h2 id="fm-dialog-title">Novo registro</h2><button class="fin-icon-btn" id="fm-close" type="button" aria-label="Fechar"><i data-lucide="x"></i></button></div><p id="fm-error" role="alert" hidden></p><form id="fm-form" class="fm-form"></form><div class="fin-actions" style="justify-content:flex-end;margin-top:1rem"><button class="fin-btn" id="fm-cancel" type="button">Cancelar</button><button class="fin-btn fin-btn-primary" id="fm-save" type="button"><i data-lucide="save"></i> Salvar</button></div></div></dialog>
<dialog id="fm-detail" class="fm-dialog" aria-labelledby="fm-detail-title">
    <div class="fm-dialog-body">
        <div class="fin-section-title">
            <h2 id="fm-detail-title">Detalhes</h2>
            <form method="dialog"><button class="fin-icon-btn" aria-label="Fechar detalhes" autofocus><i data-lucide="x"></i></button></form>
        </div>
        <p role="status" id="fm-detail-status"></p>
        <dl class="grid gap-3 my-4 sm:grid-cols-2" id="fm-detail-fields"></dl>
        <a id="fm-detail-link" class="underline inline-flex items-center min-h-11">Abrir página completa</a>
    </div>
</dialog>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const config = @json($clientConfig);
    const baseUrl = {{ Illuminate\Support\Js::from(route('finance.management.data', ['tenant' => $tenant->slug, 'module' => $module])) }};
    const recordUrl = {{ Illuminate\Support\Js::from(route('finance.management.show', ['tenant' => $tenant->slug, 'module' => $module, 'record' => '__ID__'])) }};
    const printUrl = {{ Illuminate\Support\Js::from(route('finance.management.print', ['tenant' => $tenant->slug, 'module' => $module, 'record' => '__ID__'])) }};
    const csrf = @json(csrf_token());
    const state = { page: 1, query: '', rows: [], meta: {}, abilities: {}, editing: null, busy: false };
    const body = document.getElementById('fm-body'), head = document.getElementById('fm-head'), dialog = document.getElementById('fm-dialog'), form = document.getElementById('fm-form');
    const label = key => ({paid_amount:'Pago',movement_date:'Data',description:'Descrição',amount:'Valor',status:'Situação',type:'Tipo',receipt_year:'Ano',receipt_number:'Número',issued_at:'Emissão',total_net:'Total líquido',amount_paid:'Pago',service_order_id:'Ordem',payment_date:'Pagamento',final_amount:'Valor final',current_balance:'Saldo atual'}[key] || config.fields[key]?.label || key.replaceAll('_',' '));
    const format = (key, value) => {
        if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) && ['movement_date','payment_date','due_date','issued_at','valid_from','valid_until'].includes(key)) return value.split('-').reverse().join('/');
        const choices = config.fields[key]?.type === 'select' ? config.fields[key].options : null;
        if (choices && Object.prototype.hasOwnProperty.call(choices,value)) return choices[value];
        if (value == null || value === '') return '—';
        if(['amount','paid_amount','total_net','amount_paid','final_amount','current_balance','initial_balance','acquisition_value','current_value'].includes(key)) {
            return Number.isFinite(Number(value)) ? new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'}).format(Number(value)) : '—';
        }
        if(value === true || (config.fields[key]?.type === 'toggle' && value === 1)) return 'Sim'; if(value === false || (config.fields[key]?.type === 'toggle' && value === 0)) return 'Não'; return String(value); };
    const notify = (message, error=false) => { const box=document.getElementById('fm-message'); box.hidden=false; box.className='fin-alert'+(error?' fin-alert-error':''); box.textContent=message; };
    async function request(url, options={}) { const response=await fetch(url,{headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},credentials:'same-origin',...options}); if (!response.headers.get('content-type')?.includes('json')) {
            throw new Error('Resposta inesperada. Confira a sessão e o registro antes de tentar novamente.');
        }
        const payload = await response.json();
        if (!response.ok) {
            const field = Object.keys(payload.errors || {})[0];
            const error = new Error(payload.errors?.[field]?.[0] || payload.message || 'Não foi possível concluir.');
            error.field = field;
            throw error;
        }
        return payload; }
    function renderHead(){ head.replaceChildren(...config.columns.map(key=>{const th=document.createElement('th');th.textContent=label(key);return th;})); const th=document.createElement('th');th.textContent='Ações';head.append(th); }
    const detail = document.getElementById('fm-detail');
    const fields = document.getElementById('fm-detail-fields');
    let detailRequest;
    detail.addEventListener('close', () => {
        detailRequest?.abort();
        fields.replaceChildren();
    });

    async function showDetail(event) {
        if (!detail.showModal || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        const url = event.currentTarget.href;
        document.getElementById('fm-detail-link').href = url;
        const status = document.getElementById('fm-detail-status');
        status.textContent = 'Buscando detalhes…';
        fields.replaceChildren();
        detail.showModal();
        const controller = detailRequest = new AbortController();
        try {
            const {record} = await request(url, {signal:controller.signal});
            if (controller.signal.aborted || !detail.open) return;
            for (const [key,value] of Object.entries(record)) {
                const group = document.createElement('div');
                const term = document.createElement('dt');
                const description = document.createElement('dd');
                term.className = 'text-sm opacity-80';
                term.textContent = label(key);
                description.className = 'font-semibold break-words';
                description.textContent = format(key,value);
                group.append(term,description);
                fields.append(group);
            }
            status.textContent = '';
        } catch {
            if (!controller.signal.aborted) status.textContent = 'Não foi possível consultar. Verifique a conexão e o acesso ao registro.';
        }
    }

    function renderRows(){ body.replaceChildren(); if(!state.rows.length){const tr=document.createElement('tr'),td=document.createElement('td');td.colSpan=config.columns.length+1;td.className='fin-empty';td.textContent='Nenhum registro encontrado. Confira os filtros ou limpe a busca.';tr.append(td);body.append(tr);return;} state.rows.forEach(row=>{const tr=document.createElement('tr');config.columns.forEach(key=>{const td=document.createElement('td');td.textContent=format(key,row[key]);tr.append(td);});const td=document.createElement('td'),actions=document.createElement('div');actions.className='fm-row-actions';if(state.abilities.view){const view=document.createElement('a');view.className='fin-icon-btn';view.title='Ver detalhes';view.href=recordUrl.replace('__ID__',row.id);view.innerHTML='<i data-lucide="eye"></i>';view.setAttribute('aria-label','Ver detalhes do registro '+row.id);view.onclick=showDetail;actions.append(view);}if(state.abilities.print){const print=document.createElement('a');print.className='fin-icon-btn';print.title='Imprimir';print.target='_blank';print.rel='noopener';print.href=printUrl.replace('__ID__',row.id);print.innerHTML='<i data-lucide="printer"></i>';actions.append(print);}if(state.abilities.update){const edit=document.createElement('button');edit.className='fin-icon-btn';edit.type='button';edit.title='Editar';edit.innerHTML='<i data-lucide="pencil"></i>';edit.onclick=()=>openForm(row);actions.append(edit);}if(actions.childElementCount){td.append(actions);tr.append(td);}body.append(tr);});window.lucide?.createIcons(); }
    const toggle = document.getElementById('fm-toggle');
    function expandFilters(open) {
        toggle?.setAttribute('aria-expanded', String(open));
    }
    toggle?.addEventListener('click', () => expandFilters(toggle.getAttribute('aria-expanded') !== 'true'));
    document.getElementById('fm-search').addEventListener('invalid', () => expandFilters(true), true);
    let pendingList;
    async function load() {
        pendingList?.abort();
        const controller = pendingList = new AbortController();
        document.getElementById('fm-clear').hidden = !state.query;
        const applied = new URLSearchParams(state.query);
        applied.delete('q');
        if (toggle) toggle.textContent = applied.toString() ? 'Filtros ativos' : 'Filtros';
        const prev = document.getElementById('fm-prev');
        const next = document.getElementById('fm-next');
        const page = document.getElementById('fm-page');
        prev.disabled = next.disabled = true;
        page.textContent = 'Carregando…';
        body.setAttribute('aria-busy','true');
        body.replaceChildren();
        const cell = body.insertRow().insertCell();
        cell.colSpan = config.columns.length + 1;
        cell.className = 'fm-loading';
        cell.textContent = 'Carregando…';
        const timer = setTimeout(() => controller.abort(), 20000);
        try {
            const result = await request(baseUrl+'?page='+state.page+'&'+state.query, {signal:controller.signal});
            if (pendingList !== controller) return;
            state.rows = result.data;
            state.meta = result.meta;
            state.abilities = result.abilities;
            renderHead();
            if (!state.abilities.view && !state.abilities.update && !state.abilities.print) head.lastElementChild.remove();
            document.getElementById('fm-create').hidden = !state.abilities.create;
            renderRows();
            page.textContent = 'Página '+state.meta.current_page+' de '+state.meta.last_page+' · '+state.meta.total+' registro(s)';
            prev.disabled = state.meta.current_page <= 1;
            next.disabled = state.meta.current_page >= state.meta.last_page;
        } catch(error) {
            if (pendingList !== controller) return;
            if (error.field) expandFilters(true);
            page.textContent = 'Lista indisponível';
            const retry = document.createElement('button');
            retry.className = 'fin-btn';
            retry.type = 'button';
            retry.textContent = 'Tentar novamente';
            retry.onclick = load;
            cell.textContent = controller.signal.aborted ? 'Tempo de espera esgotado. ' : error.field ? error.message+' ' : 'Não foi possível carregar os registros. ';
            cell.append(retry);
        } finally {
            clearTimeout(timer);
            if (pendingList === controller) body.removeAttribute('aria-busy');
        }
    }
    function control(key, field, value){const wrap=document.createElement('label');wrap.className='fin-field'+(field.type==='textarea'?' wide':'');const span=document.createElement('span');span.className='fin-label';span.textContent=label(key);let input;if(field.type==='select'){input=document.createElement('select');input.className='fin-select';input.dataset.campoSearch='Buscar '+label(key).toLowerCase();Object.entries(field.options||{}).forEach(([optionValue,optionLabel])=>{const option=document.createElement('option');option.value=optionValue;option.textContent=optionLabel;input.append(option);});}else if(field.type==='textarea'){input=document.createElement('textarea');input.className='fin-textarea';}else if(field.type==='toggle'){input=document.createElement('input');input.type='checkbox';input.style.width='22px';input.style.height='22px';input.checked=Boolean(value); }else{input=document.createElement('input');input.className='fin-input';input.type=field.type==='money'||field.type==='number'?'number':field.type;
        if (input.type==='number') input.inputMode='decimal'; if(field.type==='money')input.step='0.01';}input.name=key;if(field.type!=='toggle')input.value=value??'';if(state.editing&&field.immutable_on_update){input.readOnly=true;input.title='Este valor compoe o historico da conta e nao pode ser alterado.';}wrap.append(span,input);return wrap;}
    const feedback = document.getElementById('fm-error');
    function openForm(row=null){if(state.busy)return;feedback.hidden=true;state.editing=row;form.replaceChildren(...Object.entries(config.fields).map(([key,field])=>control(key,field,row?.[key])));document.getElementById('fm-dialog-title').textContent=row?'Editar registro':'Novo registro';window.campoSearchSelects?.(form);dialog.showModal();}
    form.onsubmit = event => { event.preventDefault(); save(); };
    async function save(){if(state.busy || !form.reportValidity())return;
        feedback.hidden = true;
        form.querySelectorAll('[aria-invalid]').forEach(field => field.removeAttribute('aria-invalid'));state.busy=true;document.getElementById('fm-save').disabled=true;const data={};new FormData(form).forEach((value,key)=>data[key]=value);Object.entries(config.fields).forEach(([key,field])=>{if(field.type==='toggle')data[key]=form.elements[key].checked;});try{const url=state.editing?`${baseUrl}/${state.editing.id}`:baseUrl;const result=await request(url,{method:state.editing?'PUT':'POST',body:JSON.stringify(data)});dialog.close();notify(result.message);await load();}catch(error){
            feedback.hidden = false;
            feedback.textContent = error instanceof TypeError ? 'Conexão interrompida. Confira se o registro foi salvo antes de repetir.' : error.message;
            const field = error.field && form.elements.namedItem(error.field);
            if (field) {field.setAttribute('aria-invalid','true');field.focus();}
            if (!dialog.open) notify(feedback.textContent,true);
        }finally{state.busy=false;document.getElementById('fm-save').disabled=false;}}
    document.getElementById('fm-search').onreset=()=>{ expandFilters(false);state.query='';state.page=1;load(); };
    document.getElementById('fm-search').onsubmit=event=>{event.preventDefault();const filters = new URLSearchParams();
        for (const [key,value] of new FormData(event.target)) if (value.trim()) filters.set(key,value.trim());
        state.query=filters.toString();expandFilters(false);state.page=1;load();};document.getElementById('fm-create').onclick=()=>openForm();document.getElementById('fm-save').onclick=save;document.getElementById('fm-close').onclick=()=>dialog.close();document.getElementById('fm-cancel').onclick=()=>dialog.close();document.getElementById('fm-prev').onclick=()=>{state.page--;load();};document.getElementById('fm-next').onclick=()=>{state.page++;load();};renderHead();load();
});
</script>
@endsection
