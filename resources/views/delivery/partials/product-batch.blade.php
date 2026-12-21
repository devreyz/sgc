// Keep drafts specific to this tab, account, session, organization and project.
const batchKey = 'delivery-list:' + {{ Illuminate\Support\Js::from(hash('sha256', csrf_token().'|'.auth()->id().'|'.$currentTenant->id)) }} + ':' + INITIAL_PROJECT?.id;
let batch = null;
let draftStored = true;
try {
    const saved = JSON.parse(sessionStorage.getItem(batchKey));
    if (saved && Array.isArray(saved.products) && saved.products.length && saved.products.length <= 20 &&
        (saved.pending || Date.now() - saved.updated < 12 * 3600000)) batch = saved;
    else sessionStorage.removeItem(batchKey);
} catch { draftStored = false; }

function persistBatch() {
    try {
        if (batch) {
            batch.updated = Date.now();
            sessionStorage.setItem(batchKey, JSON.stringify(batch));
        } else sessionStorage.removeItem(batchKey);
        draftStored = true;
    } catch { draftStored = false; }
}

function batchDemand(row) {
    return S.demands.find(d => Number(d.product_id) === Number(row.product_id)
        && Number(d.id || 0) === Number(row.project_demand_id || 0));
}

$('f-notes').addEventListener('input',checkFormReady);
$('batch-cancel').onclick = () => {
    if ($('f-notes').value.trim()) return toast('Remova a observação antes de cancelar a seleção.', 'info');
    $('f-qty').value = '';
    resetProductSelector();
    $('batch-context').focus();
};

function renderBatch() {
    $('batch-cancel').hidden = !batch || !S.product || S.submitting;
    const panel = $('batch-panel');
    panel.hidden = !batch;
    if (!batch) return;
    const owner = ALL_ASSOCIATES.find(a => Number(a.id) === Number(batch.associate_id));
    const same = owner && Number(S.associate?.id) === Number(owner.id) && Number(S.project?.id) === Number(INITIAL_PROJECT.id);
    $('batch-context').textContent = (owner?.name || 'Produtor indisponível') + ' · ' +
        batch.delivery_date.split('-').reverse().join('/') + ' · ' + batch.products.length + ' de 20 produtos';
    const list = $('batch-list');
    list.replaceChildren();
    let ready = same && !S.loadingProjectId;
    batch.products.forEach((row,index) => {
        const demand = same && batchDemand(row);
        if (!demand) ready = false;
        const line = document.createElement('li');
        line.className = 'flex flex-wrap gap-2 items-center justify-between py-2';
        const label = document.createElement('span');
        label.textContent = (index+1)+'. '+(demand?.product_name || 'Produto #'+row.product_id)+' · '+
            String(row.quantity).replace('.',',')+' '+(demand?.product_unit || '')+' · Qualidade '+row.quality_grade;
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'quick-chip';
        remove.textContent = 'Remover';
        remove.setAttribute('aria-label','Remover '+label.textContent);
        remove.disabled = S.submitting || batch.pending;
        remove.onclick = () => {
            batch.products.splice(index,1);
            if (!batch.products.length) batch = null;
            persistBatch();
            checkFormReady();
        };
        line.append(label,remove);
        list.append(line);
    });
    $('batch-add').disabled ||= !same || batch.pending || batch.products.length >= 20;
    $('batch-discard').disabled = S.submitting;
    $('batch-save').disabled = S.submitting || !same || (!batch.pending && (!ready || !!S.product || !!$('f-notes').value.trim()));
    $('batch-save').textContent = S.submitting ? 'Registrando…' : batch.pending ? 'Verificar e concluir envio' : 'Registrar lista';
    $('batch-status').textContent = !same ? 'Selecione o produtor da lista para continuar.' :
        batch.pending ? 'Envio sem confirmação. Confira o histórico ou repita o mesmo envio com segurança.' :
        !ready ? 'Aguardando produtos do projeto. Remova itens indisponíveis.' :
        S.product ? 'Adicione o produto selecionado antes de concluir.' :
        $('f-notes').value.trim() ? 'Remova a observação ou registre individualmente.' :
        draftStored ? 'Rascunho nesta aba. Escolha outro produto ou confira a lista e registre.' : 'Rascunho só em memória. Não recarregue a página.';
}

$('batch-add').onclick = () => {
    const qty = $('f-qty');
    if (S.submitting || !S.associate || !S.product || batch?.pending) return;
    if (!qty.value || !qty.reportValidity() || qty.valueAsNumber <= 0) return;
    if ($('f-notes').value.trim() || PRODUCT_SUBSTITUTION.appliedNote)
        return toast('Registre separadamente os produtos com observações ou substituições.', 'info');
    const date = $('f-date').value;
    if (!date || (batch && (batch.delivery_date !== date || Number(batch.associate_id) !== Number(S.associate.id))))
        return toast('Use a mesma data e o mesmo produtor da lista.', 'error');
    if (batch?.products.some(row => Number(row.product_id) === Number(S.product.product_id)))
        return toast('Produto já incluído. Remova a linha anterior para corrigir.', 'error');
    if (!batch) {
        const uuid = 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, token => {
            const random = crypto.getRandomValues(new Uint8Array(1))[0];
            return (token === 'x' ? random & 15 : (random & 3) | 8).toString(16);
        });
        batch = {operation:uuid, associate_id:S.associate.id, delivery_date:date, products:[]};
    }
    batch.products.push({product_id:S.product.product_id,project_demand_id:S.product.id ?? null,
        quantity:qty.valueAsNumber.toFixed(3),quality_grade:S.quality});
    persistBatch();
    qty.value = '';
    $('quality-group').querySelector('[data-q="A"]').click();
    resetProductSelector();
    $('sel-product').focus({preventScroll:true});
    toast('Adicionado à lista. Ainda não registrado.', 'info');
};

$('batch-discard').onclick = () => $('batch-confirm').showModal();
$('batch-keep').onclick = () => $('batch-confirm').close();
$('batch-delete').onclick = () => {
    $('batch-confirm').close();
    if (S.submitting) return;
    batch = null;
    persistBatch();
    checkFormReady();
};

$('batch-save').onclick = async () => {
    if (!batch || S.submitting || $('batch-save').disabled) return;
    S.submitting = true;
    batch.pending = true;
    persistBatch();
    checkFormReady();
    const {operation,associate_id,delivery_date,products} = batch;
    let message;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(),30000);
    try {
        const response = await fetch(ROUTES.store, {
            method:'POST', signal:controller.signal,
            headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':CSRF},
            body:JSON.stringify({operation,associate_id,delivery_date,products})
        });
        const data = await response.json();
        if (response.status === 422 && data.errors) {
            batch.pending = false;
            persistBatch();
            const field = Object.keys(data.errors)[0];
            const index = field?.match(/^products\.(\d+)/);
            message = (index ? 'Item '+(Number(index[1])+1)+': ' : '') + (data.errors[field]?.[0] || data.message);
        } else if (response.ok && data.success && data.ids?.length === products.length) {
            batch = null;
            persistBatch();
            toast(products.length+' produto(s) registrados. Confira o histórico.', 'success');
            await loadProjectDeliveries(S.project.id,true);
            loadDemands(S.project.id);
        }
    } catch {
        if (!batch) toast('Lista salva. Atualize o histórico.', 'info');
    } finally {
        clearTimeout(timeout);
        S.submitting = false;
        checkFormReady();
        if (message) $('batch-status').textContent = message;
    }
};
