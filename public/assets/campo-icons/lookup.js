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
    let timer, version = 0;
    function select(item) {
        version++;
        list.replaceChildren();
        request.hidden = true;
        link.value = item?.id || '';
        if (item) field.value = item.name;
        status.textContent = item ? 'Vinculado ao catálogo · ' + item.name : hint;
        picker.dataset.inherited = item?.icon || '';
        if (!custom.value) picker.querySelector('[data-icon-preview]').src = picker.dataset.base + '/svg/' + (item?.icon || 'produto') + '.svg';
        if (item) form.elements.unit.focus();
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
        detail.textContent = [item.category, item.code].filter(Boolean).join(' · ');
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
