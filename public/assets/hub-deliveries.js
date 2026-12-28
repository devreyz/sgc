(() => {
    const chart = document.querySelector('[data-hub-delivery-chart]');
    if (!chart) return;

    const host = chart.querySelector('[data-delivery-scroll]');
    const caption = chart.querySelector('[data-chart-caption]');
    const status = chart.querySelector('[data-delivery-status]');
    const previousButton = chart.querySelector('[data-delivery-back]');
    const nextButton = chart.querySelector('[data-delivery-forward]');
    const todayJumpButton = chart.querySelector('[data-delivery-today-jump]');
    const monthNav = chart.querySelector('[data-delivery-month-nav]');
    const calendarPane = chart.querySelector('[data-delivery-calendar-pane]');
    const chartsPane = chart.querySelector('[data-delivery-charts-pane]');
    const analyticsBody = chart.querySelector('[data-delivery-analytics-body]');
    const viewToggle = chart.querySelector('.home-view-toggle');
    const viewButtons = [...chart.querySelectorAll('[data-delivery-view]')];
    const periodButtons = [...chart.querySelectorAll('[data-analytics-period]')];
    const analyticsUrl = chart.dataset.deliveryAnalyticsUrl;
    const dayUrl = chart.dataset.deliveryDayUrl;
    const currentMonthKey = chart.dataset.currentMonth || '';

    const dayDialog = document.getElementById('home-delivery-day-dialog');
    const dayTitle = document.getElementById('home-day-dialog-title');
    const daySubtitle = document.getElementById('home-day-dialog-subtitle');
    const dayBody = document.getElementById('home-day-dialog-body');
    const dayLink = document.getElementById('home-day-dialog-link');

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
    const fmtQty = (v) => new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 3 }).format(Number(v || 0));

    let loadingMonth = false;
    let activePeriod = '90d';
    let analyticsLoaded = false;
    let dayAbort = null;

    function syncTodayButton() {
        if (!todayJumpButton || !host) return;
        const shown = host.firstElementChild?.dataset.deliveryMonth || '';
        todayJumpButton.hidden = !currentMonthKey || shown === currentMonthKey;
    }

    function animateElement(el, cls) {
        if (!el) return;
        el.classList.remove('is-slide-next', 'is-slide-prev', 'is-fade-in', 'home-pane-enter');
        void el.offsetWidth;
        el.classList.add(cls);
    }

    function renderDayError(message) {
        if (!dayBody) return;
        dayBody.innerHTML = `<div class="home-day-item" style="grid-template-columns:auto minmax(0,1fr)">
            <span class="home-day-thumb" aria-hidden="true"><i class="ph-duotone ph-warning-circle"></i></span>
            <div class="home-day-copy"><strong>Não foi possível carregar</strong><span>${esc(message)}</span></div>
        </div>`;
    }

    function renderDayData(data) {
        if (!dayBody) return;
        if (dayTitle) dayTitle.textContent = `Entregas · ${data.short_date || data.date}`;
        if (daySubtitle) daySubtitle.textContent = data.label || '';
        if (dayLink && data.portal_url) dayLink.href = data.portal_url;

        const items = data.items || [];
        if (!items.length) {
            dayBody.innerHTML = `<div class="home-day-item" style="grid-template-columns:auto minmax(0,1fr)">
                <span class="home-day-thumb" aria-hidden="true"><i class="ph-duotone ph-calendar-x"></i></span>
                <div class="home-day-copy"><strong>Nenhuma entrega neste dia</strong><span>Escolha outro dia destacado no calendário.</span></div>
            </div>`;
            return;
        }

        const kpis = `<div class="home-day-kpis">
            <div class="home-day-kpi"><span>Entregas</span><strong>${Number(data.total_deliveries || 0)}</strong></div>
            <div class="home-day-kpi"><span>Volume</span><strong>${fmtQty(data.total_quantity)}</strong></div>
            <div class="home-day-kpi"><span>Produtos</span><strong>${Number(data.distinct_products || 0)}</strong></div>
        </div>`;

        const list = items.map((item) => {
            const thumb = item.product_icon_url
                ? `<span class="home-day-thumb"><img src="${esc(item.product_icon_url)}" alt="" loading="lazy"></span>`
                : `<span class="home-day-thumb" aria-hidden="true"><i class="ph-duotone ph-package"></i></span>`;
            const statusCls = ['approved', 'pending', 'rejected', 'cancelled'].includes(item.status) ? `is-${item.status}` : '';
            const distText = item.distributed_quantity > 0
                ? `<span>Distribuído: ${fmtQty(item.distributed_quantity)} ${esc(item.unit)}</span>`
                : '';
            const producerText = item.producer ? `<span>Produtor: ${esc(item.producer)}</span>` : '';
            const projectText = item.project ? `<span>Projeto: ${esc(item.project)}</span>` : '';
            const notesText = item.notes ? `<small>${esc(item.notes)}</small>` : '';
            const linkHtml = item.project_url
                ? `<a class="home-day-item-link" href="${esc(item.project_url)}">Ver no projeto <i class="ph ph-arrow-right" aria-hidden="true"></i></a>`
                : '';

            return `<article class="home-day-item">
                ${thumb}
                <div class="home-day-copy">
                    <strong>${esc(item.product)}</strong>
                    ${producerText}
                    ${projectText}
                    ${distText}
                    ${notesText}
                </div>
                <div class="home-day-side">
                    <span class="home-day-qty">${fmtQty(item.quantity)} ${esc(item.unit)}</span>
                    <span class="home-day-badge ${statusCls}">${esc(item.status_label)}</span>
                </div>
                ${linkHtml}
            </article>`;
        }).join('');

        dayBody.innerHTML = `${kpis}<div class="home-day-list">${list}</div>`;
    }

    async function openDayModal(date, fallbackLabel) {
        if (!dayDialog || !dayUrl || !date) return;
        dayAbort?.abort();
        dayAbort = new AbortController();

        const [y, m, d] = date.split('-');
        if (dayTitle) dayTitle.textContent = `Entregas · ${d}/${m}/${y}`;
        if (daySubtitle) daySubtitle.textContent = fallbackLabel || 'Carregando detalhes do dia...';
        if (dayBody) {
            dayBody.innerHTML = '<div class="home-day-skeleton"></div><div class="home-day-skeleton"></div><div class="home-day-skeleton"></div>';
        }
        if (!dayDialog.open) dayDialog.showModal();

        try {
            const url = new URL(dayUrl, window.location.href);
            url.searchParams.set('date', date);
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
                signal: dayAbort.signal,
            });
            if (!response.ok) throw new Error('Falha ao consultar as entregas deste dia.');
            renderDayData(await response.json());
        } catch (err) {
            if (err?.name === 'AbortError') return;
            renderDayError(err?.message || 'Tente novamente em instantes.');
        }
    }

    if (dayDialog) {
        dayDialog.querySelectorAll('[data-back-close]').forEach((btn) => {
            btn.addEventListener('click', () => dayDialog.close());
        });
        dayDialog.addEventListener('click', (event) => {
            if (event.target === dayDialog) dayDialog.close();
        });
        dayDialog.addEventListener('close', () => {
            dayAbort?.abort();
            dayAbort = null;
        });
    }

    function bindDayButtons() {
        host?.querySelectorAll('[data-chart-bar]').forEach((btn) => {
            btn.addEventListener('click', () => {
                host.querySelectorAll('[data-chart-bar]').forEach((other) => other.setAttribute('aria-pressed', 'false'));
                btn.setAttribute('aria-pressed', 'true');
                if (caption) caption.textContent = btn.dataset.chartBar || '';

                const count = Number(btn.dataset.deliveryCount || 0);
                const inMonth = btn.dataset.inMonth !== '0';
                const date = btn.dataset.deliveryDate;
                if (inMonth && count > 0 && date) {
                    openDayModal(date, btn.dataset.chartBar || '');
                }
            });
        });
    }

    async function loadMonth(targetMonth, animClass = 'is-fade-in') {
        if (loadingMonth || !host || !targetMonth) return;

        loadingMonth = true;
        host.setAttribute('aria-busy', 'true');
        if (previousButton) previousButton.disabled = true;
        if (nextButton) nextButton.disabled = true;
        if (todayJumpButton) todayJumpButton.disabled = true;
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
            animateElement(loaded, animClass);
            bindDayButtons();
            syncTodayButton();
            if (caption) caption.textContent = 'Toque em um dia com entregas para ver os detalhes.';
        } catch {
            if (status) status.textContent = 'Não foi possível carregar o mês. Tente novamente.';
        } finally {
            loadingMonth = false;
            host.setAttribute('aria-busy', 'false');
            if (previousButton) previousButton.disabled = false;
            if (nextButton) nextButton.disabled = false;
            if (todayJumpButton) todayJumpButton.disabled = false;
        }
    }

    function stepMonth(direction) {
        const current = host?.firstElementChild;
        const target = direction < 0 ? current?.dataset.previous : current?.dataset.next;
        if (!target) return;
        loadMonth(target, direction < 0 ? 'is-slide-prev' : 'is-slide-next');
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
        animateElement(analyticsBody, 'home-pane-enter');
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

    function switchMode(mode) {
        const showCharts = mode === 'charts';
        if (viewToggle) viewToggle.dataset.activeMode = showCharts ? 'charts' : 'calendar';
        viewButtons.forEach((btn) => {
            const active = btn.dataset.deliveryView === (showCharts ? 'charts' : 'calendar');
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', String(active));
        });
        if (calendarPane) {
            calendarPane.hidden = showCharts;
            if (!showCharts) animateElement(calendarPane, 'home-pane-enter');
        }
        if (monthNav) monthNav.hidden = showCharts;
        if (chartsPane) {
            chartsPane.hidden = !showCharts;
            if (showCharts) animateElement(chartsPane, 'home-pane-enter');
        }
        if (showCharts && !analyticsLoaded) {
            loadAnalytics(activePeriod);
        }
    }

    viewButtons.forEach((btn, idx) => {
        btn.addEventListener('click', () => switchMode(btn.dataset.deliveryView));
        btn.addEventListener('keydown', (event) => {
            if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
            event.preventDefault();
            const nextIdx = (idx + 1) % viewButtons.length;
            viewButtons[nextIdx].focus();
            switchMode(viewButtons[nextIdx].dataset.deliveryView);
        });
    });

    periodButtons.forEach((btn) => {
        btn.addEventListener('click', () => loadAnalytics(btn.dataset.analyticsPeriod));
    });

    previousButton?.addEventListener('click', () => stepMonth(-1));
    nextButton?.addEventListener('click', () => stepMonth(1));
    todayJumpButton?.addEventListener('click', () => {
        if (currentMonthKey) loadMonth(currentMonthKey, 'is-fade-in');
    });

    // Swipe horizontal para navegar entre meses no mobile
    let swipeStart = null;
    host?.addEventListener('touchstart', (event) => {
        if (event.touches.length !== 1) return;
        const t = event.touches[0];
        swipeStart = { x: t.clientX, y: t.clientY };
    }, { passive: true });
    host?.addEventListener('touchend', (event) => {
        if (!swipeStart) return;
        const t = event.changedTouches[0];
        const dx = t.clientX - swipeStart.x;
        const dy = t.clientY - swipeStart.y;
        swipeStart = null;
        if (Math.abs(dx) > 52 && Math.abs(dx) > Math.abs(dy) * 1.4) {
            stepMonth(dx < 0 ? 1 : -1);
        }
    }, { passive: true });
    host?.addEventListener('touchcancel', () => { swipeStart = null; }, { passive: true });

    bindDayButtons();
    syncTodayButton();
})();
