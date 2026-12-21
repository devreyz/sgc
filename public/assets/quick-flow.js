(() => {
    const normalize = text => text.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase('pt-BR').trim();
    function period(today, option) {
        if (option === 'clear') return ['', ''];
        const date = new Date(today + 'T12:00:00Z');
        if (option === 'month') date.setUTCDate(1);
        if (option === 'week') date.setUTCDate(date.getUTCDate() - 6);
        return [date.toISOString().slice(0,10), today];
    }
    function priceUnits(value) {
        const text = value.trim().replace(',', '.');
        if (!/^\d+(?:\.\d{1,4})?$/.test(text)) return null;
        const [whole, fraction = ''] = text.split('.');
        return BigInt(whole + fraction.padEnd(4, '0'));
    }
    function matches(text, query) {
        const haystack = normalize(text);
        return normalize(query).split(/\s+/).every(word => haystack.includes(word));
    }
    if (typeof document === 'undefined') {
        module.exports = { period, priceUnits, matches };
        return;
    }
    document.querySelectorAll('[data-quick-once]').forEach(form => {
        const button = form.querySelector('button[type=submit],button:not([type])');
        function reset() {
            form.removeAttribute('aria-busy');
            button?.removeAttribute('aria-disabled');
        }
        form.addEventListener('submit', event => {
            if (event.defaultPrevented) return;
            if (form.getAttribute('aria-busy') === 'true') {
                event.preventDefault();
                return;
            }
            form.setAttribute('aria-busy','true');
            button?.setAttribute('aria-disabled','true');
            queueMicrotask(() => { if (event.defaultPrevented) reset(); });
        });
        window.addEventListener('pageshow',reset);
    });
    document.querySelectorAll('[data-quick-now]').forEach(button => {
        const input = button.previousElementSibling?.querySelector('input[type=datetime-local]');
        if (!input) return;
        button.hidden = false;
        button.addEventListener('click', () => {
            const now = new Date();
            now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
            input.value = now.toISOString().slice(0,16);
            input.dispatchEvent(new Event('input',{bubbles:true}));
            input.dispatchEvent(new Event('change',{bubbles:true}));
            input.focus();
        });
    });
    document.querySelectorAll('[data-quick-period]').forEach(group => {
        const scope = group.closest('form') || document;
        const fields = [group.dataset.start, group.dataset.end].map(key => scope.querySelector(key));
        if (!fields.every(Boolean)) return;
        group.hidden = false;
        group.addEventListener('click', event => {
            const button = event.target.closest('[data-period]');
            if (!button) return;
            const values = period(group.dataset.today, button.dataset.period);
            fields.forEach((field,i) => field.value = values[i]);
            fields[1].dispatchEvent(new Event('input',{bubbles:true}));
        });
    });
    document.querySelectorAll('[data-quick-filter]').forEach(group => {
        const list = document.getElementById(group.dataset.quickFilter);
        if (!list) return;
        const input = group.querySelector('input');
        const status = group.querySelector('[role=status]');
        function filter() {
            const items = [...list.children].filter(node => node.matches('tr,.acc-queue-row,article') || (node.matches('li') && node.querySelector('strong')));
            group.hidden = !items.length && !input.value;
            let count = 0;
            for (const item of items) {
                const show = matches(item.textContent, input.value);
                item.classList.toggle('quick-hidden', !show);
                if (show) count++;
            }
            status.textContent = !input.value ? '' : count ? count + ' de ' + items.length : 'Nenhum resultado nesta lista. Limpe a busca.';
        }
        input.addEventListener('input',filter);
        new MutationObserver(filter).observe(list,{childList:true});
        filter();
    });
    document.querySelectorAll('[data-quick-table]').forEach(table => {
        function labelRows() {
            if (!table.tHead) return;
            const titles = [...table.tHead.querySelectorAll('th')].map(th => th.textContent.trim());
            for (const row of table.querySelectorAll('tbody tr')) {
                if (row.cells.length !== titles.length) continue;
                [...row.cells].forEach((cell,i) => cell.dataset.quickLabel = titles[i] || 'Ações');
                row.classList.add('quick-row');
            }
        }
        new MutationObserver(labelRows).observe(table,{childList:true,subtree:true});
        labelRows();
    });
    document.querySelectorAll('[data-quick-price]').forEach(input => {
        const original = priceUnits(input.defaultValue);
        if (original === null) return;
        const hint = document.createElement('small');
        hint.setAttribute('role','status');
        hint.className = 'quick-change';
        input.form.append(hint);
        function compare() {
            const current = priceUnits(input.value);
            if (current === original || current === null) { hint.textContent = ''; return; }
            const delta = current - original;
            const cents = (delta < 0n ? -delta : delta).toString().padStart(5,'0');
            hint.textContent = 'Anterior R$ ' + input.defaultValue + ' · ' + (delta > 0n ? '+' : '−') + 'R$ ' + cents.slice(0,-4) + ',' + cents.slice(-4) + ' · Sem salvar';
        }
        input.addEventListener('input',compare);
        compare();
    });
})();
