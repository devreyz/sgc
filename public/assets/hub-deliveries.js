(() => {
    const chart = document.querySelector('[data-hub-delivery-chart]');
    if (!chart) return;

    const host = chart.querySelector('[data-delivery-scroll]');
    const caption = chart.querySelector('[data-chart-caption]');
    const status = chart.querySelector('[data-delivery-status]');
    const previousButton = chart.querySelector('[data-delivery-back]');
    const nextButton = chart.querySelector('[data-delivery-forward]');
    const monthNav = chart.querySelector('[data-delivery-month-nav]');
    const calendarPane = chart.querySelector('[data-delivery-calendar-pane]');
    const chartsPane = chart.querySelector('[data-delivery-charts-pane]');
    const analyticsBody = chart.querySelector('[data-delivery-analytics-body]');
    const viewButtons = [...chart.querySelectorAll('[data-delivery-view]')];
    const periodButtons = [...chart.querySelectorAll('[data-analytics-period]')];
    const analyticsUrl = chart.dataset.deliveryAnalyticsUrl;

    const PALETTE = ['#167956', '#9cc924', '#2563eb', '#d97706', '#7c3aed', '#e11d48'];
    const STATUS_COLORS = {
        approved: '#167956',
        pending: '#d97706',
        rejected: '#e11d48',
        cancelled: '#64748b',
    };

    const esc = (v) => String(v ?? '').replace(/[&<>'"]/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;',
    }[c]));
    const fmtQty = (v) => new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 }).format(Number(v || 0));

    let loadingMonth = false;
    let activePeriod = '90d';
    let analyticsLoaded = false;

    function bindDayButtons() {
        host?.querySelectorAll('[data-chart-bar]').forEach((btn) => {
            btn.addEventListener('click', () => {
                host.querySelectorAll('[data-chart-bar]').forEach((other) => other.setAttribute('aria-pressed', 'false'));
                btn.setAttribute('aria-pressed', 'true');
                if (caption) caption.textContent = btn.dataset.chartBar || '';
            });
        });
    }

    async function loadMonth(direction) {
        if (loadingMonth || !host) return;
        const current = host.firstElementChild;
        const targetMonth = direction < 0 ? current?.dataset.previous : current?.dataset.next;
        if (!targetMonth) return;

        loadingMonth = true;
        host.setAttribute('aria-busy', 'true');
        if (previousButton) previousButton.disabled = true;
        if (nextButton) nextButton.disabled = true;
        if (status) status.textContent = '';

        try {
            const url = new URL(chart.dataset.hubDeliveryChart, window.location.href);
            url.searchParams.set('month', targetMonth);
            const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!response.ok || response.redirected) throw new Error('Month unavailable');
            const html = (await response.text()).trim();
            const tpl = document.createElement('template');
            tpl.innerHTML = html;
            const loaded = tpl.content.firstElementChild;
            if (loaded?.dataset.deliveryMonth !== targetMonth) throw new Error('Unexpected month');
            host.replaceChildren(loaded);
            bindDayButtons();
            if (caption) caption.textContent = 'Toque em um dia para ver o resumo.';
        } catch {
            if (status) status.textContent = 'Não foi possível carregar o mês. Tente novamente.';
        } finally {
            loadingMonth = false;
            host.setAttribute('aria-busy', 'false');
            if (previousButton) previousButton.disabled = false;
            if (nextButton) nextButton.disabled = false;
        }
    }

    function renderTimelineSvg(items) {
        if (!items?.length) {
            return '<p class="home-muted">Sem entregas registradas neste período.</p>';
        }
        const width = 360;
        const height = 148;
        const padBottom = 26;
        const padTop = 20;
        const innerH = height - padTop - padBottom;
        const maxVal = Math.max(1, ...items.map((i) => Number(i.count || 0)));
        const slot = width / items.length;
        const barW = Math.min(34, Math.max(10, slot * 0.62));

        const bars = items.map((item, idx) => {
            const count = Number(item.count || 0);
            const h = count > 0 ? Math.max(6, Math.round((count / maxVal) * innerH)) : 2;
            const x = Math.round(idx * slot + (slot - barW) / 2);
            const y = height - padBottom - h;
            const color = PALETTE[idx % PALETTE.length];
            return `
                <g>
                    <title>${esc(item.label)}: ${count} entrega(s) · ${fmtQty(item.quantity)}</title>
                    <rect x="${x}" y="${y}" width="${barW}" height="${h}" rx="6" fill="${color}" opacity="${count > 0 ? '0.92' : '0.22'}" />
                    ${count > 0 ? `<text x="${x + barW / 2}" y="${y - 5}" text-anchor="middle" font-size="10" font-weight="700" fill="currentColor">${count}</text>` : ''}
                    <text x="${x + barW / 2}" y="${height - 8}" text-anchor="middle" font-size="9.5" fill="currentColor" opacity="0.72">${esc(item.label)}</text>
                </g>`;
        }).join('');

        return `<svg class="home-chart-bars-svg" viewBox="0 0 ${width} ${height}" role="img" aria-label="Evolução de entregas por período">${bars}</svg>`;
    }

    function renderAnalytics(data) {
        if (!analyticsBody) return;
        const maxQty = Math.max(1, ...(data.by_product || []).map((p) => Number(p.quantity || 0)));
        const productsHtml = (data.by_product || []).length
            ? data.by_product.map((p, idx) => {
                const pct = Math.max(4, Math.round((Number(p.quantity || 0) / maxQty) * 100));
                const color = PALETTE[idx % PALETTE.length];
                return `<div class="home-prod-row">
                    <strong>${esc(p.name)}</strong>
                    <span>${fmtQty(p.quantity)} ${esc(p.unit || '')}</span>
                    <span class="home-prod-track"><i style="width:${pct}%;background:${color}"></i></span>
                </div>`;
            }).join('')
            : '<p class="home-muted">Nenhum produto registrado no período.</p>';

        const statusHtml = (data.by_status || []).length
            ? `<div class="home-status-pills">${data.by_status.map((s) => {
                const color = STATUS_COLORS[s.status] || '#64748b';
                return `<span class="home-status-pill"><i style="background:${color}"></i>${esc(s.label)}: ${s.count}</span>`;
            }).join('')}</div>`
            : '';

        analyticsBody.innerHTML = `
            <div class="home-analytics-kpis">
                <div class="home-analytics-kpi"><small>Entregas</small><strong>${Number(data.total_deliveries || 0)}</strong></div>
                <div class="home-analytics-kpi"><small>Volume total</small><strong>${fmtQty(data.total_quantity)}</strong></div>
                <div class="home-analytics-kpi"><small>Produtos</small><strong>${Number(data.distinct_products || 0)}</strong></div>
            </div>
            <div class="home-chart-card">
                <h3>Entregas no período</h3>
                ${renderTimelineSvg(data.timeline || [])}
            </div>
            <div class="home-chart-card">
                <h3>Principais produtos</h3>
                <div class="home-prod-list">${productsHtml}</div>
                ${statusHtml}
            </div>
        `;
    }

    async function loadAnalytics(period = activePeriod) {
        if (!analyticsUrl || !analyticsBody) return;
        activePeriod = period;
        periodButtons.forEach((btn) => btn.classList.toggle('is-active', btn.dataset.analyticsPeriod === period));
        analyticsBody.innerHTML = '<p class="home-muted">Carregando gráficos…</p>';
        if (status) status.textContent = '';

        try {
            const url = new URL(analyticsUrl, window.location.href);
            url.searchParams.set('period', period);
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            if (!response.ok) throw new Error('Falha ao carregar');
            renderAnalytics(await response.json());
            analyticsLoaded = true;
        } catch {
            analyticsBody.innerHTML = '<p class="home-muted">Não foi possível carregar os gráficos agora.</p>';
        }
    }

    viewButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const mode = btn.dataset.deliveryView;
            viewButtons.forEach((other) => {
                const active = other === btn;
                other.classList.toggle('is-active', active);
                other.setAttribute('aria-selected', String(active));
            });
            const showCharts = mode === 'charts';
            if (calendarPane) calendarPane.hidden = showCharts;
            if (monthNav) monthNav.hidden = showCharts;
            if (chartsPane) chartsPane.hidden = !showCharts;
            if (showCharts && !analyticsLoaded) {
                loadAnalytics(activePeriod);
            }
        });
    });

    periodButtons.forEach((btn) => {
        btn.addEventListener('click', () => loadAnalytics(btn.dataset.analyticsPeriod));
    });

    previousButton?.addEventListener('click', () => loadMonth(-1));
    nextButton?.addEventListener('click', () => loadMonth(1));
    bindDayButtons();
})();
