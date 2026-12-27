(() => {
    if (window.campoConfirm) return;
    let active = false;
    window.campoConfirm = message => {
        if (active) return Promise.resolve(false);
        if (!window.HTMLDialogElement) return Promise.resolve(window.confirm(message));
        active = true;
        return new Promise(resolve => {
            const dialog = document.createElement('dialog');
            dialog.className = 'campo-confirm';
            dialog.setAttribute('aria-labelledby', 'campoConfirmTitle');
            dialog.setAttribute('aria-describedby', 'campoConfirmText');
            dialog.innerHTML = '<form method="dialog"><h2 id="campoConfirmTitle">Confirmar ação</h2><p id="campoConfirmText"></p><footer><button autofocus value="cancel">Voltar</button><button value="accept">Confirmar</button></footer></form>';
            dialog.querySelector('p').textContent = message;
            dialog.addEventListener('click', event => {
                if (event.target === dialog) dialog.close();
            });
            dialog.addEventListener('close', () => {
                dialog.remove();
                active = false;
                resolve(dialog.returnValue === 'accept');
            }, {once:true});
            document.body.append(dialog);
            dialog.showModal();
        });
    };

    const accepted = new WeakSet();
    document.addEventListener('submit', async event => {
        const form = event.target;
        const submitter = event.submitter;
        const message = submitter?.dataset.campoConfirm || form.dataset.campoConfirm;
        if (!message || accepted.has(form) || event.defaultPrevented) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (!await window.campoConfirm(message) || !form.isConnected) return;
        if (submitter && (submitter.form !== form || submitter.disabled)) return;
        accepted.add(form);
        try { form.requestSubmit(submitter || undefined); }
        finally { accepted.delete(form); }
    }, true);

    // Preserve the original select, its validation and its submitted value.
    const prepared = new WeakSet();
    window.campoSearchSelects = root => {
        if (window.SgcCustomControls) {
            window.SgcCustomControls.enhance(root || document);
            return;
        }
        root.querySelectorAll('select[data-campo-search]').forEach(select => {
            if (prepared.has(select)) return;
            if (select.options.length < 12 || select.multiple || select.disabled) return;
            prepared.add(select);
            const input = document.createElement('input');
            input.type = 'search';
            input.placeholder = select.dataset.campoSearch;
            input.setAttribute('aria-label', input.placeholder);
            input.className = 'campo-filter';
            const hint = document.createElement('small');
            hint.setAttribute('role','status');
            hint.className = 'campo-filter-status';
            const normalize = value => value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            const options = [...select.options].filter(option => !option.hidden);
            function filter() {
                const words = normalize(input.value).trim().split(/\s+/);
                let count = 0;
                for (const option of options) {
                    const matches = words.every(word => normalize(option.text).includes(word));
                    if (matches && !option.disabled) count++;
                    option.hidden = !option.selected && !matches;
                }
                hint.textContent = !input.value.trim() ? '' : count
                    ? count + ' resultado(s). Escolha na lista para alterar a seleção.'
                    : 'Nenhum resultado. A seleção foi mantida.';
            }
            input.addEventListener('input',filter);
            input.addEventListener('keydown', event => {
                if (event.key === 'Enter') { event.preventDefault(); select.focus(); }
            });
            select.addEventListener('change',()=>{ input.value=''; filter(); });
            if (root === document) select.form?.addEventListener('reset',()=>queueMicrotask(filter));
            const label = select.closest('label');
            const wrapper = document.createElement('div');
            wrapper.className = 'campo-filter-group';
            wrapper.append(input,hint);
            (label || select).before(wrapper);
        });
    };
    const runInitialSearchSelects = () => window.campoSearchSelects(document);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', runInitialSearchSelects, { once: true });
    } else {
        queueMicrotask(runInitialSearchSelects);
    }
})();
