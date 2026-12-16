(() => {
    let catalogPromise;
    const normalize = value => String(value).normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
    document.querySelectorAll('[data-campo-icon-picker]').forEach(root => {
        const base = root.dataset.base;
        const input = root.querySelector('[name=icon_key]');
        const preview = root.querySelector('[data-icon-preview]');
        const trigger = root.querySelector('[data-icon-open]');
        const panel = root.querySelector('[data-icon-panel]');
        const search = root.querySelector('[data-icon-search]');
        const category = root.querySelector('[data-icon-category]');
        const results = root.querySelector('[data-icon-results]');
        const status = root.querySelector('[data-icon-status]');
        const more = root.querySelector('[data-icon-more]');
        let catalog, limit = 24;
        const choose = key => {
            input.value = key;
            preview.src = `${base}/svg/${key || root.dataset.inherited || 'produto'}.svg`;
            panel.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');
            trigger.focus();
        };
        preview.addEventListener('error', () => { if (!preview.src.endsWith('/produto.svg')) preview.src = `${base}/svg/produto.svg`; });
        function render() {
            if (!catalog) return;
            const term = normalize(search.value);
            const matches = catalog.items.filter(item => (!category.value || item.group === category.value) && normalize([item.id, item.name, ...item.aliases].join(' ')).includes(term));
            results.replaceChildren();
            matches.slice(0, limit).forEach(item => {
                const button = document.createElement('button');
                button.type = 'button'; button.className = 'ui-btn ui-btn--ghost flex flex-col gap-1 min-w-0';
                const img = document.createElement('img');
                img.src = `${base}/${item.svg}`; img.width = img.height = 48; img.alt = ''; img.loading = 'lazy';
                const label = document.createElement('span'); label.className = 'text-xs break-words whitespace-normal'; label.textContent = item.name;
                button.append(img, label); button.addEventListener('click', () => choose(item.id)); results.append(button);
            });
            status.textContent = `${Math.min(limit, matches.length)} de ${matches.length} ícones`;
            more.hidden = matches.length <= limit;
        }
        trigger.addEventListener('click', async () => {
            panel.hidden = !panel.hidden; trigger.setAttribute('aria-expanded', String(!panel.hidden));
            if (panel.hidden) return;
            try {
                if (!catalog) {
                    status.textContent = 'Carregando ícones…';
                    catalogPromise ||= fetch(`${base}/catalogo.json`).then(response => { if (!response.ok) throw Error('catalog'); return response.json(); }).catch(error => { catalogPromise = undefined; throw error; });
                    catalog = await catalogPromise;
                    Object.entries(catalog.groups).forEach(([key, value]) => category.add(new Option(value, key)));
                }
                render(); search.focus();
            } catch { status.textContent = 'Não foi possível carregar os ícones. Tente novamente.'; }
        });
        root.querySelector('[data-icon-reset]').addEventListener('click', () => choose(''));
        [search, category].forEach(el => el.addEventListener('input', () => { limit = 24; render(); }));
        more.addEventListener('click', () => { limit += 24; render(); });
    });
})();
