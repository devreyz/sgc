(() => {
    const PALETTE = ['#167956', '#8db91e', '#2563eb', '#d97706', '#7c3aed', '#e11d48'];
    const STATUS_COLORS = {
        approved: '#167956',
        completed: '#167956',
        billed: '#2563eb',
        settled: '#167956',
        in_progress: '#2563eb',
        scheduled: '#0d9488',
        submitted: '#7c3aed',
        pending: '#d97706',
        correction_requested: '#d97706',
        rejected: '#e11d48',
        cancelled: '#64748b',
    };

    const MONTH_CACHE_TTL_MS = 60_000;
    const TAB_REVALIDATE_TTL_MS = 20_000;

    const esc = (v) => String(v ?? '').replace(/[&<>'"]/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;',
    }[c]));
    const fmtQty = (v) => new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 3 }).format(Number(v || 0));

    function isStale(fetchedAt, ttlMs) {
        return !Number.isFinite(fetchedAt) || Date.now() - fetchedAt >= ttlMs;
    }

    function animateElement(el, cls) {
        if (!el) return;
        el.classList.remove('is-slide-next', 'is-slide-prev', 'is-fade-in', 'home-pane-enter');
        void el.offsetWidth;
        el.classList.add(cls);
    }

    function openCampoModal(modalEl) {
        if (!modalEl) return;
        if (window.SgcOverlayManager?.open) {
            window.SgcOverlayManager.open(modalEl);
        } else if (typeof modalEl.showModal === 'function') {
            if (!modalEl.open) modalEl.showModal();
        } else {
            modalEl.hidden = false;
            modalEl.classList.add('is-open');
            modalEl.setAttribute('aria-hidden', 'false');
        }
    }

    function setModalHeader(modalEl, { title, subtitle }) {
        if (!modalEl) return;
        const titleEl = modalEl.querySelector('.campo-modal-title, h2');
        const subtitleEl = modalEl.querySelector('.campo-modal-subtitle, header p');
        if (titleEl && title !== undefined) titleEl.textContent = title;
        if (subtitleEl && subtitle !== undefined) subtitleEl.textContent = subtitle;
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
                raw: item,
                label: String(item?.label ?? ''),
                count,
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

    function renderLineSvg(items, { emptyText, pointLabel, ariaLabel }) {
        if (!items?.length) {
            return `<p class="home-muted">${esc(emptyText)}</p>`;
        }
        const g = buildLineGeometry(items);
        const gradId = `home-line-grad-${Math.random().toString(36).slice(2, 7)}`;

        const gridLines = g.yTicks.map((t) => `
            <g>
                <line x1="${g.padLeft}" y1="${t.y}" x2="${g.width - g.padRight}" y2="${t.y}" stroke="currentColor" stroke-opacity="0.1" stroke-dasharray="${t.value === 0 ? '' : '3 3'}" />
                <text x="${g.padLeft - 6}" y="${t.y + 3}" text-anchor="end" font-size="9" fill="currentColor" opacity="0.58">${t.value}</text>
            </g>`).join('');

        const dots = g.points.map((p, idx) => {
            const label = pointLabel(p.raw);
            return `
            <g class="home-line-point" data-line-point="${esc(label)}" tabindex="0" role="button" aria-label="${esc(label)}">
                <circle cx="${p.x}" cy="${p.y}" r="11" fill="transparent" />
                <circle class="home-line-dot" cx="${p.x}" cy="${p.y}" r="${p.count > 0 ? 4.5 : 3}" fill="${p.count > 0 ? '#167956' : '#94a3b8'}" stroke="var(--ui-color-surface, #fff)" stroke-width="2" />
                ${p.count > 0 ? `<text x="${p.x}" y="${Math.max(12, p.y - 9)}" text-anchor="middle" font-size="9.5" font-weight="700" fill="currentColor">${p.count}</text>` : ''}
                ${(items.length <= 7 || idx % 2 === 0 || idx === items.length - 1) ? `<text x="${p.x}" y="${g.height - 8}" text-anchor="middle" font-size="9.2" fill="currentColor" opacity="0.72">${esc(p.label)}</text>` : ''}
            </g>`;
        }).join('');

        return `<svg class="home-chart-bars-svg home-chart-line-svg" viewBox="0 0 ${g.width} ${g.height}" role="img" aria-label="${esc(ariaLabel)}">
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

    function renderBarsSvg(items, { emptyText, pointLabel, ariaLabel }) {
        if (!items?.length) {
            return `<p class="home-muted">${esc(emptyText)}</p>`;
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
            const label = pointLabel(item);
            return `
                <g class="home-line-point" data-line-point="${esc(label)}" tabindex="0" role="button">
                    <title>${esc(label)}</title>
                    <rect x="${x}" y="${y}" width="${barW}" height="${h}" rx="6" fill="${color}" opacity="${count > 0 ? '0.92' : '0.22'}" />
                    ${count > 0 ? `<text x="${x + barW / 2}" y="${y - 5}" text-anchor="middle" font-size="10" font-weight="700" fill="currentColor">${count}</text>` : ''}
                    <text x="${x + barW / 2}" y="${height - 8}" text-anchor="middle" font-size="9.5" fill="currentColor" opacity="0.72">${esc(item.label)}</text>
                </g>`;
        }).join('');

        return `<svg class="home-chart-bars-svg" viewBox="0 0 ${width} ${height}" role="img" aria-label="${esc(ariaLabel)}">${bars}</svg>`;
    }

    function createCalendarModule(root, config) {
        if (!root) return null;

        const host = root.querySelector(`[data-${config.prefix}-scroll]`);
        const caption = root.querySelector(`[data-${config.prefix}-caption], [data-chart-caption]`);
        const status = root.querySelector(`[data-${config.prefix}-status]`);
        const previousButton = root.querySelector(`[data-${config.prefix}-back]`);
        const nextButton = root.querySelector(`[data-${config.prefix}-forward]`);
        const todayJumpButton = root.querySelector(`[data-${config.prefix}-today-jump]`);
        const monthTitleEl = root.querySelector(`[data-${config.prefix}-month-title]`);
        const monthSummaryEl = root.querySelector(`[data-${config.prefix}-month-summary]`);
        const titleEl = root.querySelector(`[data-${config.prefix}-heading]`);
        const calendarPane = root.querySelector(`[data-${config.prefix}-calendar-pane]`);
        const chartsPane = root.querySelector(`[data-${config.prefix}-charts-pane]`);
        const analyticsBody = root.querySelector(`[data-${config.prefix}-analytics-body]`);
        const viewToggle = root.querySelector('.home-view-toggle');
        const viewButtons = [...root.querySelectorAll(`[data-${config.prefix}-view]`)];
        const periodButtons = [...root.querySelectorAll(`[data-${config.prefix}-period], [data-analytics-period]`)];
        const chartTypeButtons = [...root.querySelectorAll(`[data-${config.prefix}-chart-type], [data-chart-type]`)];
        const scopeButtons = [...root.querySelectorAll(`[data-${config.prefix}-scope]`)];

        const monthUrl = root.dataset[config.monthUrlKey];
        const analyticsUrl = root.dataset[config.analyticsUrlKey];
        const dayUrl = root.dataset[config.dayUrlKey];
        const currentMonthKey = root.dataset.currentMonth || '';
        const modalEl = document.getElementById(config.modalId);
        const modalBody = modalEl?.querySelector('[data-modal-dynamic-body]') || modalEl?.querySelector('.campo-modal-body');
        const modalLink = document.getElementById(config.modalLinkId);

        const monthCache = new Map();
        const inFlightMonths = new Map();
        const analyticsCache = new Map();
        const inFlightAnalytics = new Map();

        let activeScope = root.dataset.activeScope || '';
        let activeMonth = host?.firstElementChild?.dataset[config.monthDataAttr] || currentMonthKey;
        let activeMode = 'calendar';
        let activePeriod = '90d';
        let activeChartType = 'line';
        let dayAbort = null;
        let prefetchStarted = false;
        let lastCalendarSyncAt = Date.now();
        let reqSeq = 0;

        const cacheKey = (id) => `${activeScope || 'default'}:${id}`;

        function readMonthMetaFromEl(el) {
            const labelEl = el.querySelector('.home-delivery-month-label');
            return {
                month: el.dataset[config.monthDataAttr] || '',
                previous: el.dataset.previous || '',
                next: el.dataset.next || '',
                title: labelEl?.querySelector('strong')?.textContent?.trim() || '',
                summary: labelEl?.querySelector('span')?.textContent?.trim() || '',
            };
        }

        function syncMonthHeader(meta) {
            if (!meta) return;
            if (monthTitleEl && meta.title) monthTitleEl.textContent = meta.title;
            if (monthSummaryEl) monthSummaryEl.textContent = meta.summary || '';
            if (previousButton) previousButton.disabled = !meta.previous;
            if (nextButton) nextButton.disabled = !meta.next;
            if (todayJumpButton) todayJumpButton.hidden = !currentMonthKey || meta.month === currentMonthKey;
        }

        function renderModalError(message) {
            if (!modalBody) return;
            modalBody.innerHTML = `<div class="home-day-item" style="grid-template-columns:auto minmax(0,1fr)">
                <span class="home-day-thumb" aria-hidden="true"><i class="ph-duotone ph-warning-circle"></i></span>
                <div class="home-day-copy"><strong>Não foi possível carregar</strong><span>${esc(message)}</span></div>
            </div>`;
        }

        async function openDayModal(date, fallbackLabel) {
            if (!modalEl || !dayUrl || !date) return;
            dayAbort?.abort();
            dayAbort = new AbortController();

            const [y, m, d] = date.split('-');
            setModalHeader(modalEl, {
                title: `${config.dayTitlePrefix} · ${d}/${m}/${y}`,
                subtitle: fallbackLabel || 'Carregando detalhes do dia...',
            });
            if (modalBody) {
                modalBody.innerHTML = '<div class="home-day-skeleton"></div><div class="home-day-skeleton"></div><div class="home-day-skeleton"></div>';
            }
            openCampoModal(modalEl);

            try {
                const url = new URL(dayUrl, window.location.href);
                url.searchParams.set('date', date);
                if (activeScope) url.searchParams.set('scope', activeScope);
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                    signal: dayAbort.signal,
                });
                if (!response.ok) throw new Error(config.dayErrorText);
                const data = await response.json();
                config.renderDay({ data, modalEl, modalBody, modalLink });
            } catch (err) {
                if (err?.name === 'AbortError') return;
                renderModalError(err?.message || 'Tente novamente em instantes.');
            }
        }

        function bindDayButtons() {
            host?.querySelectorAll('[data-chart-bar]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    host.querySelectorAll('[data-chart-bar]').forEach((other) => other.setAttribute('aria-pressed', 'false'));
                    btn.setAttribute('aria-pressed', 'true');
                    if (caption) caption.textContent = btn.dataset.chartBar || '';

                    const count = Number(btn.dataset[config.countDataAttr] || 0);
                    const inMonth = btn.dataset.inMonth !== '0';
                    const date = btn.dataset[config.dateDataAttr];
                    if (inMonth && count > 0 && date) {
                        openDayModal(date, btn.dataset.chartBar || '');
                    }
                });
            });
        }

        function fetchMonthData(monthKey, { force = false } = {}) {
            if (!monthKey || !monthUrl) return Promise.resolve(null);
            const key = cacheKey(monthKey);
            const cached = monthCache.get(key);
            if (cached && !force && !isStale(cached.fetchedAt, MONTH_CACHE_TTL_MS)) {
                return Promise.resolve(cached);
            }
            if (inFlightMonths.has(key)) return inFlightMonths.get(key);

            const reqScope = activeScope;
            const promise = (async () => {
                const url = new URL(monthUrl, window.location.href);
                url.searchParams.set('month', monthKey);
                if (reqScope) url.searchParams.set('scope', reqScope);
                const response = await fetch(url, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (!response.ok || response.redirected) throw new Error('Month unavailable');
                const html = (await response.text()).trim();
                const tpl = document.createElement('template');
                tpl.innerHTML = html;
                const node = tpl.content.firstElementChild;
                if (!node || node.dataset[config.monthDataAttr] !== monthKey) throw new Error('Unexpected month');

                const meta = readMonthMetaFromEl(node);
                const entry = { ...meta, html, scope: reqScope, fetchedAt: Date.now() };
                monthCache.set(key, entry);
                if (monthCache.size > 20) {
                    monthCache.delete(monthCache.keys().next().value);
                }
                return entry;
            })().finally(() => {
                inFlightMonths.delete(key);
            });

            inFlightMonths.set(key, promise);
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
            if (caption) caption.textContent = config.defaultCaption;
        }

        function prefetchNeighbors(monthKey) {
            const entry = monthCache.get(cacheKey(monthKey));
            if (!entry) return;
            [entry.previous, entry.next].filter(Boolean).forEach((neighbor) => {
                const cached = monthCache.get(cacheKey(neighbor));
                if (!cached || isStale(cached.fetchedAt, MONTH_CACHE_TTL_MS)) {
                    fetchMonthData(neighbor).catch(() => {});
                }
            });
        }

        function showMonth(targetMonth, animClass = 'is-fade-in', { force = false } = {}) {
            if (!host || !targetMonth) return;
            const mySeq = ++reqSeq;
            if (status) status.textContent = '';

            const cached = !force ? monthCache.get(cacheKey(targetMonth)) : null;
            if (cached) {
                applyMonthEntry(cached, animClass);
                lastCalendarSyncAt = Date.now();
                prefetchNeighbors(targetMonth);
                if (isStale(cached.fetchedAt, MONTH_CACHE_TTL_MS)) {
                    fetchMonthData(targetMonth, { force: true })
                        .then((fresh) => {
                            if (fresh && mySeq === reqSeq && activeMonth === targetMonth && fresh.scope === activeScope) {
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
                    if (!entry || mySeq !== reqSeq || entry.scope !== activeScope) return;
                    applyMonthEntry(entry, animClass);
                    lastCalendarSyncAt = Date.now();
                    prefetchNeighbors(targetMonth);
                })
                .catch(() => {
                    if (mySeq === reqSeq && status) {
                        status.textContent = 'Não foi possível carregar o mês. Tente novamente.';
                    }
                })
                .finally(() => {
                    if (mySeq === reqSeq) host.setAttribute('aria-busy', 'false');
                });
        }

        function stepMonth(direction) {
            const currentEntry = monthCache.get(cacheKey(activeMonth));
            const currentEl = host?.firstElementChild;
            const target = direction < 0
                ? (currentEntry?.previous || currentEl?.dataset.previous)
                : (currentEntry?.next || currentEl?.dataset.next);
            if (!target) return;
            showMonth(target, direction < 0 ? 'is-slide-prev' : 'is-slide-next');
        }

        function bindPointInteractions() {
            const readout = analyticsBody?.querySelector('[data-chart-point-readout]');
            analyticsBody?.querySelectorAll('[data-line-point]').forEach((node) => {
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
        }

        function fetchAnalyticsData(period, { force = false } = {}) {
            if (!analyticsUrl) return Promise.resolve(null);
            const key = cacheKey(period);
            const cached = analyticsCache.get(key);
            if (cached && !force && !isStale(cached.fetchedAt, TAB_REVALIDATE_TTL_MS)) {
                return Promise.resolve(cached.data);
            }
            if (inFlightAnalytics.has(key)) return inFlightAnalytics.get(key);

            const reqScope = activeScope;
            const promise = (async () => {
                const url = new URL(analyticsUrl, window.location.href);
                url.searchParams.set('period', period);
                if (reqScope) url.searchParams.set('scope', reqScope);
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                });
                if (!response.ok) throw new Error('Falha ao carregar');
                const data = await response.json();
                analyticsCache.set(key, { data, scope: reqScope, fetchedAt: Date.now() });
                return data;
            })().finally(() => {
                inFlightAnalytics.delete(key);
            });

            inFlightAnalytics.set(key, promise);
            return promise;
        }

        function renderAnalytics(data) {
            if (!analyticsBody) return;
            analyticsBody.innerHTML = config.renderAnalytics(data, activeChartType);
            bindPointInteractions();
            animateElement(analyticsBody, 'home-pane-enter');
        }

        function loadAnalytics(period = activePeriod, { silent = false } = {}) {
            if (!analyticsUrl || !analyticsBody) return;
            activePeriod = period;
            periodButtons.forEach((btn) => {
                const val = btn.dataset[`${config.prefix}Period`] || btn.dataset.analyticsPeriod;
                btn.classList.toggle('is-active', val === period);
            });

            const key = cacheKey(period);
            const cached = analyticsCache.get(key);
            if (cached) {
                renderAnalytics(cached.data);
                if (!isStale(cached.fetchedAt, TAB_REVALIDATE_TTL_MS)) return;
                silent = true;
            }

            if (!silent) {
                analyticsBody.innerHTML = '<div class="home-analytics-skeleton"><div class="home-day-skeleton"></div><div class="home-day-skeleton" style="height:140px"></div></div>';
            }
            if (status) status.textContent = '';

            const reqScope = activeScope;
            fetchAnalyticsData(period, { force: true })
                .then((data) => {
                    if (data && activeMode === 'charts' && activePeriod === period && reqScope === activeScope) {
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
                const active = btn.dataset[`${config.prefix}View`] === activeMode;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', String(active));
            });
            if (calendarPane) {
                calendarPane.hidden = showCharts;
                if (!showCharts) {
                    animateElement(calendarPane, 'home-pane-enter');
                    if (isStale(lastCalendarSyncAt, TAB_REVALIDATE_TTL_MS)) {
                        fetchMonthData(activeMonth, { force: true })
                            .then((fresh) => {
                                if (fresh && activeMode === 'calendar' && activeMonth === fresh.month && fresh.scope === activeScope) {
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

        function switchScope(nextScope) {
            if (!nextScope || nextScope === activeScope) return;
            activeScope = nextScope;
            root.dataset.activeScope = nextScope;
            scopeButtons.forEach((btn) => {
                const isActive = btn.dataset[`${config.prefix}Scope`] === nextScope;
                btn.classList.toggle('is-active', isActive);
                btn.setAttribute('aria-pressed', String(isActive));
            });
            if (titleEl && config.scopeTitle) {
                titleEl.textContent = config.scopeTitle(nextScope);
            }
            if (activeMode === 'charts') {
                loadAnalytics(activePeriod);
            } else {
                showMonth(activeMonth || currentMonthKey, 'is-fade-in');
            }
        }

        viewButtons.forEach((btn) => {
            btn.addEventListener('click', () => switchMode(btn.dataset[`${config.prefix}View`]));
        });

        periodButtons.forEach((btn) => {
            btn.addEventListener('click', () => {
                const val = btn.dataset[`${config.prefix}Period`] || btn.dataset.analyticsPeriod;
                loadAnalytics(val);
            });
        });

        chartTypeButtons.forEach((btn) => {
            btn.addEventListener('click', () => {
                const raw = btn.dataset[`${config.prefix}ChartType`] || btn.dataset.chartType;
                const nextType = raw === 'bars' ? 'bars' : 'line';
                if (nextType === activeChartType) return;
                activeChartType = nextType;
                chartTypeButtons.forEach((b) => {
                    const bType = b.dataset[`${config.prefix}ChartType`] || b.dataset.chartType;
                    const isActive = bType === activeChartType;
                    b.classList.toggle('is-active', isActive);
                    b.setAttribute('aria-pressed', String(isActive));
                });
                const cached = analyticsCache.get(cacheKey(activePeriod));
                if (cached) renderAnalytics(cached.data);
            });
        });

        scopeButtons.forEach((btn) => {
            btn.addEventListener('click', () => switchScope(btn.dataset[`${config.prefix}Scope`]));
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
        if (initialEl?.dataset[config.monthDataAttr]) {
            const meta = readMonthMetaFromEl(initialEl);
            activeMonth = meta.month;
            monthCache.set(cacheKey(meta.month), { ...meta, html: initialEl.outerHTML, scope: activeScope, fetchedAt: Date.now() });
            syncMonthHeader(meta);
        }
        bindDayButtons();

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
            io.observe(root);
        } else {
            setTimeout(startLazyPrefetch, 250);
        }

        return {
            refreshIfStale() {
                if (activeMode === 'charts') {
                    loadAnalytics(activePeriod, { silent: true });
                } else if (isStale(lastCalendarSyncAt, TAB_REVALIDATE_TTL_MS)) {
                    fetchMonthData(activeMonth, { force: true })
                        .then((fresh) => {
                            if (fresh && activeMonth === fresh.month && activeMode === 'calendar' && fresh.scope === activeScope) {
                                applyMonthEntry(fresh, 'is-fade-in');
                                lastCalendarSyncAt = Date.now();
                                prefetchNeighbors(activeMonth);
                            }
                        })
                        .catch(() => {});
                }
            },
        };
    }

    // 1. Módulo de Entregas
    const deliveryModule = createCalendarModule(document.querySelector('[data-hub-delivery-chart]'), {
        prefix: 'delivery',
        monthUrlKey: 'hubDeliveryChart',
        analyticsUrlKey: 'deliveryAnalyticsUrl',
        dayUrlKey: 'deliveryDayUrl',
        monthDataAttr: 'deliveryMonth',
        dateDataAttr: 'deliveryDate',
        countDataAttr: 'deliveryCount',
        modalId: 'home-delivery-day-dialog',
        modalLinkId: 'home-day-dialog-link',
        dayTitlePrefix: 'Entregas',
        dayErrorText: 'Falha ao consultar as entregas deste dia.',
        defaultCaption: 'Toque em um dia com entregas para ver os detalhes.',
        scopeTitle: (scope) => (scope === 'org' ? 'Entregas registradas' : 'Minhas entregas'),
        renderDay({ data, modalEl, modalBody, modalLink }) {
            if (!modalBody) return;
            setModalHeader(modalEl, {
                title: `Entregas · ${data.short_date || data.date}`,
                subtitle: data.label || '',
            });
            if (modalLink && data.portal_url) modalLink.href = data.portal_url;

            const items = data.items || [];
            if (!items.length) {
                modalBody.innerHTML = `<div class="home-day-item" style="grid-template-columns:auto minmax(0,1fr)">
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
                const distText = item.distributed_quantity > 0 ? `<span>Distribuído: ${fmtQty(item.distributed_quantity)} ${esc(item.unit)}</span>` : '';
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

            modalBody.innerHTML = `${kpis}<div class="home-day-list">${list}</div>`;
        },
        renderAnalytics(data, chartType) {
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

            const svgOpts = {
                emptyText: 'Sem entregas registradas neste período.',
                pointLabel: (item) => `${item.label}: ${Number(item.count || 0)} entrega(s) · ${fmtQty(item.quantity)}`,
                ariaLabel: 'Evolução de entregas no período',
            };
            const svgHtml = chartType === 'bars'
                ? renderBarsSvg(data.timeline || [], svgOpts)
                : renderLineSvg(data.timeline || [], svgOpts);

            return `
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
        },
    });

    // 2. Módulo de Agenda (Prestadores / Gestão de Serviços / Admin)
    const agendaModule = createCalendarModule(document.querySelector('[data-hub-agenda-chart]'), {
        prefix: 'agenda',
        monthUrlKey: 'agendaMonthUrl',
        analyticsUrlKey: 'agendaAnalyticsUrl',
        dayUrlKey: 'agendaDayUrl',
        monthDataAttr: 'agendaMonth',
        dateDataAttr: 'agendaDate',
        countDataAttr: 'agendaCount',
        modalId: 'home-agenda-day-dialog',
        modalLinkId: 'home-agenda-dialog-link',
        dayTitlePrefix: 'Agenda',
        dayErrorText: 'Falha ao consultar as ordens deste dia.',
        defaultCaption: 'Toque em um dia com ordens para ver os detalhes.',
        scopeTitle: (scope) => (scope === 'org' ? 'Agenda dos prestadores' : 'Minha agenda'),
        renderDay({ data, modalEl, modalBody, modalLink }) {
            if (!modalBody) return;
            setModalHeader(modalEl, {
                title: `Agenda · ${data.short_date || data.date}`,
                subtitle: data.label || '',
            });
            if (modalLink && data.portal_url) modalLink.href = data.portal_url;

            const items = data.items || [];
            if (!items.length) {
                modalBody.innerHTML = `<div class="home-day-item" style="grid-template-columns:auto minmax(0,1fr)">
                    <span class="home-day-thumb" aria-hidden="true"><i class="ph-duotone ph-calendar-x"></i></span>
                    <div class="home-day-copy"><strong>Nenhuma ordem neste dia</strong><span>Escolha outro dia destacado no calendário.</span></div>
                </div>`;
                return;
            }

            const kpiCols = data.organization ? 2 : 1;
            const kpis = `<div class="home-day-kpis" style="grid-template-columns:repeat(${kpiCols},minmax(0,1fr))">
                <div class="home-day-kpi"><span>Ordens</span><strong>${Number(data.total_orders || 0)}</strong></div>
                ${data.organization ? `<div class="home-day-kpi"><span>Prestadores</span><strong>${Number(data.distinct_providers || 0)}</strong></div>` : ''}
            </div>`;

            const list = items.map((item) => {
                const statusCls = ['approved', 'completed', 'settled'].includes(item.status)
                    ? 'is-approved'
                    : (['pending', 'correction_requested', 'submitted'].includes(item.status) ? 'is-pending' : '');
                const providerText = data.organization && item.provider ? `<span>Prestador: ${esc(item.provider)}</span>` : '';
                const beneficiaryText = item.beneficiary ? `<span>Beneficiário: ${esc(item.beneficiary)}</span>` : '';
                const locationText = item.location ? `<small>${esc(item.location)}</small>` : '';
                const linkHtml = item.url
                    ? `<a class="home-day-item-link" href="${esc(item.url)}">Abrir ordem <i class="ph ph-arrow-right" aria-hidden="true"></i></a>`
                    : '';

                return `<article class="home-day-item">
                    <span class="home-day-thumb" aria-hidden="true"><i class="ph-duotone ph-wrench"></i></span>
                    <div class="home-day-copy">
                        <strong>${esc(item.service)} <small class="home-muted">${esc(item.number)}</small></strong>
                        ${providerText}
                        ${beneficiaryText}
                        ${locationText}
                    </div>
                    <div class="home-day-side">
                        ${item.time ? `<span class="home-day-qty">${esc(item.time)}</span>` : ''}
                        <span class="home-day-badge ${statusCls}">${esc(item.status_label)}</span>
                    </div>
                    ${linkHtml}
                </article>`;
            }).join('');

            modalBody.innerHTML = `${kpis}<div class="home-day-list">${list}</div>`;
        },
        renderAnalytics(data, chartType) {
            const maxService = Math.max(1, ...(data.by_service || []).map((s) => Number(s.count || 0)));
            const servicesHtml = (data.by_service || []).length
                ? data.by_service.map((s, idx) => {
                    const pct = Math.max(4, Math.round((Number(s.count || 0) / maxService) * 100));
                    const color = PALETTE[idx % PALETTE.length];
                    return `<div class="home-prod-row">
                        <strong>${esc(s.name)}</strong>
                        <span>${Number(s.count || 0)} ${Number(s.count) === 1 ? 'ordem' : 'ordens'}</span>
                        <span class="home-prod-track"><i style="width:${pct}%;background:${color}"></i></span>
                    </div>`;
                }).join('')
                : '<p class="home-muted">Nenhum serviço registrado no período.</p>';

            const maxProv = Math.max(1, ...(data.by_provider || []).map((p) => Number(p.count || 0)));
            const providersCard = (data.by_provider || []).length
                ? `<div class="home-chart-card">
                    <h3>Prestadores no período</h3>
                    <div class="home-prod-list">${data.by_provider.map((p, idx) => {
                        const pct = Math.max(4, Math.round((Number(p.count || 0) / maxProv) * 100));
                        const color = PALETTE[(idx + 2) % PALETTE.length];
                        return `<div class="home-prod-row">
                            <strong>${esc(p.name)}</strong>
                            <span>${Number(p.count || 0)} ${Number(p.count) === 1 ? 'ordem' : 'ordens'}</span>
                            <span class="home-prod-track"><i style="width:${pct}%;background:${color}"></i></span>
                        </div>`;
                    }).join('')}</div>
                </div>`
                : '';

            const statusHtml = (data.by_status || []).length
                ? `<div class="home-status-pills">${data.by_status.map((s) => {
                    const color = STATUS_COLORS[s.status] || '#64748b';
                    return `<span class="home-status-pill"><i style="background:${color}"></i>${esc(s.label)}: ${s.count}</span>`;
                }).join('')}</div>`
                : '';

            const svgOpts = {
                emptyText: 'Sem ordens registradas neste período.',
                pointLabel: (item) => `${item.label}: ${Number(item.count || 0)} ordem(ns) · ${Number(item.completed || 0)} concluída(s)`,
                ariaLabel: 'Evolução de ordens no período',
            };
            const svgHtml = chartType === 'bars'
                ? renderBarsSvg(data.timeline || [], svgOpts)
                : renderLineSvg(data.timeline || [], svgOpts);

            return `
                <div class="home-analytics-kpis">
                    <div class="home-analytics-kpi"><small>Ordens</small><strong>${Number(data.total_orders || 0)}</strong></div>
                    <div class="home-analytics-kpi"><small>Concluídas</small><strong>${Number(data.completed_orders || 0)}</strong></div>
                    <div class="home-analytics-kpi"><small>${data.organization ? 'Prestadores' : 'Em aberto'}</small><strong>${Number(data.organization ? (data.distinct_providers || 0) : (data.open_orders || 0))}</strong></div>
                </div>
                <div class="home-chart-card">
                    <div class="home-chart-card-head">
                        <h3>Evolução no período</h3>
                        <small class="home-muted" data-chart-point-readout>Toque em um ponto</small>
                    </div>
                    ${svgHtml}
                </div>
                <div class="home-chart-card">
                    <h3>Principais serviços</h3>
                    <div class="home-prod-list">${servicesHtml}</div>
                    ${statusHtml}
                </div>
                ${providersCard}
            `;
        },
    });

    if (deliveryModule) window.SgcHubDeliveries = deliveryModule;
    if (agendaModule) window.SgcHubAgenda = agendaModule;
})();
