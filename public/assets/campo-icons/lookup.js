(() => {
    const root = document.querySelector('[data-catalog-lookup]');
    if (!root) return;
    const form = root.closest('form');
    const picker = form.querySelector('[data-campo-icon-picker]');
    const {name: field, global_product_id: link, icon_key: custom} = form.elements;
    const status = root.querySelector('[data-lookup-status]');
    const list = root.querySelector('#catalog-matches');
    const request = root.querySelector('[data-request-entry]');
    const hint = 'Escolha uma sugestão para vincular ou salve apenas na organização.';
    const fiscalHint = form.querySelector('[data-fiscal-hint]');
    const fiscalFieldNames = new Set(['ncm', 'cest', 'cfop', 'fiscal_origin', 'unit']);
    let timer, version = 0;

    function clearAutofillFlag(event) {
        const el = event.target;
        if (!el || !el.name || !fiscalFieldNames.has(el.name)) return;
        if (el.dataset.programmatic === '1') return;
        delete el.dataset.autofilled;
    }
    form.addEventListener('input', clearAutofillFlag);
    form.addEventListener('change', clearAutofillFlag);

    function applySuggestedField(el, value, isSelect = false) {
        if (!el || value === null || value === undefined || String(value).trim() === '') return false;
        const nextVal = String(value).trim();
        const currentVal = String(el.value || '').trim();
        const isDefaultOrigin = el.name === 'fiscal_origin' && currentVal === '0';
        const isEmpty = currentVal === '' || (isSelect && el.name === 'unit' && el.dataset.autofilled === '1');
        if (!isEmpty && !isDefaultOrigin && el.dataset.autofilled !== '1') return false;
        if (isSelect && !Array.from(el.options || []).some((opt) => opt.value === nextVal)) return false;

        el.value = nextVal;
        el.dataset.autofilled = '1';
        if (isSelect) {
            el.dataset.programmatic = '1';
            el.dispatchEvent(new Event('change', { bubbles: true }));
            delete el.dataset.programmatic;
        }
        return true;
    }

    function updateGlobalFiscalData(item) {
        if (!item || !item.suggested_ncm && !item.suggested_cest && !item.suggested_cfop && !item.suggested_unit) {
            delete form.dataset.globalFiscal;
            return;
        }
        form.dataset.globalFiscal = JSON.stringify({
            ncm: item.suggested_ncm || null,
            cest: item.suggested_cest || null,
            cfop: item.suggested_cfop || null,
            fiscal_origin: item.suggested_fiscal_origin ?? 0,
            unit: item.suggested_unit || null,
            source: item.fiscal_source || null,
            label: item.fiscal_label || item.name || null,
        });
    }

    function select(item) {
        version++;
        list.replaceChildren();
        request.hidden = true;
        link.value = item?.id || '';
        if (item) field.value = item.name;
        status.textContent = item ? 'Vinculado ao catálogo · ' + item.name : hint;
        picker.dataset.inherited = item?.icon || '';
        if (!custom.value) picker.querySelector('[data-icon-preview]').src = picker.dataset.base + '/svg/' + (item?.icon || 'produto') + '.svg';
        updateGlobalFiscalData(item);
        if (item) {
            const appliedNcm = applySuggestedField(form.elements.ncm, item.suggested_ncm, false);
            applySuggestedField(form.elements.cest, item.suggested_cest, false);
            applySuggestedField(form.elements.cfop, item.suggested_cfop, true);
            applySuggestedField(form.elements.fiscal_origin, item.suggested_fiscal_origin, true);
            applySuggestedField(form.elements.unit, item.suggested_unit, true);

            if (fiscalHint && (item.suggested_ncm || item.suggested_cest || item.suggested_cfop || item.suggested_unit)) {
                const ncmLabel = item.suggested_ncm ? ' (NCM ' + item.suggested_ncm + ')' : '';
                fiscalHint.textContent = (appliedNcm || item.suggested_ncm)
                    ? 'Sugestão do catálogo Sinorb aplicada' + ncmLabel + '. Você pode editar qualquer código individualmente.'
                    : 'Sugestão do catálogo Sinorb disponível. Você pode editar qualquer código individualmente.';
            }
            form.elements.unit.focus();
        }
    }
    function suggestion(item) {
        const button = document.createElement('button');
        button.type = 'button';
        const img = new Image(38,38);
        img.alt = '';
        img.src = picker.dataset.base + '/svg/' + item.icon + '.svg';
        const text = document.createElement('span');
        text.textContent = item.name;
        const detail = document.createElement('small');
        const parts = [item.category, item.code];
        if (item.suggested_ncm) parts.push('NCM ' + item.suggested_ncm);
        detail.textContent = parts.filter(Boolean).join(' · ');
        text.append(detail);
        button.append(img, text);
        button.onclick = () => select(item);
        list.append(button);
    }
    field.addEventListener('input', () => {
        clearTimeout(timer);
        select(null);
        const current = version;
        const term = field.value.trim();
        if (!term) return;
        status.textContent = 'Buscando no catálogo…';
        timer = setTimeout(async () => {
            try {
                const response = await fetch(root.dataset.search + '?q=' + encodeURIComponent(term), {headers:{Accept:'application/json'}});
                if (!response.ok) throw Error();
                const items = await response.json();
                if (current !== version) return;
                items.forEach(suggestion);
                status.textContent = items.length ? hint : 'Nenhuma correspondência. Você pode solicitar a inclusão sem perder este cadastro.';
                request.textContent = items.length ? 'Não encontrei · Solicitar inclusão' : 'Solicitar inclusão no catálogo';
                request.hidden = items.some(item => item.name.localeCompare(term, 'pt-BR', {sensitivity:'base'}) === 0);
            } catch {
                if (current === version) status.textContent = 'Busca indisponível. Edite o nome para tentar novamente.';
            }
        }, 260);
    });
    request.onclick = async () => {
        const current = version;
        request.disabled = true;
        try {
            const response = await fetch(root.dataset.request, {
                method:'POST', headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':form.elements._token.value},
                body:JSON.stringify({name:field.value.trim()})
            });
            const data = await response.json();
            if (current !== version) return;
            if (!response.ok) throw Error(data.errors?.name?.[0] || '');
            status.textContent = data.message + ' Se salvar agora, o produto ficará apenas na organização até ser vinculado.';
            request.hidden = true;
            list.replaceChildren();
        } catch (error) {
            if (current === version) status.textContent = error.message?.startsWith('Este produto') ? error.message : 'Não foi possível enviar. Confira a sessão e tente novamente.';
        } finally { request.disabled = false; }
    };
    status.textContent = link.value ? 'Vinculado ao catálogo · ' + field.value : hint;
    if (!link.value && field.value) field.dispatchEvent(new Event('input'));
})();
