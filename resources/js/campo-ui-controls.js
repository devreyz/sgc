/**
 * Sinorb Campo + Esmeralda — Custom Controls Globais
 * 1) Custom Calendar Date Picker para <input type="date">:
 *    - Sempre 6 linhas fixas (42 células) com dias de outros meses visíveis e opacos
 *    - Zero flicker ou salto de altura ao navegar entre meses
 *    - Seletor rápido de mês/ano, Hoje, Limpar e botão rápido × no trigger
 * 2) Custom DateTime-Local Picker para <input type="datetime-local">:
 *    - Mesmo calendário fixo de 42 células + barra de hora/minuto, Agora e Aplicar
 * 3) Custom Month Picker para <input type="month">:
 *    - Seletor de 12 meses com navegação de ano e Mês atual
 * 4) Custom Select para <select> de escolha única:
 *    - Popover/sheet em document.body (nunca cortado por overflow:hidden)
 *    - Busca integrada automática (>= 7 opções ou [data-campo-search])
 *    - Suporte a <optgroup>, teclado, opções disabled/hidden e MutationObserver AJAX
 *
 * Ambos mantêm os inputs/selects nativos no DOM preservando 100% FormData,
 * name, required, min, max, disabled, onchange, reset e validação HTML5.
 */
(() => {
    if (window.SgcCustomControls) return;
    if (document.body?.classList.contains('fi-body')) return;

    const MONTH_NAMES = [
        'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
        'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro',
    ];
    const MONTH_SHORT = [
        'Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun',
        'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez',
    ];
    const WEEKDAYS = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

    const mobileQuery = window.matchMedia('(max-width: 640px)');
    const enhanced = new WeakSet();
    const syncers = new WeakMap();
    const normalize = (value) =>
        String(value ?? '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

    const pad = (num) => String(num).padStart(2, '0');
    const toIsoDate = (y, m, d) => `${String(y).padStart(4, '0')}-${pad(m + 1)}-${pad(d)}`;
    const toIsoMonth = (y, m) => `${String(y).padStart(4, '0')}-${pad(m + 1)}`;
    const formatBrDate = (iso) => {
        const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso ?? '').trim());
        return match ? `${match[3]}/${match[2]}/${match[1]}` : '';
    };
    const formatBrDateTime = (iso) => {
        const match = /^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/.exec(String(iso ?? '').trim());
        if (!match) return formatBrDate(iso);
        return `${match[3]}/${match[2]}/${match[1]} · ${match[4]}:${match[5]}`;
    };
    const formatBrMonth = (iso) => {
        const match = /^(\d{4})-(\d{2})/.exec(String(iso ?? '').trim());
        if (!match) return '';
        const idx = Number(match[2]) - 1;
        return idx >= 0 && idx < 12 ? `${MONTH_NAMES[idx]} de ${match[1]}` : '';
    };
    const parseIsoDate = (iso) => {
        const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso ?? '').trim());
        if (!match) return null;
        const y = Number(match[1]);
        const m = Number(match[2]) - 1;
        const d = Number(match[3]);
        const date = new Date(y, m, d);
        if (date.getFullYear() !== y || date.getMonth() !== m || date.getDate() !== d) return null;
        return date;
    };
    const parseIsoTime = (iso) => {
        const match = /[T ](\d{2}):(\d{2})/.exec(String(iso ?? '').trim());
        return match ? { h: Math.min(23, Number(match[1])), m: Math.min(59, Number(match[2])) } : null;
    };
    const parseIsoMonth = (iso) => {
        const match = /^(\d{4})-(\d{2})/.exec(String(iso ?? '').trim());
        if (!match) return null;
        const y = Number(match[1]);
        const m = Number(match[2]) - 1;
        return m >= 0 && m < 12 ? { y, m } : null;
    };

    const isEligible = (el) => {
        if (!el || !el.isConnected) return false;
        if (el.closest('.fi-body, [data-sgc-ui-popover], [data-native-controls]')) return false;
        return true;
    };

    function patchPropertySetter(el, proto, prop, onSet) {
        const marker = `__sgcPatched_${prop}`;
        if (el[marker]) return;
        const descriptor = Object.getOwnPropertyDescriptor(proto, prop);
        if (!descriptor || !descriptor.set || !descriptor.get) return;
        el[marker] = true;
        Object.defineProperty(el, prop, {
            configurable: true,
            get() {
                return descriptor.get.call(this);
            },
            set(value) {
                descriptor.set.call(this, value);
                onSet();
            },
        });
    }

    function createClearButton(input, onClear) {
        const clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'sgc-ui-clear-btn';
        clearBtn.setAttribute('aria-label', 'Limpar valor');
        clearBtn.title = 'Limpar';
        clearBtn.innerHTML = '<i class="ph ph-x" aria-hidden="true"></i>';
        clearBtn.hidden = true;
        clearBtn.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            if (input.disabled || input.required) return;
            input.value = '';
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            onClear();
        });
        return clearBtn;
    }

    /* =====================================================================
     * POPOVER / SHEET COMPARTILHADO
     * ===================================================================== */

    let activePopover = null;
    let activeTrigger = null;

    function getBackdrop() {
        let backdrop = document.getElementById('sgc-ui-backdrop');
        if (!backdrop) {
            backdrop = document.createElement('div');
            backdrop.id = 'sgc-ui-backdrop';
            backdrop.className = 'sgc-ui-backdrop';
            backdrop.hidden = true;
            backdrop.addEventListener('click', closeActivePopover);
            document.body.append(backdrop);
        }
        return backdrop;
    }

    function positionPopover(popover, trigger) {
        if (mobileQuery.matches) {
            popover.classList.add('is-sheet');
            popover.style.top = '';
            popover.style.left = '';
            popover.style.width = '';
            popover.style.maxHeight = '';
            getBackdrop().hidden = false;
            return;
        }
        popover.classList.remove('is-sheet');
        getBackdrop().hidden = true;

        const rect = trigger.getBoundingClientRect();
        const isCalendar = popover.classList.contains('sgc-popover-calendar');
        const desiredWidth = isCalendar ? Math.min(324, window.innerWidth - 20) : Math.max(rect.width, 220);
        const width = Math.min(desiredWidth, window.innerWidth - 20);
        popover.style.width = `${width}px`;

        const spaceBelow = window.innerHeight - rect.bottom - 12;
        const spaceAbove = rect.top - 12;
        const popHeight = popover.offsetHeight || (isCalendar ? 390 : 300);

        let top;
        let maxHeight = 360;
        if (spaceBelow >= Math.min(popHeight, 260) || spaceBelow >= spaceAbove) {
            top = rect.bottom + 6;
            maxHeight = Math.max(180, Math.min(390, spaceBelow));
        } else {
            maxHeight = Math.max(180, Math.min(390, spaceAbove));
            top = Math.max(12, rect.top - Math.min(popHeight, maxHeight) - 6);
        }

        let left = rect.left;
        if (left + width > window.innerWidth - 10) {
            left = Math.max(10, window.innerWidth - width - 10);
        }
        if (left < 10) left = 10;

        popover.style.top = `${Math.round(top)}px`;
        popover.style.left = `${Math.round(left)}px`;
        popover.style.maxHeight = isCalendar ? '' : `${Math.round(maxHeight)}px`;
    }

    function closeActivePopover() {
        if (!activePopover) return;
        const trigger = activeTrigger;
        activePopover.remove();
        activePopover = null;
        activeTrigger = null;
        getBackdrop().hidden = true;
        if (trigger) {
            trigger.setAttribute('aria-expanded', 'false');
            trigger.classList.remove('is-open');
        }
    }

    function openPopover(popover, trigger) {
        const wasSame = activeTrigger === trigger;
        closeActivePopover();
        if (wasSame) return false;

        popover.setAttribute('data-sgc-ui-popover', '1');
        const parentDialog = trigger.closest('dialog[open]');
        const mountTarget = parentDialog || document.body;
        mountTarget.append(popover);

        activePopover = popover;
        activeTrigger = trigger;
        trigger.setAttribute('aria-expanded', 'true');
        trigger.classList.add('is-open');

        positionPopover(popover, trigger);
        return true;
    }

    document.addEventListener('pointerdown', (event) => {
        if (!activePopover) return;
        if (activePopover.contains(event.target) || activeTrigger?.contains(event.target)) return;
        closeActivePopover();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && activePopover) {
            event.preventDefault();
            event.stopPropagation();
            const t = activeTrigger;
            closeActivePopover();
            t?.focus();
        }
    }, true);

    window.addEventListener('resize', () => {
        if (activePopover && activeTrigger) positionPopover(activePopover, activeTrigger);
    }, { passive: true });

    window.addEventListener('scroll', (event) => {
        if (!activePopover || !activeTrigger) return;
        if (activePopover.contains(event.target)) return;
        if (!mobileQuery.matches) positionPopover(activePopover, activeTrigger);
    }, { passive: true, capture: true });

    /* =====================================================================
     * CUSTOM DATE & DATETIME-LOCAL PICKER (6 LINHAS FIXAS / 42 CÉLULAS)
     * ===================================================================== */

    function openCalendarPopover(input, trigger, withTime = false) {
        if (input.disabled || input.readOnly) return;

        const today = new Date();
        const todayIso = toIsoDate(today.getFullYear(), today.getMonth(), today.getDate());
        const selectedDate = parseIsoDate(input.value);
        const selectedTime = parseIsoTime(input.value);

        let viewYear = (selectedDate || today).getFullYear();
        let viewMonth = (selectedDate || today).getMonth();
        let draftDateIso = selectedDate ? toIsoDate(selectedDate.getFullYear(), selectedDate.getMonth(), selectedDate.getDate()) : '';
        let draftHour = selectedTime ? selectedTime.h : today.getHours();
        let draftMinute = selectedTime ? selectedTime.m : today.getMinutes();
        let pickerMode = 'days';

        const popover = document.createElement('div');
        popover.className = 'sgc-ui-popover sgc-popover-calendar';
        popover.setAttribute('role', 'dialog');
        popover.setAttribute('aria-modal', 'true');
        popover.setAttribute('aria-label', withTime ? 'Selecionar data e hora' : 'Selecionar data');

        const minIso = (input.min || '').slice(0, 10);
        const maxIso = (input.max || '').slice(0, 10);

        const header = document.createElement('div');
        header.className = 'sgc-cal-head';
        const prevBtn = document.createElement('button');
        prevBtn.type = 'button';
        prevBtn.className = 'sgc-cal-nav';
        prevBtn.setAttribute('aria-label', 'Mês anterior');
        prevBtn.innerHTML = '<i class="ph ph-caret-left" aria-hidden="true"></i>';

        const titleBtn = document.createElement('button');
        titleBtn.type = 'button';
        titleBtn.className = 'sgc-cal-title';
        titleBtn.setAttribute('aria-label', 'Escolher mês e ano');

        const nextBtn = document.createElement('button');
        nextBtn.type = 'button';
        nextBtn.className = 'sgc-cal-nav';
        nextBtn.setAttribute('aria-label', 'Próximo mês');
        nextBtn.innerHTML = '<i class="ph ph-caret-right" aria-hidden="true"></i>';

        header.append(prevBtn, titleBtn, nextBtn);

        const body = document.createElement('div');
        body.className = 'sgc-cal-body';

        const weekRow = document.createElement('div');
        weekRow.className = 'sgc-cal-week';
        WEEKDAYS.forEach((label, idx) => {
            const span = document.createElement('span');
            span.textContent = label;
            if (idx === 0) span.classList.add('is-sunday');
            weekRow.append(span);
        });

        const grid = document.createElement('div');
        grid.className = 'sgc-cal-grid';

        const monthPanel = document.createElement('div');
        monthPanel.className = 'sgc-cal-month-panel';
        monthPanel.hidden = true;

        body.append(weekRow, grid, monthPanel);

        // Barra opcional de horário para datetime-local
        let hourInput = null;
        let minuteInput = null;
        let timeBar = null;
        if (withTime) {
            timeBar = document.createElement('div');
            timeBar.className = 'sgc-cal-time-bar';
            const timeLabel = document.createElement('span');
            timeLabel.className = 'sgc-cal-time-label';
            timeLabel.innerHTML = '<i class="ph ph-clock" aria-hidden="true"></i> Horário';

            const timeControls = document.createElement('div');
            timeControls.className = 'sgc-cal-time-controls';

            hourInput = document.createElement('input');
            hourInput.type = 'number';
            hourInput.min = '0';
            hourInput.max = '23';
            hourInput.value = pad(draftHour);
            hourInput.className = 'sgc-cal-time-input';
            hourInput.setAttribute('aria-label', 'Hora');

            const sep = document.createElement('span');
            sep.className = 'sgc-cal-time-sep';
            sep.textContent = ':';

            minuteInput = document.createElement('input');
            minuteInput.type = 'number';
            minuteInput.min = '0';
            minuteInput.max = '59';
            minuteInput.value = pad(draftMinute);
            minuteInput.className = 'sgc-cal-time-input';
            minuteInput.setAttribute('aria-label', 'Minutos');

            const clampTime = () => {
                draftHour = Math.max(0, Math.min(23, Number(hourInput.value) || 0));
                draftMinute = Math.max(0, Math.min(59, Number(minuteInput.value) || 0));
                hourInput.value = pad(draftHour);
                minuteInput.value = pad(draftMinute);
            };
            hourInput.addEventListener('change', clampTime);
            minuteInput.addEventListener('change', clampTime);

            timeControls.append(hourInput, sep, minuteInput);
            timeBar.append(timeLabel, timeControls);
        }

        const footer = document.createElement('div');
        footer.className = 'sgc-cal-foot';
        const footLeft = document.createElement('div');
        footLeft.className = 'sgc-cal-foot-group';

        const todayBtn = document.createElement('button');
        todayBtn.type = 'button';
        todayBtn.className = 'sgc-cal-foot-btn is-today-btn';
        todayBtn.textContent = withTime ? 'Agora' : 'Hoje';

        const clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'sgc-cal-foot-btn';
        clearBtn.textContent = 'Limpar';
        clearBtn.hidden = input.required;

        footLeft.append(todayBtn, clearBtn);
        footer.append(footLeft);

        if (withTime) {
            const applyBtn = document.createElement('button');
            applyBtn.type = 'button';
            applyBtn.className = 'sgc-cal-foot-btn is-apply-btn';
            applyBtn.textContent = 'Aplicar';
            applyBtn.addEventListener('click', () => {
                draftHour = Math.max(0, Math.min(23, Number(hourInput.value) || 0));
                draftMinute = Math.max(0, Math.min(59, Number(minuteInput.value) || 0));
                const datePart = draftDateIso || todayIso;
                applyValue(`${datePart}T${pad(draftHour)}:${pad(draftMinute)}`);
            });
            footer.append(applyBtn);
        }

        popover.append(header, body);
        if (timeBar) popover.append(timeBar);
        popover.append(footer);

        function applyValue(val) {
            input.value = val;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            syncers.get(input)?.();
            closeActivePopover();
            trigger.focus();
        }

        function renderDays() {
            pickerMode = 'days';
            weekRow.hidden = false;
            grid.hidden = false;
            monthPanel.hidden = true;
            titleBtn.innerHTML = `<span>${MONTH_NAMES[viewMonth]} de ${viewYear}</span><i class="ph ph-caret-down" aria-hidden="true"></i>`;
            prevBtn.setAttribute('aria-label', 'Mês anterior');
            nextBtn.setAttribute('aria-label', 'Próximo mês');

            const first = new Date(viewYear, viewMonth, 1);
            const start = new Date(viewYear, viewMonth, 1 - first.getDay());
            const activeIso = withTime ? draftDateIso : input.value;

            const frag = document.createDocumentFragment();
            // Sempre exatamente 42 células (6 linhas x 7 colunas) para zero flicker
            for (let i = 0; i < 42; i++) {
                const current = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i);
                const cy = current.getFullYear();
                const cm = current.getMonth();
                const cd = current.getDate();
                const iso = toIsoDate(cy, cm, cd);
                const isOutside = cm !== viewMonth || cy !== viewYear;
                const isSunday = current.getDay() === 0;
                const disabled = (minIso && iso < minIso) || (maxIso && iso > maxIso);

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'sgc-cal-day';
                if (isOutside) btn.classList.add('is-outside');
                if (isSunday) btn.classList.add('is-sunday');
                if (iso === todayIso) btn.classList.add('is-today');
                if (iso === activeIso) btn.classList.add('is-selected');
                btn.textContent = String(cd);
                btn.disabled = Boolean(disabled);
                btn.setAttribute('aria-label', `${pad(cd)}/${pad(cm + 1)}/${cy}`);
                if (iso === activeIso) btn.setAttribute('aria-pressed', 'true');
                btn.addEventListener('click', () => {
                    if (withTime) {
                        draftDateIso = iso;
                        viewYear = cy;
                        viewMonth = cm;
                        renderDays();
                    } else {
                        applyValue(iso);
                    }
                });
                frag.append(btn);
            }
            grid.replaceChildren(frag);
        }

        function renderMonths() {
            pickerMode = 'months';
            weekRow.hidden = true;
            grid.hidden = true;
            monthPanel.hidden = false;
            titleBtn.innerHTML = `<span>${viewYear}</span><i class="ph ph-caret-up" aria-hidden="true"></i>`;
            prevBtn.setAttribute('aria-label', 'Ano anterior');
            nextBtn.setAttribute('aria-label', 'Próximo ano');

            const frag = document.createDocumentFragment();
            MONTH_SHORT.forEach((label, idx) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'sgc-cal-month-btn';
                if (idx === viewMonth) btn.classList.add('is-selected');
                btn.textContent = label;
                btn.addEventListener('click', () => {
                    viewMonth = idx;
                    renderDays();
                });
                frag.append(btn);
            });
            monthPanel.replaceChildren(frag);
        }

        prevBtn.addEventListener('click', () => {
            if (pickerMode === 'months') {
                viewYear -= 1;
                renderMonths();
            } else {
                const next = new Date(viewYear, viewMonth - 1, 1);
                viewYear = next.getFullYear();
                viewMonth = next.getMonth();
                renderDays();
            }
        });

        nextBtn.addEventListener('click', () => {
            if (pickerMode === 'months') {
                viewYear += 1;
                renderMonths();
            } else {
                const next = new Date(viewYear, viewMonth + 1, 1);
                viewYear = next.getFullYear();
                viewMonth = next.getMonth();
                renderDays();
            }
        });

        titleBtn.addEventListener('click', () => {
            if (pickerMode === 'days') renderMonths();
            else renderDays();
        });

        const todayDisabled = (minIso && todayIso < minIso) || (maxIso && todayIso > maxIso);
        todayBtn.disabled = Boolean(todayDisabled);
        todayBtn.addEventListener('click', () => {
            const now = new Date();
            const nowDate = toIsoDate(now.getFullYear(), now.getMonth(), now.getDate());
            applyValue(withTime ? `${nowDate}T${pad(now.getHours())}:${pad(now.getMinutes())}` : nowDate);
        });
        clearBtn.addEventListener('click', () => applyValue(''));

        renderDays();
        if (openPopover(popover, trigger)) {
            positionPopover(popover, trigger);
            (popover.querySelector('.sgc-cal-day.is-selected') || popover.querySelector('.sgc-cal-day.is-today') || prevBtn)?.focus?.({ preventScroll: true });
        }
    }

    function openMonthPopover(input, trigger) {
        if (input.disabled || input.readOnly) return;

        const today = new Date();
        const parsed = parseIsoMonth(input.value);
        let viewYear = (parsed || today).y;

        const popover = document.createElement('div');
        popover.className = 'sgc-ui-popover sgc-popover-calendar';
        popover.setAttribute('role', 'dialog');
        popover.setAttribute('aria-modal', 'true');
        popover.setAttribute('aria-label', 'Selecionar mês');

        const header = document.createElement('div');
        header.className = 'sgc-cal-head';
        const prevBtn = document.createElement('button');
        prevBtn.type = 'button';
        prevBtn.className = 'sgc-cal-nav';
        prevBtn.setAttribute('aria-label', 'Ano anterior');
        prevBtn.innerHTML = '<i class="ph ph-caret-left" aria-hidden="true"></i>';

        const titleBtn = document.createElement('div');
        titleBtn.className = 'sgc-cal-title is-static';

        const nextBtn = document.createElement('button');
        nextBtn.type = 'button';
        nextBtn.className = 'sgc-cal-nav';
        nextBtn.setAttribute('aria-label', 'Próximo ano');
        nextBtn.innerHTML = '<i class="ph ph-caret-right" aria-hidden="true"></i>';
        header.append(prevBtn, titleBtn, nextBtn);

        const body = document.createElement('div');
        body.className = 'sgc-cal-body is-month-only';
        const monthPanel = document.createElement('div');
        monthPanel.className = 'sgc-cal-month-panel';
        body.append(monthPanel);

        const footer = document.createElement('div');
        footer.className = 'sgc-cal-foot';
        const thisMonthBtn = document.createElement('button');
        thisMonthBtn.type = 'button';
        thisMonthBtn.className = 'sgc-cal-foot-btn is-today-btn';
        thisMonthBtn.textContent = 'Mês atual';
        const clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'sgc-cal-foot-btn';
        clearBtn.textContent = 'Limpar';
        clearBtn.hidden = input.required;
        footer.append(thisMonthBtn, clearBtn);

        popover.append(header, body, footer);

        const applyMonth = (val) => {
            input.value = val;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            syncers.get(input)?.();
            closeActivePopover();
            trigger.focus();
        };

        const render = () => {
            titleBtn.textContent = String(viewYear);
            const active = input.value;
            const frag = document.createDocumentFragment();
            MONTH_SHORT.forEach((label, idx) => {
                const iso = toIsoMonth(viewYear, idx);
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'sgc-cal-month-btn';
                if (iso === active) btn.classList.add('is-selected');
                btn.textContent = label;
                btn.addEventListener('click', () => applyMonth(iso));
                frag.append(btn);
            });
            monthPanel.replaceChildren(frag);
        };

        prevBtn.addEventListener('click', () => { viewYear -= 1; render(); });
        nextBtn.addEventListener('click', () => { viewYear += 1; render(); });
        thisMonthBtn.addEventListener('click', () => applyMonth(toIsoMonth(today.getFullYear(), today.getMonth())));
        clearBtn.addEventListener('click', () => applyMonth(''));

        render();
        openPopover(popover, trigger);
        positionPopover(popover, trigger);
    }

    function enhanceTemporalInput(input, kind) {
        if (enhanced.has(input) || input.hasAttribute('data-native-date') || !isEligible(input)) return;
        enhanced.add(input);

        const wrap = document.createElement('span');
        wrap.className = 'sgc-ui-control sgc-date-wrap';

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'sgc-date-trigger';
        trigger.setAttribute('aria-haspopup', 'dialog');
        trigger.setAttribute('aria-expanded', 'false');

        const valueSpan = document.createElement('span');
        valueSpan.className = 'sgc-date-value';

        const iconSpan = document.createElement('i');
        iconSpan.className = `ph ${kind === 'datetime' ? 'ph-calendar-dots' : 'ph-calendar-blank'} sgc-ui-trailing-icon`;
        iconSpan.setAttribute('aria-hidden', 'true');

        const placeholderText = kind === 'datetime'
            ? 'dd/mm/aaaa · --:--'
            : kind === 'month'
                ? 'Selecionar mês'
                : 'dd/mm/aaaa';

        const formatValue = () => {
            if (kind === 'datetime') return formatBrDateTime(input.value);
            if (kind === 'month') return formatBrMonth(input.value);
            return formatBrDate(input.value);
        };

        let clearBtn = null;
        const sync = () => {
            const text = formatValue();
            valueSpan.textContent = text || placeholderText;
            trigger.classList.toggle('is-placeholder', !text);
            trigger.disabled = input.disabled;
            wrap.classList.toggle('is-disabled', input.disabled);
            const canClear = Boolean(text) && !input.required && !input.disabled && !input.readOnly;
            if (clearBtn) clearBtn.hidden = !canClear;
            wrap.classList.toggle('has-clear', canClear);
        };

        clearBtn = createClearButton(input, () => { sync(); trigger.focus(); });

        trigger.append(valueSpan, iconSpan);
        input.before(wrap);
        wrap.append(input, trigger, clearBtn);
        input.classList.add('sgc-native-control-hidden');
        input.tabIndex = -1;
        input.setAttribute('aria-hidden', 'true');

        syncers.set(input, sync);
        patchPropertySetter(input, HTMLInputElement.prototype, 'value', sync);
        input.addEventListener('input', sync);
        input.addEventListener('change', sync);
        input.form?.addEventListener('reset', () => setTimeout(sync, 0));

        const attrObserver = new MutationObserver(sync);
        attrObserver.observe(input, { attributes: true, attributeFilter: ['disabled', 'required', 'value'] });

        trigger.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            if (kind === 'month') openMonthPopover(input, trigger);
            else openCalendarPopover(input, trigger, kind === 'datetime');
        });

        const label = input.closest('label');
        if (label) {
            label.addEventListener('click', (event) => {
                if (event.target === input || (event.target === label && !wrap.contains(event.target))) {
                    event.preventDefault();
                    trigger.focus();
                }
            });
        }

        sync();
    }

    /* =====================================================================
     * CUSTOM SELECT GLOBAL COM BUSCA INTEGRADA
     * ===================================================================== */

    function openSelectPopover(select, trigger) {
        if (select.disabled) return;

        const popover = document.createElement('div');
        popover.className = 'sgc-ui-popover sgc-popover-select';
        popover.setAttribute('role', 'listbox');
        const labelText = select.dataset.campoSearch || select.closest('label')?.querySelector('span')?.textContent?.trim() || 'Opções';
        popover.setAttribute('aria-label', labelText);

        const allOptions = [...select.options];
        const showSearch = select.hasAttribute('data-campo-search') || allOptions.length >= 7;

        let searchInput = null;
        if (showSearch) {
            const searchWrap = document.createElement('div');
            searchWrap.className = 'sgc-select-search-wrap';
            const searchIcon = document.createElement('i');
            searchIcon.className = 'ph ph-magnifying-glass';
            searchIcon.setAttribute('aria-hidden', 'true');
            searchInput = document.createElement('input');
            searchInput.type = 'search';
            searchInput.className = 'sgc-select-search';
            searchInput.placeholder = select.dataset.campoSearch || 'Pesquisar opção...';
            searchInput.setAttribute('aria-label', searchInput.placeholder);
            searchWrap.append(searchIcon, searchInput);
            popover.append(searchWrap);
        }

        const list = document.createElement('div');
        list.className = 'sgc-select-list';
        popover.append(list);

        let focusedIdx = -1;
        let visibleItems = [];

        function setFocused(idx) {
            visibleItems.forEach((btn, i) => btn.classList.toggle('is-focused', i === idx));
            focusedIdx = idx;
            if (idx >= 0 && visibleItems[idx]) {
                visibleItems[idx].scrollIntoView({ block: 'nearest' });
            }
        }

        function chooseOption(option) {
            if (!option || option.disabled) return;
            select.value = option.value;
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
            syncers.get(select)?.();
            closeActivePopover();
            trigger.focus();
        }

        function buildOptionButton(option) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'sgc-select-option';
            btn.setAttribute('role', 'option');
            const isSelected = option.selected;
            btn.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            if (isSelected) btn.classList.add('is-selected');
            if (option.disabled) btn.disabled = true;

            const labelSpan = document.createElement('span');
            labelSpan.className = 'sgc-select-option-label';
            labelSpan.textContent = option.textContent.trim() || '—';
            btn.append(labelSpan);

            if (isSelected) {
                const check = document.createElement('i');
                check.className = 'ph ph-check sgc-select-check';
                check.setAttribute('aria-hidden', 'true');
                btn.append(check);
            }

            btn.addEventListener('click', () => chooseOption(option));
            return btn;
        }

        function renderOptions(term = '') {
            const query = normalize(term).trim();
            const words = query ? query.split(/\s+/) : [];
            const frag = document.createDocumentFragment();
            visibleItems = [];
            let anyRendered = false;

            [...select.children].forEach((child) => {
                if (child.tagName === 'OPTGROUP') {
                    const groupFrag = document.createDocumentFragment();
                    let groupHas = false;
                    [...child.children].forEach((opt) => {
                        if (opt.tagName !== 'OPTION' || opt.hidden) return;
                        const text = opt.textContent.trim();
                        if (words.length && !words.every((w) => normalize(text).includes(w))) return;
                        groupHas = true;
                        const btn = buildOptionButton(opt);
                        groupFrag.append(btn);
                        if (!opt.disabled) visibleItems.push(btn);
                    });
                    if (groupHas) {
                        const groupLabel = document.createElement('div');
                        groupLabel.className = 'sgc-select-group-label';
                        groupLabel.textContent = child.label;
                        frag.append(groupLabel, groupFrag);
                        anyRendered = true;
                    }
                } else if (child.tagName === 'OPTION' && !child.hidden) {
                    const text = child.textContent.trim();
                    if (words.length && !words.every((w) => normalize(text).includes(w))) return;
                    const btn = buildOptionButton(child);
                    frag.append(btn);
                    if (!child.disabled) visibleItems.push(btn);
                    anyRendered = true;
                }
            });

            if (!anyRendered) {
                const empty = document.createElement('div');
                empty.className = 'sgc-select-empty';
                empty.textContent = 'Nenhum resultado encontrado.';
                frag.append(empty);
            }

            list.replaceChildren(frag);
            const selectedIdx = visibleItems.findIndex((b) => b.classList.contains('is-selected'));
            setFocused(selectedIdx >= 0 ? selectedIdx : -1);
        }

        if (searchInput) {
            searchInput.addEventListener('input', () => renderOptions(searchInput.value));
        }

        popover.addEventListener('keydown', (event) => {
            if (!visibleItems.length) return;
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                setFocused((focusedIdx + 1) % visibleItems.length);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                setFocused((focusedIdx - 1 + visibleItems.length) % visibleItems.length);
            } else if (event.key === 'Home' && event.target !== searchInput) {
                event.preventDefault();
                setFocused(0);
            } else if (event.key === 'End' && event.target !== searchInput) {
                event.preventDefault();
                setFocused(visibleItems.length - 1);
            } else if (event.key === 'Enter' && focusedIdx >= 0) {
                event.preventDefault();
                visibleItems[focusedIdx].click();
            }
        });

        renderOptions('');
        if (openPopover(popover, trigger)) {
            positionPopover(popover, trigger);
            if (searchInput && !mobileQuery.matches) {
                searchInput.focus({ preventScroll: true });
            } else {
                const selectedEl = list.querySelector('.sgc-select-option.is-selected');
                selectedEl?.scrollIntoView({ block: 'center' });
            }
        }
    }

    function enhanceSelect(select) {
        if (enhanced.has(select) || !isEligible(select)) return;
        if (select.multiple || select.hasAttribute('data-native-select')) return;
        if (select.size && Number(select.size) > 1) return;
        enhanced.add(select);

        const wrap = document.createElement('span');
        wrap.className = 'sgc-ui-control sgc-select-wrap';

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'sgc-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');

        const valueSpan = document.createElement('span');
        valueSpan.className = 'sgc-select-value';
        const caret = document.createElement('i');
        caret.className = 'ph ph-caret-down sgc-select-caret sgc-ui-trailing-icon';
        caret.setAttribute('aria-hidden', 'true');

        trigger.append(valueSpan, caret);

        select.before(wrap);
        wrap.append(select, trigger);
        select.classList.add('sgc-native-control-hidden');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');

        const siblingIcon = wrap.parentElement?.querySelector?.('.cm-filter-icon');
        if (siblingIcon) siblingIcon.hidden = true;

        const sync = () => {
            const option = select.options[select.selectedIndex];
            const label = option ? option.textContent.trim() : '';
            valueSpan.textContent = label || 'Selecione...';
            trigger.classList.toggle('is-placeholder', !option || option.value === '');
            trigger.disabled = select.disabled;
            wrap.classList.toggle('is-disabled', select.disabled);
        };

        syncers.set(select, sync);
        patchPropertySetter(select, HTMLSelectElement.prototype, 'value', sync);
        patchPropertySetter(select, HTMLSelectElement.prototype, 'selectedIndex', sync);
        select.addEventListener('input', sync);
        select.addEventListener('change', sync);
        select.form?.addEventListener('reset', () => setTimeout(sync, 0));

        const optObserver = new MutationObserver(() => sync());
        optObserver.observe(select, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['disabled', 'hidden', 'label', 'selected'],
        });

        trigger.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            openSelectPopover(select, trigger);
        });

        sync();
    }

    function enhanceAll(root = document) {
        if (!root || !root.querySelectorAll) return;
        root.querySelectorAll('input[type="date"]').forEach((el) => enhanceTemporalInput(el, 'date'));
        root.querySelectorAll('input[type="datetime-local"]').forEach((el) => enhanceTemporalInput(el, 'datetime'));
        root.querySelectorAll('input[type="month"]').forEach((el) => enhanceTemporalInput(el, 'month'));
        root.querySelectorAll('select').forEach(enhanceSelect);
    }

    let rafId = null;
    function scheduleScan() {
        if (rafId !== null) return;
        rafId = window.requestAnimationFrame(() => {
            rafId = null;
            enhanceAll(document);
        });
    }

    window.SgcCustomControls = Object.freeze({
        enhance: enhanceAll,
        close: closeActivePopover,
        sync: (el) => syncers.get(el)?.(),
    });

    function start() {
        enhanceAll(document);
        const bodyObserver = new MutationObserver((mutations) => {
            for (const m of mutations) {
                if (m.addedNodes.length > 0) {
                    scheduleScan();
                    return;
                }
            }
        });
        bodyObserver.observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
})();
