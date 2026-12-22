(() => {
    const dialog = $('gd');
    const openBtn = $('gd-open');
    if (!dialog || !openBtn) return;

    const SCALE = 10000;
    const COLORS = ['#157347', '#0f5c8a', '#b45309', '#6d28d9', '#be123c', '#0e7490', '#4d7c0f', '#7c2d12'];
    const els = {
        project: $('gd-project'),
        close: $('gd-close'),
        loading: $('gd-loading'),
        form: $('gd-form'),
        byProduct: $('gd-by-product'),
        byMember: $('gd-by-member'),
        firstWrap: $('gd-first-wrap'),
        first: $('gd-first'),
        product: $('gd-product'),
        search: $('gd-search'),
        members: $('gd-members'),
        customer: $('gd-customer'),
        label: $('gd-label'),
        qty: $('gd-qty'),
        all: $('gd-all'),
        preview: $('gd-preview'),
        summary: $('gd-summary'),
        track: $('gd-track'),
        lines: $('gd-lines'),
        note: $('gd-note'),
        back: $('gd-back'),
        send: $('gd-send'),
    };

    const state = {
        mode: 'product',
        deliveries: [],
        priority: [],
        plan: null,
        operationKey: null,
        busy: false,
        loading: false,
        lastProjectId: null,
    };

    const toUnits = (value) => {
        if (typeof value === 'string') {
            const normalized = value.trim().replace(/\s+/g, '').replace(/\./g, (m, i, s) => s.includes(',') ? '' : m).replace(',', '.');
            const parsed = Number(normalized);
            return Number.isFinite(parsed) && parsed > 0 ? Math.round(parsed * SCALE) : 0;
        }
        const num = Number(value);
        return Number.isFinite(num) && num > 0 ? Math.round(num * SCALE) : 0;
    };

    const toApiDecimal = (units) => (units / SCALE).toFixed(4).replace(/\.?0+$/, '') || '0';
    const formatBr = (units, unit = '') => {
        const formatted = (units / SCALE).toLocaleString('pt-BR', { minimumFractionDigits: 0, maximumFractionDigits: 4 });
        return unit ? formatted + ' ' + unit : formatted;
    };
    const newUuid = () => {
        if (crypto?.randomUUID) return crypto.randomUUID();
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, token => {
            const random = crypto.getRandomValues(new Uint8Array(1))[0];
            return (token === 'x' ? random & 15 : (random & 3) | 8).toString(16);
        });
    };
    const producerColor = (index) => COLORS[index % COLORS.length];

    function setNote(text = '', isError = false) {
        els.note.textContent = text;
        els.note.style.color = isError ? 'var(--r-red, #b91c1c)' : '';
    }

    function currentProductId() {
        return Number(els.product.value) || null;
    }

    function currentCustomerId() {
        return Number(els.customer.value) || null;
    }

    function eligibleForProduct(productId) {
        return state.deliveries.filter(d => d.productId === productId && d.balanceUnits > 0);
    }

    function productList() {
        const map = new Map();
        for (const d of state.deliveries) {
            if (d.balanceUnits <= 0) continue;
            if (state.mode === 'member' && Number(els.first.value) && !map.has(d.productId)) {
                const firstHasProduct = state.deliveries.some(x => x.productId === d.productId && x.associateId === Number(els.first.value) && x.balanceUnits > 0);
                if (!firstHasProduct) continue;
            }
            const cur = map.get(d.productId) || { id: d.productId, name: d.productName, unit: d.productUnit, totalUnits: 0 };
            cur.totalUnits += d.balanceUnits;
            map.set(d.productId, cur);
        }
        if (map.size === 0 && state.mode === 'member') {
            for (const d of state.deliveries) {
                if (d.balanceUnits <= 0) continue;
                const cur = map.get(d.productId) || { id: d.productId, name: d.productName, unit: d.productUnit, totalUnits: 0 };
                cur.totalUnits += d.balanceUnits;
                map.set(d.productId, cur);
            }
        }
        return Array.from(map.values()).sort((a, b) => a.name.localeCompare(b.name, 'pt-BR'));
    }

    function allProducers() {
        const map = new Map();
        for (const d of state.deliveries) {
            if (d.balanceUnits <= 0) continue;
            const cur = map.get(d.associateId) || { id: d.associateId, name: d.associateName, totalUnits: 0 };
            cur.totalUnits += d.balanceUnits;
            map.set(d.associateId, cur);
        }
        return Array.from(map.values()).sort((a, b) => a.name.localeCompare(b.name, 'pt-BR'));
    }

    function producersForProduct(productId) {
        const map = new Map();
        for (const d of eligibleForProduct(productId)) {
            const cur = map.get(d.associateId) || { id: d.associateId, name: d.associateName, totalUnits: 0 };
            cur.totalUnits += d.balanceUnits;
            map.set(d.associateId, cur);
        }
        return Array.from(map.values()).sort((a, b) => a.name.localeCompare(b.name, 'pt-BR'));
    }

    function projectCustomers() {
        const allowedIds = Array.isArray(S.project?.customerIds) && S.project.customerIds.length
            ? new Set(S.project.customerIds.map(Number))
            : null;
        return ALL_CUSTOMERS.filter(c => !allowedIds || allowedIds.has(Number(c.id)));
    }

    function fillSelect(select, items, selectedValue = null, placeholder = '') {
        select.replaceChildren();
        if (placeholder) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = placeholder;
            select.append(opt);
        }
        for (const item of items) {
            const opt = document.createElement('option');
            opt.value = String(item.value);
            opt.textContent = item.label;
            select.append(opt);
        }
        if (selectedValue !== null && items.some(i => String(i.value) === String(selectedValue))) {
            select.value = String(selectedValue);
        } else if (!placeholder && items.length) {
            select.value = String(items[0].value);
        }
    }

    function refreshCustomers() {
        const prev = els.customer.value;
        const customers = projectCustomers();
        const def = prev || S.project?.defaultCustomerId || (customers[0]?.id ?? '');
        fillSelect(
            els.customer,
            customers.map(c => ({ value: c.id, label: c.name })),
            def,
            customers.length ? '' : 'Nenhum destino habilitado no projeto'
        );
    }

    function refreshFirstProducers() {
        const prev = Number(els.first.value) || null;
        const producers = allProducers();
        fillSelect(
            els.first,
            producers.map(p => ({ value: p.id, label: p.name })),
            prev,
            producers.length ? '' : 'Sem produtores com saldo'
        );
    }

    function refreshProducts() {
        const prev = currentProductId();
        const products = productList();
        fillSelect(
            els.product,
            products.map(p => ({ value: p.id, label: p.name + ' · saldo ' + formatBr(p.totalUnits, p.unit) })),
            prev,
            products.length ? '' : 'Nenhum produto com saldo disponível'
        );
        const selected = products.find(p => p.id === currentProductId());
        els.label.textContent = selected ? 'Quantidade (' + selected.unit + ')' : 'Quantidade';
    }

    function renderMembers() {
        const productId = currentProductId();
        const producers = productId ? producersForProduct(productId) : [];
        const unit = eligibleForProduct(productId)[0]?.productUnit || '';
        const validIds = new Set(producers.map(p => p.id));
        state.priority = state.priority.filter(id => validIds.has(id));
        if (state.mode === 'member') {
            const firstId = Number(els.first.value) || null;
            if (firstId && validIds.has(firstId)) {
                state.priority = [firstId, ...state.priority.filter(id => id !== firstId)];
            }
        }

        const query = (els.search.value || '').trim().toLocaleLowerCase('pt-BR');
        els.search.hidden = producers.length <= 5;
        const filtered = query
            ? producers.filter(p => p.name.toLocaleLowerCase('pt-BR').includes(query))
            : producers;

        els.members.replaceChildren();
        if (!filtered.length) {
            const empty = document.createElement('p');
            empty.className = 'gd-sub';
            empty.textContent = producers.length ? 'Nenhum produtor encontrado na busca.' : 'Nenhum saldo disponível para este produto.';
            els.members.append(empty);
            return;
        }

        filtered.forEach((producer, idx) => {
            const orderIdx = state.priority.indexOf(producer.id);
            const selected = orderIdx !== -1;
            const row = document.createElement('button');
            row.type = 'button';
            row.className = 'gd-row';
            row.setAttribute('aria-pressed', selected ? 'true' : 'false');
            row.style.setProperty('--producer', producerColor(selected ? orderIdx : idx));

            const nameSpan = document.createElement('span');
            nameSpan.textContent = (selected ? (orderIdx + 1) + 'º · ' : '') + producer.name;

            const qtySpan = document.createElement('span');
            qtySpan.className = 'gd-sub';
            qtySpan.textContent = formatBr(producer.totalUnits, unit);

            row.append(nameSpan, qtySpan);
            row.addEventListener('click', () => {
                if (state.busy) return;
                const pos = state.priority.indexOf(producer.id);
                if (pos === -1) state.priority.push(producer.id);
                else state.priority.splice(pos, 1);
                renderMembers();
                updateReadyState();
            });
            els.members.append(row);
        });
    }

    function updateReadyState() {
        if (state.plan) {
            els.send.disabled = state.busy;
            els.send.textContent = state.busy ? 'Distribuindo…' : 'Confirmar distribuição';
            return;
        }
        const productId = currentProductId();
        const customerId = currentCustomerId();
        const qtyUnits = toUnits(els.qty.value);
        const totalAvailable = productId
            ? eligibleForProduct(productId).reduce((sum, d) => sum + d.balanceUnits, 0)
            : 0;
        const ok = !state.loading && !state.busy && !!productId && !!customerId && qtyUnits > 0 && qtyUnits <= totalAvailable;
        els.send.disabled = !ok;
        els.send.textContent = 'Revisar divisão';

        if (!state.loading && productId && qtyUnits > totalAvailable) {
            setNote('A quantidade informada excede o saldo disponível (' + formatBr(totalAvailable) + ').', true);
        } else if (!state.loading) {
            setNote('');
        }
    }

    function buildPlan() {
        const productId = currentProductId();
        const customerId = currentCustomerId();
        const qtyUnits = toUnits(els.qty.value);
        if (!productId || !customerId || qtyUnits <= 0) return null;

        const pool = eligibleForProduct(productId);
        const totalAvailable = pool.reduce((sum, d) => sum + d.balanceUnits, 0);
        if (qtyUnits > totalAvailable) {
            setNote('Quantidade maior que o saldo disponível.', true);
            return null;
        }

        const priorityMap = new Map(state.priority.map((id, i) => [id, i]));
        const ordered = [...pool].sort((a, b) => {
            const pa = priorityMap.has(a.associateId) ? priorityMap.get(a.associateId) : Number.MAX_SAFE_INTEGER;
            const pb = priorityMap.has(b.associateId) ? priorityMap.get(b.associateId) : Number.MAX_SAFE_INTEGER;
            if (pa !== pb) return pa - pb;
            const cmpDate = (a.date || '').localeCompare(b.date || '');
            if (cmpDate !== 0) return cmpDate;
            return a.id - b.id;
        });

        let remaining = qtyUnits;
        const allocations = [];
        for (const d of ordered) {
            if (remaining <= 0) break;
            if (allocations.length >= 100) {
                setNote('A divisão ultrapassou o limite de 100 entregas em uma única operação. Informe uma quantidade menor.', true);
                return null;
            }
            const take = Math.min(d.balanceUnits, remaining);
            if (take <= 0) continue;
            allocations.push({
                id: d.id,
                associate_id: d.associateId,
                associate_name: d.associateName,
                date: d.date,
                unit: d.productUnit,
                balanceUnits: d.balanceUnits,
                quantityUnits: take,
                balance: toApiDecimal(d.balanceUnits),
                quantity: toApiDecimal(take),
            });
            remaining -= take;
        }

        if (remaining > 0 || !allocations.length) {
            setNote('Não foi possível montar uma divisão exata com os saldos atuais.', true);
            return null;
        }

        const customerName = projectCustomers().find(c => Number(c.id) === customerId)?.name || 'Destino';
        const productName = pool[0]?.productName || 'Produto';
        const productUnit = pool[0]?.productUnit || '';

        return {
            project_id: Number(S.project.id),
            product_id: productId,
            product_name: productName,
            unit: productUnit,
            customer_id: customerId,
            customer_name: customerName,
            quantityUnits: qtyUnits,
            quantity: toApiDecimal(qtyUnits),
            allocations,
        };
    }

    function showPreview(plan) {
        state.plan = plan;
        state.operationKey = newUuid();
        els.form.hidden = true;
        els.preview.hidden = false;
        els.back.hidden = false;
        els.summary.textContent =
            formatBr(plan.quantityUnits, plan.unit) + ' de ' + plan.product_name +
            ' para ' + plan.customer_name +
            ' (' + plan.allocations.length + (plan.allocations.length === 1 ? ' entrega)' : ' entregas)');

        const colorByProducer = new Map();
        const getColor = (assocId) => {
            if (!colorByProducer.has(assocId)) colorByProducer.set(assocId, producerColor(colorByProducer.size));
            return colorByProducer.get(assocId);
        };

        els.track.replaceChildren();
        els.lines.replaceChildren();
        for (const alloc of plan.allocations) {
            const color = getColor(alloc.associate_id);
            const seg = document.createElement('span');
            seg.style.width = ((alloc.quantityUnits / plan.quantityUnits) * 100).toFixed(3) + '%';
            seg.style.background = color;
            els.track.append(seg);

            const line = document.createElement('div');
            line.className = 'gd-row';
            line.style.setProperty('--producer', color);
            line.style.border = '1px solid var(--r-border-2)';
            line.style.borderRadius = '12px';
            line.style.padding = '10px 12px';

            const left = document.createElement('span');
            const formattedDate = alloc.date ? alloc.date.split('-').reverse().join('/') : '';
            left.textContent = alloc.associate_name + (formattedDate ? ' · ' + formattedDate : '');

            const right = document.createElement('strong');
            right.textContent = formatBr(alloc.quantityUnits, alloc.unit);

            line.append(left, right);
            els.lines.append(line);
        }

        setNote('Confira a divisão antes de confirmar.');
        updateReadyState();
        els.preview.focus();
    }

    function backToEdit() {
        state.plan = null;
        state.operationKey = null;
        els.preview.hidden = true;
        els.back.hidden = true;
        els.form.hidden = false;
        setNote('');
        updateReadyState();
    }

    async function loadDeliveries() {
        if (!S.project?.id) return;
        state.loading = true;
        state.plan = null;
        state.operationKey = null;
        els.form.hidden = true;
        els.preview.hidden = true;
        els.back.hidden = true;
        els.loading.hidden = false;
        els.loading.textContent = 'Carregando saldos disponíveis…';
        els.send.disabled = true;
        setNote('');

        try {
            const res = await fetch(ROUTES.deliveries(S.project.id) + '?_=' + Date.now(), {
                cache: 'no-store',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'Cache-Control': 'no-cache' },
            });
            if (!res.ok) throw new Error('Erro ' + res.status);
            const raw = await res.json();
            state.deliveries = (Array.isArray(raw) ? raw : [])
                .filter(d => d.status === 'approved' && toUnits(d.returnableQty ?? (Number(d.qty) - Number(d.distributedQty || 0))) > 0)
                .map(d => ({
                    id: Number(d.id),
                    productId: Number(d.productId),
                    associateId: Number(d.associateId),
                    productName: d.productName || 'Produto',
                    productUnit: d.productUnit || '',
                    associateName: d.associateName || 'Produtor',
                    date: d.date || '',
                    balanceUnits: toUnits(d.returnableQty ?? (Number(d.qty) - Number(d.distributedQty || 0))),
                }));

            if (state.lastProjectId !== S.project.id) {
                state.priority = [];
                state.lastProjectId = S.project.id;
            }

            if (!state.deliveries.length) {
                els.loading.textContent = 'Não há entregas aprovadas com saldo disponível neste projeto.';
                return;
            }

            els.loading.hidden = true;
            els.form.hidden = false;
            refreshFirstProducers();
            refreshProducts();
            refreshCustomers();
            renderMembers();
            updateReadyState();
        } catch (err) {
            els.loading.textContent = 'Não foi possível carregar os saldos agora. Tente novamente.';
            setNote(err?.message || 'Erro de conexão.', true);
        } finally {
            state.loading = false;
            updateReadyState();
        }
    }

    async function submitPlan() {
        if (!state.plan || state.busy) return;
        const plan = state.plan;
        state.busy = true;
        els.back.disabled = true;
        els.close.disabled = true;
        updateReadyState();
        setNote('Registrando distribuição agrupada…');

        const payload = {
            operation_key: state.operationKey,
            project_id: plan.project_id,
            product_id: plan.product_id,
            customer_id: plan.customer_id,
            quantity: plan.quantity,
            allocations: plan.allocations.map(a => ({
                id: a.id,
                associate_id: a.associate_id,
                quantity: a.quantity,
                balance: a.balance,
            })),
        };

        try {
            const url = ROUTES.del(plan.allocations[0].id) + '/distribute';
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': registerCsrfToken(),
                },
                body: JSON.stringify(payload),
            });
            const body = await res.json().catch(() => ({}));
            if (res.status === 409) {
                setNote(body.message || 'Os saldos foram alterados. Atualizando…', true);
                state.busy = false;
                els.back.disabled = false;
                els.close.disabled = false;
                await loadDeliveries();
                return;
            }
            if (!res.ok || !body.success) {
                const firstError = body.errors ? Object.values(body.errors).flat()[0] : null;
                setNote(firstError || body.message || 'Não foi possível concluir a distribuição.', true);
                return;
            }

            if (typeof toast === 'function') {
                toast('Distribuição concluída (' + body.count + (body.count === 1 ? ' entrega).' : ' entregas).'), 'success');
            }
            state.plan = null;
            state.operationKey = null;
            dialog.close();
            if (S.project?.id) {
                loadProjectDeliveries(S.project.id, true);
                loadDemands(S.project.id);
            }
        } catch {
            setNote('Falha de rede ao enviar. Toque novamente para tentar com segurança.', true);
        } finally {
            state.busy = false;
            els.back.disabled = false;
            els.close.disabled = false;
            updateReadyState();
        }
    }

    function setMode(mode) {
        state.mode = mode;
        els.byProduct.setAttribute('aria-pressed', mode === 'product' ? 'true' : 'false');
        els.byMember.setAttribute('aria-pressed', mode === 'member' ? 'true' : 'false');
        els.firstWrap.hidden = mode !== 'member';
        refreshProducts();
        renderMembers();
        updateReadyState();
    }

    openBtn.addEventListener('click', () => {
        if (!S.project?.id) {
            if (typeof toast === 'function') toast('Selecione um projeto antes de distribuir.', 'info');
            return;
        }
        els.project.textContent = S.project.title || '';
        els.qty.value = '';
        els.search.value = '';
        if (!dialog.open) dialog.showModal();
        loadDeliveries();
    });

    els.close.addEventListener('click', () => {
        if (!state.busy && dialog.open) dialog.close();
    });

    dialog.addEventListener('cancel', (event) => {
        if (state.busy) event.preventDefault();
    });

    els.byProduct.addEventListener('click', () => setMode('product'));
    els.byMember.addEventListener('click', () => setMode('member'));
    els.first.addEventListener('change', () => {
        refreshProducts();
        renderMembers();
        updateReadyState();
    });
    els.product.addEventListener('change', () => {
        const products = productList();
        const selected = products.find(p => p.id === currentProductId());
        els.label.textContent = selected ? 'Quantidade (' + selected.unit + ')' : 'Quantidade';
        renderMembers();
        updateReadyState();
    });
    els.customer.addEventListener('change', updateReadyState);
    els.search.addEventListener('input', renderMembers);
    els.qty.addEventListener('input', updateReadyState);

    dialog.querySelectorAll('[data-increment]').forEach(btn => {
        btn.addEventListener('click', () => {
            const inc = toUnits(btn.dataset.increment);
            const cur = toUnits(els.qty.value);
            els.qty.value = toApiDecimal(cur + inc).replace('.', ',');
            updateReadyState();
        });
    });

    els.all.addEventListener('click', () => {
        const productId = currentProductId();
        if (!productId) return;
        const total = eligibleForProduct(productId).reduce((sum, d) => sum + d.balanceUnits, 0);
        els.qty.value = toApiDecimal(total).replace('.', ',');
        updateReadyState();
    });

    els.back.addEventListener('click', () => {
        if (!state.busy) backToEdit();
    });

    els.send.addEventListener('click', () => {
        if (state.busy) return;
        if (state.plan) {
            submitPlan();
            return;
        }
        const plan = buildPlan();
        if (plan) showPreview(plan);
    });
})();
