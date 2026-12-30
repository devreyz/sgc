(() => {
    const chart = document.querySelector('[data-hub-delivery-chart]');
    if (!chart) return;

    const host = chart.querySelector('[data-delivery-scroll]');
    const caption = chart.querySelector('[data-chart-caption]');
    const status = chart.querySelector('[data-delivery-status]');
    const previousButton = chart.querySelector('[data-delivery-back]');
    const nextButton = chart.querySelector('[data-delivery-forward]');
    const todayJumpButton = chart.querySelector('[data-delivery-today-jump]');
    const monthTitleEl = chart.querySelector('[data-delivery-month-title]');
    const monthSummaryEl = chart.querySelector('[data-delivery-month-summary]');
    const calendarPane = chart.querySelector('[data-delivery-calendar-pane]');
    const chartsPane = chart.querySelector('[data-delivery-charts-pane]');
    const analyticsBody = chart.querySelector('[data-delivery-analytics-body]');
    const viewToggle = chart.querySelector('.home-view-toggle');
    const viewButtons = [...chart.querySelectorAll('[data-delivery-view]')];
    const periodButtons = [...chart.querySelectorAll('[data-analytics-period]')];
    const chartTypeButtons = [...chart.querySelectorAll('[data-chart-type]')];
    const analyticsUrl = chart.dataset.deliveryAnalyticsUrl;
    const dayUrl = chart.dataset.deliveryDayUrl;
    const currentMonthKey = chart.dataset.currentMonth || '';

    const dayDialog = document.getElementById('home-delivery-day-dialog');
    const dayTitle = document.getElementById('home-day-dialog-title');
    const daySubtitle = document.getElementById('home-day-dialog-subtitle');
    const dayBody = document.getElementById('home-day-dialog-body');
    const dayLink = document.getElementById('home-day-dialog-link');

    const PALETTE = ['#167956', '#8db91e', '#2563eb', '#d97706', '#7c3aed', '#e11d48'];
    const STATUS_COLORS = {
        approved: '#167956',
        pending: '#d97706',
        rejected: '#e11d48',
        cancelled: '#64748b',
    };

    const MONTH_CACHE_TTL_MS = 60_000;
    const TAB_REVALIDATE_TTL_MS = 20_000;

    const esc = (v) => String(v ?? '').replace(/[&<>'"]/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;',
    }[c]));
    const fmtQty = (v) => new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 3 }).format(Number(v || 0));

    const monthCache = new Map();
    const inFlightMonths = new Map();
    const analyticsCache = new Map();
    const inFlightAnalytics = new Map();

    let activeMonth = host?.firstElementChild?.dataset.deliveryMonth || currentMonthKey;
    let activeMode = 'calendar';
    let activePeriod = '90d';
    let activeChartType = 'line';
    let dayAbort = null;
    let prefetchStarted = false;
    let lastCalendarSyncAt = Date.now();
    let calendarMonthReqSeq = 0;

    function isStale(fetchedAt, ttlMs) {
        return !Number.isFinite(fetchedAt) || Date.now() - fetchedAt >= ttlMs;
    }

    function readMonthMetaFromEl(el) {
        const labelEl = el.querySelector('.home-delivery-month-label');
        return {
            month: el.dataset.deliveryMonth || '',
            previous: el.dataset.previous || '',
            next: el.dataset.next || '',
            title: labelEl?.querySelector('strong')?.textContent?.trim() || '',
            summary: labelEl?.querySelector('span')?.textContent?.trim() || '',
        };
    }

    function syncMonthHeader(meta) {
        if (!meta) return;
        if (monthTitleEl && meta.title) monthTitleEl.textContent = meta.title;
        if (monthSummaryEl && meta.summary) monthSummaryEl.textContent = meta.summary;
        if (previousButton) previousButton.disabled = !meta.previous;
        if (nextButton) nextButton.disabled = !meta.next;
        if (todayJumpButton) todayJumpButton.hidden = !currentMonthKey || meta.month === currentMonthKey;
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

    function fetchMonthData(monthKey, { force = false } = {}) {
        if (!monthKey) return Promise.resolve(null);
        const cached = monthCache.get(monthKey);
        if (cached && !force && !isStale(cached.fetchedAt, MONTH_CACHE_TTL_MS)) {
            return Promise.resolve(cached);
        }
        if (inFlightMonths.has(monthKey)) {
            return inFlightMonths.get(monthKey);
        }

        const promise = (async () => {
            const url = new URL(chart.dataset.hubDeliveryChart, window.location.href);
            url.searchParams.set('month', monthKey);
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!response.ok || response.redirected) throw new Error('Month unavailable');
            const html = (await response.text()).trim();
            const tpl = document.createElement('template');
            tpl.innerHTML = html;
            const node = tpl.content.firstElementChild;
            if (!node || node.dataset.deliveryMonth !== monthKey) throw new Error('Unexpected month');

            const meta = readMonthMetaFromEl(node);
            const entry = {
                ...meta,
                html,
                fetchedAt: Date.now(),
            };
            monthCache.set(monthKey, entry);
            if (monthCache.size > 14) {
                monthCache.delete(monthCache.keys().next().value);
            }
            return entry;
        })().finally(() => {
            inFlightMonths.delete(monthKey);
        });

        inFlightMonths.set(monthKey, promise);
        return promise;
    }

    function applyMonthEntry(entry, animClass = 'is-fade-in') {
        if (!host || !entry) return;
        const tpl = document.createElement('template');
        tpl.innerHTML = entry.html;
        const loaded = tpl.content.firstElementChild;
        if (!loaded) return;

        host.replaceChildren(loaded);
        activeMonth = entry.month;
        syncMonthHeader(entry);
        animateElement(loaded, animClass);
        bindDayButtons();
        if (caption) caption.textContent = 'Toque em um dia com entregas para ver os detalhes.';
    }

    function prefetchNeighbors(monthKey) {
        const entry = monthCache.get(monthKey);
        if (!entry) return;
        [entry.previous, entry.next].filter(Boolean).forEach((neighbor) => {
            const cached = monthCache.get(neighbor);
            if (!cached || isStale(cached.fetchedAt, MONTH_CACHE_TTL_MS)) {
                fetchMonthData(neighbor).catch(() => {});
            }
        });
    }

    function showMonth(targetMonth, animClass = 'is-fade-in') {
        if (!host || !targetMonth) return;
        const reqSeq = ++calendarMonthReqSeq;
        if (status) status.textContent = '';

        const cached = monthCache.get(targetMonth);
        if (cached) {
            applyMonthEntry(cached, animClass);
            lastCalendarSyncAt = Date.now();
            prefetchNeighbors(targetMonth);
            if (isStale(cached.fetchedAt, MONTH_CACHE_TTL_MS)) {
                fetchMonthData(targetMonth, { force: true })
                    .then((fresh) => {
                        if (fresh && reqSeq === calendarMonthReqSeq && activeMonth === targetMonth) {
                            applyMonthEntry(fresh, 'is-fade-in');
                            prefetchNeighbors(targetMonth);
                        }
                    })
                    .catch(() => {});
            }
            return;
        }

        host.setAttribute('aria-busy', 'true');
        fetchMonthData(targetMonth, { force: true })
            .then((entry) => {
                if (!entry || reqSeq !== calendarMonthReqSeq) return;
                applyMonthEntry(entry, animClass);
                lastCalendarSyncAt = Date.now();
                prefetchNeighbors(targetMonth);
            })
            .catch(() => {
                if (reqSeq === calendarMonthReqSeq && status) {
                    status.textContent = 'Não foi possível carregar o mês. Tente novamente.';
                }
            })
            .finally(() => {
                if (reqSeq === calendarMonthReqSeq) {
                    host.setAttribute('aria-busy', 'false');
                }
            });
    }

    function stepMonth(direction) {
        const currentEntry = monthCache.get(activeMonth);
        const currentEl = host?.firstElementChild;
        const target = direction < 0
            ? (currentEntry?.previous || currentEl?.dataset.previous)
            : (currentEntry?.next || currentEl?.dataset.next);
        if (!target) return;
        showMonth(target, direction < 0 ? 'is-slide-prev' : 'is-slide-next');
    }

    function buildLineGeometry(items) {
        const width = 360;
        const height = 160;
        const padTop = 24;
        const padRight = 18;
        const padBottom = 28;
        const padLeft = 28;
        const innerW = Math.max(1, width - padLeft - padRight);
        const innerH = Math.max(1, height - padTop - padBottom);
        const baselineY = padTop + innerH;
        const rawMax = Math.max(0, ...items.map((i) => Math.max(0, Number(i?.count || 0))));
        const maxVal = rawMax > 0 ? rawMax : 1;

        const yTicks = [0, 0.5, 1].map((ratio) => ({
            value: Math.round(maxVal * ratio),
            y: Number((baselineY - ratio * innerH).toFixed(2)),
        }));

        const points = items.map((item, idx) => {
            const count = Math.max(0, Number(item?.count || 0));
            const x = items.length === 1
                ? padLeft + innerW / 2
                : padLeft + (idx / (items.length - 1)) * innerW;
            const y = rawMax === 0 ? baselineY : baselineY - (count / maxVal) * innerH;
            return {
                label: String(item?.label ?? ''),
                count,
                quantity: Number(item?.quantity || 0),
                x: Number(x.toFixed(2)),
                y: Number(y.toFixed(2)),
            };
        });

        let linePath = `M ${points[0].x} ${points[0].y}`;
        if (points.length === 1) {
            linePath = `M ${padLeft} ${points[0].y} L ${width - padRight} ${points[0].y}`;
        } else {
            for (let i = 0; i < points.length - 1; i++) {
                const p0 = points[i];
                const p1 = points[i + 1];
                const midX = Number(((p0.x + p1.x) / 2).toFixed(2));
                linePath += ` C ${midX} ${p0.y}, ${midX} ${p1.y}, ${p1.x} ${p1.y}`;
            }
        }
        const firstX = points.length === 1 ? padLeft : points[0].x;
        const lastX = points.length === 1 ? width - padRight : points[points.length - 1].x;
        const areaPath = `${linePath} L ${lastX} ${baselineY} L ${firstX} ${baselineY} Z`;

        return { width, height, padLeft, padRight, baselineY, points, linePath, areaPath, yTicks };
    }

    function renderLineSvg(items) {
        if (!items?.length) {
            return '<p class="home-muted">Sem entregas registradas neste período.</p>';
        }
        const g = buildLineGeometry(items);
        const gradId = `home-line-grad-${Math.random().toString(36).slice(2, 7)}`;

        const gridLines = g.yTicks.map((t) => `
            <g>
                <line x1="${g.padLeft}" y1="${t.y}" x2="${g.width - g.padRight}" y2="${t.y}" stroke="currentColor" stroke-opacity="0.1" stroke-dasharray="${t.value === 0 ? '' : '3 3'}" />
                <text x="${g.padLeft - 6}" y="${t.y + 3}" text-anchor="end" font-size="9" fill="currentColor" opacity="0.58">${t.value}</text>
            </g>`).join('');

        const dots = g.points.map((p, idx) => `
            <g class="home-line-point" data-line-point="${esc(p.label)}: ${p.count} entrega(s) · ${fmtQty(p.quantity)}" tabindex="0" role="button" aria-label="${esc(p.label)}: ${p.count} entrega(s)">
                <circle cx="${p.x}" cy="${p.y}" r="11" fill="transparent" />
                <circle class="home-line-dot" cx="${p.x}" cy="${p.y}" r="${p.count > 0 ? 4.5 : 3}" fill="${p.count > 0 ? '#167956' : '#94a3b8'}" stroke="var(--ui-color-surface, #fff)" stroke-width="2" />
                ${p.count > 0 ? `<text x="${p.x}" y="${Math.max(12, p.y - 9)}" text-anchor="middle" font-size="9.5" font-weight="700" fill="currentColor">${p.count}</text>` : ''}
                ${(items.length <= 7 || idx % 2 === 0 || idx === items.length - 1) ? `<text x="${p.x}" y="${g.height - 8}" text-anchor="middle" font-size="9.2" fill="currentColor" opacity="0.72">${esc(p.label)}</text>` : ''}
            </g>`).join('');

        return `<svg class="home-chart-bars-svg home-chart-line-svg" viewBox="0 0 ${g.width} ${g.height}" role="img" aria-label="Evolução de entregas em gráfico de linhas">
            <defs>
                <linearGradient id="${gradId}" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#167956" stop-opacity="0.32" />
                    <stop offset="100%" stop-color="#167956" stop-opacity="0.02" />
                </linearGradient>
            </defs>
            ${gridLines}
            <path d="${g.areaPath}" fill="url(#${gradId})" />
            <path d="${g.linePath}" fill="none" stroke="#167956" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" />
            ${dots}
        </svg>`;
    }

    function renderBarsSvg(items) {
        if (!items?.length) {
            return '<p class="home-muted">Sem entregas registradas neste período.</p>';
        }
        const width = 360;
        const height = 160;
        const padBottom = 28;
        const padTop = 22;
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
                <g class="home-line-point" data-line-point="${esc(item.label)}: ${count} entrega(s) · ${fmtQty(item.quantity)}" tabindex="0" role="button">
                    <title>${esc(item.label)}: ${count} entrega(s) · ${fmtQty(item.quantity)}</title>
                    <rect x="${x}" y="${y}" width="${barW}" height="${h}" rx="6" fill="${color}" opacity="${count > 0 ? '0.92' : '0.22'}" />
                    ${count > 0 ? `<text x="${x + barW / 2}" y="${y - 5}" text-anchor="middle" font-size="10" font-weight="700" fill="currentColor">${count}</text>` : ''}
                    <text x="${x + barW / 2}" y="${height - 8}" text-anchor="middle" font-size="9.5" fill="currentColor" opacity="0.72">${esc(item.label)}</text>
                </g>`;
        }).join('');

        return `<svg class="home-chart-bars-svg" viewBox="0 0 ${width} ${height}" role="img" aria-label="Evolução de entregas em barras">${bars}</svg>`;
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

        const svgHtml = activeChartType === 'bars'
            ? renderBarsSvg(data.timeline || [])
            : renderLineSvg(data.timeline || []);

        analyticsBody.innerHTML = `
            <div class="home-analytics-kpis">
                <div class="home-analytics-kpi"><small>Entregas</small><strong>${Number(data.total_deliveries || 0)}</strong></div>
                <div class="home-analytics-kpi"><small>Volume total</small><strong>${fmtQty(data.total_quantity)}</strong></div>
                <div class="home-analytics-kpi"><small>Produtos</small><strong>${Number(data.distinct_products || 0)}</strong></div>
            </div>
            <div class="home-chart-card">
                <div class="home-chart-card-head">
                    <h3>Evolução no período</h3>
                    <small class="home-muted" data-chart-point-readout>Toque em um ponto</small>
                </div>
                ${svgHtml}
            </div>
            <div class="home-chart-card">
                <h3>Principais produtos</h3>
                <div class="home-prod-list">${productsHtml}</div>
                ${statusHtml}
            </div>
        `;

        const readout = analyticsBody.querySelector('[data-chart-point-readout]');
        analyticsBody.querySelectorAll('[data-line-point]').forEach((node) => {
            const show = () => {
                analyticsBody.querySelectorAll('[data-line-point].is-selected').forEach((n) => n.classList.remove('is-selected'));
                node.classList.add('is-selected');
                if (readout) readout.textContent = node.dataset.linePoint || '';
            };
            node.addEventListener('click', show);
            node.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    show();
                }
            });
        });

        animateElement(analyticsBody, 'home-pane-enter');
    }

    function fetchAnalyticsData(period, { force = false } = {}) {
        if (!analyticsUrl) return Promise.resolve(null);
        const cached = analyticsCache.get(period);
        if (cached && !force && !isStale(cached.fetchedAt, TAB_REVALIDATE_TTL_MS)) {
            return Promise.resolve(cached.data);
        }
        if (inFlightAnalytics.has(period)) return inFlightAnalytics.get(period);

        const promise = (async () => {
            const url = new URL(analyticsUrl, window.location.href);
            url.searchParams.set('period', period);
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (!response.ok) throw new Error('Falha ao carregar');
            const data = await response.json();
            analyticsCache.set(period, { data, fetchedAt: Date.now() });
            return data;
        })().finally(() => {
            inFlightAnalytics.delete(period);
        });

        inFlightAnalytics.set(period, promise);
        return promise;
    }

    function loadAnalytics(period = activePeriod, { silent = false } = {}) {
        if (!analyticsUrl || !analyticsBody) return;
        activePeriod = period;
        periodButtons.forEach((btn) => btn.classList.toggle('is-active', btn.dataset.analyticsPeriod === period));

        const cached = analyticsCache.get(period);
        if (cached) {
            renderAnalytics(cached.data);
            if (!isStale(cached.fetchedAt, TAB_REVALIDATE_TTL_MS)) return;
            silent = true;
        }

        if (!silent) {
            analyticsBody.innerHTML = '<div class="home-analytics-skeleton"><div class="home-day-skeleton"></div><div class="home-day-skeleton" style="height:140px"></div></div>';
        }
        if (status) status.textContent = '';

        fetchAnalyticsData(period, { force: true })
            .then((data) => {
                if (data && activeMode === 'charts' && activePeriod === period) {
                    renderAnalytics(data);
                }
            })
            .catch(() => {
                if (!cached && analyticsBody) {
                    analyticsBody.innerHTML = '<p class="home-muted">Não foi possível carregar os gráficos agora.</p>';
                }
            });
    }

    function switchMode(mode) {
        activeMode = mode === 'charts' ? 'charts' : 'calendar';
        const showCharts = activeMode === 'charts';
        if (viewToggle) viewToggle.dataset.activeMode = activeMode;
        viewButtons.forEach((btn) => {
            const active = btn.dataset.deliveryView === activeMode;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', String(active));
        });
        if (calendarPane) {
            calendarPane.hidden = showCharts;
            if (!showCharts) {
                animateElement(calendarPane, 'home-pane-enter');
                if (isStale(lastCalendarSyncAt, TAB_REVALIDATE_TTL_MS)) {
                    fetchMonthData(activeMonth, { force: true })
                        .then((fresh) => {
                            if (fresh && activeMode === 'calendar' && activeMonth === fresh.month) {
                                applyMonthEntry(fresh, 'is-fade-in');
                                lastCalendarSyncAt = Date.now();
                                prefetchNeighbors(activeMonth);
                            }
                        })
                        .catch(() => {});
                }
            }
        }
        if (chartsPane) {
            chartsPane.hidden = !showCharts;
            if (showCharts) {
                animateElement(chartsPane, 'home-pane-enter');
                loadAnalytics(activePeriod);
            }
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

    chartTypeButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const nextType = btn.dataset.chartType === 'bars' ? 'bars' : 'line';
            if (nextType === activeChartType) return;
            activeChartType = nextType;
            chartTypeButtons.forEach((b) => {
                const isActive = b.dataset.chartType === activeChartType;
                b.classList.toggle('is-active', isActive);
                b.setAttribute('aria-pressed', String(isActive));
            });
            const cached = analyticsCache.get(activePeriod);
            if (cached) renderAnalytics(cached.data);
        });
    });

    previousButton?.addEventListener('click', () => stepMonth(-1));
    nextButton?.addEventListener('click', () => stepMonth(1));
    todayJumpButton?.addEventListener('click', () => {
        if (currentMonthKey) showMonth(currentMonthKey, 'is-fade-in');
    });

    // Swipe horizontal com feedback visual imediato para navegar entre meses
    let swipe = null;
    host?.addEventListener('touchstart', (event) => {
        if (event.touches.length !== 1) return;
        const t = event.touches[0];
        swipe = { x: t.clientX, y: t.clientY, dx: 0, locked: false };
    }, { passive: true });
    host?.addEventListener('touchmove', (event) => {
        if (!swipe || event.touches.length !== 1) return;
        const t = event.touches[0];
        const dx = t.clientX - swipe.x;
        const dy = t.clientY - swipe.y;
        if (!swipe.locked) {
            if (Math.abs(dx) > 10 && Math.abs(dx) > Math.abs(dy) * 1.25) {
                swipe.locked = true;
            } else if (Math.abs(dy) > 12) {
                swipe = null;
                return;
            } else {
                return;
            }
        }
        swipe.dx = dx;
        const currentEl = host.firstElementChild;
        if (currentEl) {
            currentEl.style.transition = 'none';
            currentEl.style.transform = `translateX(${Math.max(-68, Math.min(68, dx * 0.45))}px)`;
        }
    }, { passive: true });
    const endSwipe = () => {
        if (!swipe) return;
        const currentEl = host?.firstElementChild;
        if (currentEl) {
            currentEl.style.transition = '';
            currentEl.style.transform = '';
        }
        const { dx, locked } = swipe;
        swipe = null;
        if (locked && Math.abs(dx) >= 42) {
            stepMonth(dx < 0 ? 1 : -1);
        }
    };
    host?.addEventListener('touchend', endSwipe, { passive: true });
    host?.addEventListener('touchcancel', endSwipe, { passive: true });

    // Inicializa cache com o mês SSR atual
    const initialEl = host?.firstElementChild;
    if (initialEl?.dataset.deliveryMonth) {
        const meta = readMonthMetaFromEl(initialEl);
        activeMonth = meta.month;
        monthCache.set(meta.month, { ...meta, html: initialEl.outerHTML, fetchedAt: Date.now() });
        syncMonthHeader(meta);
    }
    bindDayButtons();

    // Prefetch preguiçoso: começa a carregar ±1 mês quando o card se aproxima da viewport
    const startLazyPrefetch = () => {
        if (prefetchStarted) return;
        prefetchStarted = true;
        prefetchNeighbors(activeMonth);
    };
    if ('IntersectionObserver' in window) {
        const io = new IntersectionObserver((entries) => {
            if (entries.some((e) => e.isIntersecting)) {
                startLazyPrefetch();
                io.disconnect();
            }
        }, { rootMargin: '220px' });
        io.observe(chart);
    } else {
        setTimeout(startLazyPrefetch, 250);
    }

    // Expõe hook para auto-revalidação quando a aba "Entregas" for reaberta
    window.SgcHubDeliveries = {
        refreshIfStale() {
            if (activeMode === 'charts') {
                loadAnalytics(activePeriod, { silent: true });
            } else if (isStale(lastCalendarSyncAt, TAB_REVALIDATE_TTL_MS)) {
                fetchMonthData(activeMonth, { force: true })
                    .then((fresh) => {
                        if (fresh && activeMonth === fresh.month && activeMode === 'calendar') {
                            applyMonthEntry(fresh, 'is-fade-in');
                            lastCalendarSyncAt = Date.now();
                            prefetchNeighbors(activeMonth);
                        }
                    })
                    .catch(() => {});
            }
        },
    };
})();
