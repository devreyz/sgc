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

    const sheetGestures = () => window.SgcSheetGestures || {
        evaluateSheetDragDismiss: ({ deltaY = 0, velocityY = 0, sheetHeight = 400 } = {}) => {
            if (!Number.isFinite(deltaY) || deltaY <= 0) return false;
            const threshold = Math.min(120, Math.max(68, (sheetHeight || 400) * 0.24));
            return deltaY >= threshold || (deltaY >= 28 && velocityY >= 0.55);
        },
        computeSheetDragOffset: (rawDy = 0) => (rawDy >= 0 ? rawDy : -Math.min(18, Math.pow(Math.abs(rawDy), 0.58))),
        computeBackdropFade: (deltaY = 0, sheetHeight = 400) => Math.max(0.25, Math.min(1, 1 - (Math.max(0, deltaY) / ((sheetHeight || 400) * 0.9)) * 0.75)),
    };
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
     * POPOVER / SHEET COMPARTILHADO + BACK ACTIONS (APK + WEB/PWA + ESC)
     * ===================================================================== */

    const HISTORY_KEY = 'sgcUiPopover';
    const isNativeCapacitor = () => Boolean(window.Capacitor?.isNativePlatform?.());

    let activePopover = null;
    let activeTrigger = null;
    let historyGuardToken = null;
    let ignoringGuardPop = false;
    let pageUnloading = false;
    let viewportSyncBound = false;
    let clickShieldUntil = 0;
    let clickShieldBound = false;
    let backdropDown = null;

    function installClickShield(durationMs = 380) {
        clickShieldUntil = Math.max(clickShieldUntil, Date.now() + durationMs);
        if (clickShieldBound) return;
        clickShieldBound = true;
        const block = (event) => {
            if (Date.now() > clickShieldUntil) return;
            if (event.target?.closest?.('.sgc-ui-popover, .sgc-kb-root')) return;
            event.preventDefault();
            event.stopPropagation();
            if (typeof event.stopImmediatePropagation === 'function') {
                event.stopImmediatePropagation();
            }
        };
        ['click', 'mousedown', 'mouseup', 'pointerup', 'touchend'].forEach((type) => {
            window.addEventListener(type, block, { capture: true, passive: false });
        });
    }

    function bindCalendarSwipe(container, { getTarget, onPrev, onNext }) {
        let startX = null;
        let startY = null;
        let lastX = 0;
        let lastTime = 0;
        let velocityX = 0;
        let axis = null;
        let pointerId = null;
        let suppressClickUntil = 0;

        const playSlide = (dir) => {
            const target = getTarget();
            if (!target) return;
            target.classList.remove('sgc-cal-slide-next', 'sgc-cal-slide-prev');
            void target.offsetWidth;
            const cls = dir === 'next' ? 'sgc-cal-slide-next' : 'sgc-cal-slide-prev';
            target.classList.add(cls);
            const cleanup = () => target.classList.remove(cls);
            target.addEventListener('animationend', cleanup, { once: true });
            window.setTimeout(cleanup, 220);
        };

        const resetDrag = () => {
            const target = getTarget();
            if (target) {
                target.style.transition = '';
                target.style.transform = '';
            }
            startX = null;
            startY = null;
            axis = null;
            velocityX = 0;
            pointerId = null;
        };

        container.addEventListener('click', (event) => {
            if (Date.now() < suppressClickUntil) {
                event.preventDefault();
                event.stopPropagation();
            }
        }, true);

        container.addEventListener('pointerdown', (event) => {
            if (event.pointerType === 'mouse' && event.button !== 0) return;
            startX = event.clientX;
            startY = event.clientY;
            lastX = event.clientX;
            lastTime = performance.now();
            velocityX = 0;
            axis = null;
            pointerId = event.pointerId;
        });

        container.addEventListener('pointermove', (event) => {
            if (startX === null || event.pointerId !== pointerId) return;
            const dx = event.clientX - startX;
            const dy = event.clientY - startY;
            if (!axis) {
                if (Math.abs(dx) > Math.abs(dy) * 1.15 && Math.abs(dx) >= 10) {
                    axis = 'x';
                    try { container.setPointerCapture(event.pointerId); } catch (_) {}
                } else if (Math.abs(dy) > 10) {
                    resetDrag();
                    return;
                } else {
                    return;
                }
            }
            const now = performance.now();
            const dt = Math.max(8, now - lastTime);
            velocityX = (event.clientX - lastX) / dt;
            lastX = event.clientX;
            lastTime = now;

            const target = getTarget();
            if (target) {
                const clamped = Math.max(-68, Math.min(68, dx * 0.65));
                target.style.transition = 'none';
                target.style.transform = `translate3d(${clamped}px, 0, 0)`;
            }
        });

        const finishSwipe = (event) => {
            if (startX === null || (event && event.pointerId !== pointerId)) return;
            const dx = event ? event.clientX - startX : 0;
            const wasHorizontal = axis === 'x';
            if (pointerId !== null) {
                try { container.releasePointerCapture(pointerId); } catch (_) {}
            }
            const absDx = Math.abs(dx);
            const triggered = wasHorizontal && (absDx >= 42 || (absDx >= 22 && Math.abs(velocityX) >= 0.45));
            resetDrag();
            if (triggered) {
                suppressClickUntil = Date.now() + 260;
                if (dx < 0) {
                    onNext();
                    playSlide('next');
                } else {
                    onPrev();
                    playSlide('prev');
                }
            }
        };

        container.addEventListener('pointerup', finishSwipe);
        container.addEventListener('pointercancel', resetDrag);
    }

    window.addEventListener('beforeunload', () => { pageUnloading = true; });
    window.addEventListener('pagehide', () => { pageUnloading = true; });

    function generateToken() {
        return window.crypto?.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
    }

    function syncViewportHeight() {
        if (!activePopover || !activePopover.classList.contains('is-sheet')) return;
        const vv = window.visualViewport;
        if (!vv) {
            activePopover.style.removeProperty('--sgc-sheet-max-h');
            return;
        }
        const avail = Math.max(220, Math.floor(vv.height - 18));
        activePopover.style.setProperty('--sgc-sheet-max-h', `${avail}px`);
    }

    function bindViewportSync() {
        if (viewportSyncBound || !window.visualViewport) return;
        viewportSyncBound = true;
        window.visualViewport.addEventListener('resize', syncViewportHeight, { passive: true });
        window.visualViewport.addEventListener('scroll', syncViewportHeight, { passive: true });
    }

    function unbindViewportSync() {
        if (!viewportSyncBound || !window.visualViewport) return;
        viewportSyncBound = false;
        window.visualViewport.removeEventListener('resize', syncViewportHeight);
        window.visualViewport.removeEventListener('scroll', syncViewportHeight);
    }

    function getBackdrop(mountTarget = document.body) {
        let backdrop = document.getElementById('sgc-ui-backdrop');
        if (!backdrop) {
            backdrop = document.createElement('div');
            backdrop.id = 'sgc-ui-backdrop';
            backdrop.className = 'sgc-ui-backdrop';
            backdrop.hidden = true;
            backdrop.addEventListener('touchstart', (event) => {
                event.preventDefault();
                event.stopPropagation();
            }, { passive: false });
            backdrop.addEventListener('pointerdown', (event) => {
                event.preventDefault();
                event.stopPropagation();
                backdropDown = { x: event.clientX, y: event.clientY, id: event.pointerId };
            });
            backdrop.addEventListener('pointerup', (event) => {
                if (!backdropDown || backdropDown.id !== event.pointerId) return;
                event.preventDefault();
                event.stopPropagation();
                backdropDown = null;
                if (window.SgcKeyboard?.mobile?.visible) {
                    window.SgcKeyboard.handleBack?.();
                    installClickShield(350);
                    return;
                }
                closeActivePopover({ restoreFocus: false });
                installClickShield(400);
            });
            backdrop.addEventListener('pointercancel', () => {
                backdropDown = null;
            });
            backdrop.addEventListener('click', (event) => {
                event.preventDefault();
                event.stopPropagation();
                if (window.SgcKeyboard?.mobile?.visible) {
                    window.SgcKeyboard.handleBack?.();
                    installClickShield(350);
                    return;
                }
                if (activePopover) {
                    closeActivePopover({ restoreFocus: false });
                    installClickShield(350);
                }
            });
        }
        if (mountTarget && backdrop.parentElement !== mountTarget) {
            mountTarget.append(backdrop);
        }
        return backdrop;
    }

    function resolveFieldTitle(el, fallback) {
        const direct = el.dataset?.campoLabel?.trim()
            || el.getAttribute?.('aria-label')?.trim();
        if (direct) return direct;

        let labelEl = null;
        if (el.id) {
            const safeId = typeof CSS !== 'undefined' && CSS.escape ? CSS.escape(el.id) : el.id;
            labelEl = document.querySelector(`label[for="${safeId}"]`);
        }
        if (!labelEl) labelEl = el.closest?.('label');
        if (labelEl) {
            const clone = labelEl.cloneNode(true);
            clone.querySelectorAll?.('select, input, textarea, button, script, style, template, noscript, .sgc-ui-control, .sgc-select-wrap, .sgc-date-wrap, .sgc-native-control-hidden, i, svg').forEach((n) => n.remove());
            const text = clone.textContent.replace(/\s+/g, ' ').trim();
            if (text) return text;
        }

        const searchPlaceholder = el.dataset?.campoSearch?.trim();
        if (searchPlaceholder) return searchPlaceholder;
        return fallback;
    }

    function createSheetHeader(title, onClose) {
        const head = document.createElement('div');
        head.className = 'sgc-sheet-head';

        const handleWrap = document.createElement('div');
        handleWrap.className = 'sgc-sheet-handle-wrap';
        const handle = document.createElement('span');
        handle.className = 'sgc-sheet-handle';
        handle.setAttribute('aria-hidden', 'true');
        handleWrap.append(handle);

        const row = document.createElement('div');
        row.className = 'sgc-sheet-head-row';

        const titleEl = document.createElement('span');
        titleEl.className = 'sgc-sheet-title';
        titleEl.textContent = title;

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'sgc-sheet-close';
        closeBtn.setAttribute('data-back-close', '');
        closeBtn.setAttribute('aria-label', 'Fechar');
        closeBtn.innerHTML = '<i class="ph ph-x" aria-hidden="true"></i>';
        closeBtn.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            onClose();
        });

        row.append(titleEl, closeBtn);
        head.append(handleWrap, row);

        // Gesto swipe-down no cabeçalho do sheet mobile (com flick por velocidade e rubber-band)
        let startY = null;
        let lastY = 0;
        let lastTime = 0;
        let velocityY = 0;
        let currentDy = 0;
        let dragTarget = null;
        let pointerId = null;

        const clearBackdropStyle = () => {
            const backdrop = document.getElementById('sgc-ui-backdrop');
            if (backdrop) {
                backdrop.style.transition = '';
                backdrop.style.opacity = '';
            }
        };

        const resetDrag = () => {
            const el = dragTarget;
            if (el) {
                el.classList.remove('is-dragging');
                el.style.transition = 'transform .22s cubic-bezier(.22, 1, .36, 1)';
                el.style.transform = '';
                const backdrop = document.getElementById('sgc-ui-backdrop');
                if (backdrop) {
                    backdrop.style.transition = 'opacity .2s ease';
                    backdrop.style.opacity = '';
                }
                setTimeout(() => {
                    if (el.isConnected && el.style.transform === '') {
                        el.style.transition = '';
                    }
                    clearBackdropStyle();
                }, 230);
            }
            startY = null;
            currentDy = 0;
            velocityY = 0;
            dragTarget = null;
            pointerId = null;
        };

        head.addEventListener('pointerdown', (event) => {
            if (!mobileQuery.matches) return;
            if (event.target.closest('button')) return;
            const popover = head.closest('.sgc-ui-popover.is-sheet');
            if (!popover) return;
            startY = event.clientY;
            lastY = event.clientY;
            lastTime = performance.now();
            velocityY = 0;
            currentDy = 0;
            dragTarget = popover;
            pointerId = event.pointerId;
            popover.classList.add('is-dragging');
            popover.style.transition = 'none';
            const backdrop = document.getElementById('sgc-ui-backdrop');
            if (backdrop) backdrop.style.transition = 'none';
            try { head.setPointerCapture(event.pointerId); } catch (_) {}
        });

        head.addEventListener('pointermove', (event) => {
            if (startY === null || event.pointerId !== pointerId || !dragTarget) return;
            const now = performance.now();
            const dt = Math.max(8, now - lastTime);
            velocityY = (event.clientY - lastY) / dt;
            lastY = event.clientY;
            lastTime = now;

            const rawDy = event.clientY - startY;
            currentDy = rawDy;
            const gestures = sheetGestures();
            const offset = gestures.computeSheetDragOffset(rawDy);
            dragTarget.style.transform = `translateY(${offset}px)`;

            const backdrop = document.getElementById('sgc-ui-backdrop');
            if (backdrop) {
                const h = dragTarget.offsetHeight || window.innerHeight * 0.6;
                backdrop.style.opacity = String(gestures.computeBackdropFade(offset, h));
            }
        });

        const finishDrag = (event) => {
            if (startY === null || (event && event.pointerId !== pointerId)) return;
            const el = dragTarget;
            const height = el?.offsetHeight || window.innerHeight * 0.6;
            const shouldClose = sheetGestures().evaluateSheetDragDismiss({ deltaY: currentDy, velocityY, sheetHeight: height });
            if (pointerId !== null) {
                try { head.releasePointerCapture(pointerId); } catch (_) {}
            }
            if (shouldClose && el) {
                startY = null;
                currentDy = 0;
                velocityY = 0;
                dragTarget = null;
                pointerId = null;
                el.classList.remove('is-dragging');
                el.style.transition = 'transform .18s cubic-bezier(.4, 0, 1, 1)';
                el.style.transform = `translateY(${Math.max(height, 260)}px)`;
                const backdrop = document.getElementById('sgc-ui-backdrop');
                if (backdrop) {
                    backdrop.style.transition = 'opacity .18s ease';
                    backdrop.style.opacity = '0';
                }
                setTimeout(() => {
                    el.style.transition = '';
                    el.style.transform = '';
                    clearBackdropStyle();
                    onClose();
                }, 175);
            } else {
                resetDrag();
            }
        };

        head.addEventListener('pointerup', finishDrag);
        head.addEventListener('pointercancel', resetDrag);

        return head;
    }

    function positionPopover(popover, trigger) {
        if (mobileQuery.matches) {
            popover.classList.add('is-sheet');
            document.documentElement.classList.add('sgc-ui-popover-open');
            popover.style.top = '';
            popover.style.left = '';
            popover.style.width = '';
            popover.style.maxHeight = '';
            const backdrop = getBackdrop(popover.parentElement || document.body);
            backdrop.hidden = false;
            syncViewportHeight();
            bindViewportSync();
            return;
        }
        popover.classList.remove('is-sheet');
        popover.style.removeProperty('--sgc-sheet-max-h');
        document.documentElement.classList.remove('sgc-ui-popover-open');
        unbindViewportSync();
        getBackdrop(document.body).hidden = true;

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

    function releaseHistoryGuard(tokenToRelease) {
        if (!tokenToRelease) return;
        if (pageUnloading) return;
        if (history.state?.[HISTORY_KEY] !== tokenToRelease) return;
        ignoringGuardPop = true;
        try {
            history.back();
        } catch (_) {
            ignoringGuardPop = false;
        }
    }

    function closeActivePopover(options = {}) {
        const { fromPopstate = false, restoreFocus = false, skipHistoryBack = false } = options;
        if (!activePopover) {
            if (!fromPopstate && !skipHistoryBack && historyGuardToken) {
                const tokenToRelease = historyGuardToken;
                historyGuardToken = null;
                releaseHistoryGuard(tokenToRelease);
            }
            return;
        }
        const trigger = activeTrigger;
        const popover = activePopover;
        activePopover = null;
        activeTrigger = null;

        popover.style.removeProperty('--sgc-sheet-max-h');
        popover.style.transform = '';
        popover.style.transition = '';
        popover.remove();

        const backdrop = getBackdrop(document.body);
        backdrop.hidden = true;
        document.documentElement.classList.remove('sgc-ui-popover-open');
        unbindViewportSync();

        if (trigger) {
            trigger.setAttribute('aria-expanded', 'false');
            trigger.classList.remove('is-open');
        }

        if (!fromPopstate && !skipHistoryBack && historyGuardToken) {
            const tokenToRelease = historyGuardToken;
            historyGuardToken = null;
            releaseHistoryGuard(tokenToRelease);
        }

        if (restoreFocus && trigger && trigger.isConnected) {
            trigger.focus?.({ preventScroll: true });
        }
    }

    function openPopover(popover, trigger) {
        const wasSame = activeTrigger === trigger;
        if (wasSame) {
            closeActivePopover({ restoreFocus: false });
            return false;
        }
        if (activePopover) {
            closeActivePopover({ skipHistoryBack: true, restoreFocus: false });
        }

        popover.setAttribute('data-sgc-ui-popover', '1');
        if (mobileQuery.matches) {
            popover.classList.add('is-sheet');
        }
        const parentDialog = trigger.closest('dialog[open]');
        const mountTarget = parentDialog || document.body;
        getBackdrop(mountTarget);
        mountTarget.append(popover);

        activePopover = popover;
        activeTrigger = trigger;
        trigger.setAttribute('aria-expanded', 'true');
        trigger.classList.add('is-open');

        if (!isNativeCapacitor() && !historyGuardToken) {
            const token = generateToken();
            try {
                history.pushState({ ...(history.state || {}), [HISTORY_KEY]: token }, '');
                historyGuardToken = token;
            } catch (_) {
                historyGuardToken = null;
            }
        }

        positionPopover(popover, trigger);
        return true;
    }

    function commitControlValue(el, value, trigger) {
        const tokenToRelease = historyGuardToken;
        const hrefBefore = window.location.href;
        let navigatedOrSubmitted = false;

        const form = el.form || null;
        const onSubmit = () => { navigatedOrSubmitted = true; };
        let originalSubmitDescriptor = null;
        let hadOwnSubmit = false;

        if (form) {
            form.addEventListener('submit', onSubmit, { once: true });
            hadOwnSubmit = Object.prototype.hasOwnProperty.call(form, 'submit');
            originalSubmitDescriptor = hadOwnSubmit
                ? Object.getOwnPropertyDescriptor(form, 'submit')
                : null;
            const protoSubmit = typeof form.submit === 'function' ? form.submit : null;
            try {
                Object.defineProperty(form, 'submit', {
                    configurable: true,
                    writable: true,
                    value() {
                        navigatedOrSubmitted = true;
                        if (protoSubmit) return protoSubmit.apply(this, arguments);
                    },
                });
            } catch (_) {
                // fallback seguro caso o ambiente impeça redefinir form.submit
            }
        }

        closeActivePopover({ skipHistoryBack: true, restoreFocus: false });

        try {
            el.value = value;
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
            syncers.get(el)?.();
        } finally {
            if (form) {
                form.removeEventListener('submit', onSubmit);
                try {
                    if (hadOwnSubmit && originalSubmitDescriptor) {
                        Object.defineProperty(form, 'submit', originalSubmitDescriptor);
                    } else {
                        delete form.submit;
                    }
                } catch (_) {}
            }
        }

        if (window.location.href !== hrefBefore || pageUnloading) {
            navigatedOrSubmitted = true;
        }

        if (tokenToRelease) {
            historyGuardToken = null;
            if (!navigatedOrSubmitted) {
                releaseHistoryGuard(tokenToRelease);
            }
        }

        if (!navigatedOrSubmitted && trigger && trigger.isConnected) {
            trigger.focus?.({ preventScroll: true });
        }
    }

    window.addEventListener('popstate', (event) => {
        if (ignoringGuardPop) {
            ignoringGuardPop = false;
            return;
        }
        if (historyGuardToken && event.state?.[HISTORY_KEY] !== historyGuardToken) {
            historyGuardToken = null;
            if (activePopover) {
                closeActivePopover({ fromPopstate: true, restoreFocus: true });
            }
        }
    });

    document.addEventListener('pointerdown', (event) => {
        if (!activePopover) return;
        const backdrop = document.getElementById('sgc-ui-backdrop');
        if (backdrop && !backdrop.hidden) return;
        if (event.target?.closest?.('.sgc-kb-root')) return;
        if (activePopover.contains(event.target) || activeTrigger?.contains(event.target)) return;
        event.preventDefault();
        event.stopPropagation();
        closeActivePopover({ restoreFocus: false });
        installClickShield(350);
    }, true);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && activePopover) {
            event.preventDefault();
            event.stopPropagation();
            closeActivePopover({ restoreFocus: true });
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
        let yearRangeStart = viewYear - (viewYear % 12);
        let draftDateIso = selectedDate ? toIsoDate(selectedDate.getFullYear(), selectedDate.getMonth(), selectedDate.getDate()) : '';
        let draftHour = selectedTime ? selectedTime.h : today.getHours();
        let draftMinute = selectedTime ? selectedTime.m : today.getMinutes();
        let pickerMode = 'days';

        const fieldTitle = resolveFieldTitle(input, withTime ? 'Selecionar data e hora' : 'Selecionar data');
        const popover = document.createElement('div');
        popover.className = 'sgc-ui-popover sgc-popover-calendar';
        popover.setAttribute('role', 'dialog');
        popover.setAttribute('aria-modal', 'true');
        popover.setAttribute('aria-label', fieldTitle);

        const sheetHead = createSheetHeader(fieldTitle, () => closeActivePopover({ restoreFocus: true }));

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

        const yearPanel = document.createElement('div');
        yearPanel.className = 'sgc-cal-year-panel';
        yearPanel.hidden = true;

        body.append(weekRow, grid, monthPanel, yearPanel);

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

        popover.append(sheetHead, header, body);
        if (timeBar) popover.append(timeBar);
        popover.append(footer);

        function applyValue(val) {
            commitControlValue(input, val, trigger);
        }

        function renderDays() {
            pickerMode = 'days';
            weekRow.hidden = false;
            grid.hidden = false;
            monthPanel.hidden = true;
            yearPanel.hidden = true;
            titleBtn.innerHTML = `<span>${MONTH_NAMES[viewMonth]} de ${viewYear}</span><i class="ph ph-caret-down" aria-hidden="true"></i>`;
            titleBtn.setAttribute('aria-label', 'Escolher mês e ano');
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
                btn.dataset.iso = iso;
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
            yearPanel.hidden = true;
            titleBtn.innerHTML = `<span>${viewYear}</span><i class="ph ph-caret-down" aria-hidden="true"></i>`;
            titleBtn.setAttribute('aria-label', 'Escolher ano');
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

        function renderYears() {
            pickerMode = 'years';
            weekRow.hidden = true;
            grid.hidden = true;
            monthPanel.hidden = true;
            yearPanel.hidden = false;
            titleBtn.innerHTML = `<span>${yearRangeStart} – ${yearRangeStart + 11}</span><i class="ph ph-caret-up" aria-hidden="true"></i>`;
            titleBtn.setAttribute('aria-label', 'Voltar para dias');
            prevBtn.setAttribute('aria-label', '12 anos anteriores');
            nextBtn.setAttribute('aria-label', 'Próximos 12 anos');

            const frag = document.createDocumentFragment();
            for (let i = 0; i < 12; i++) {
                const yr = yearRangeStart + i;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'sgc-cal-month-btn sgc-cal-year-btn';
                if (yr === viewYear) btn.classList.add('is-selected');
                btn.textContent = String(yr);
                btn.addEventListener('click', () => {
                    viewYear = yr;
                    renderMonths();
                });
                frag.append(btn);
            }
            yearPanel.replaceChildren(frag);
        }

        function moveFocusByDays(offset) {
            const focusedEl = document.activeElement;
            const currentIso = focusedEl?.classList?.contains('sgc-cal-day')
                ? focusedEl.dataset.iso
                : (withTime ? draftDateIso : input.value) || todayIso;
            const parsed = parseIsoDate(currentIso) || new Date(viewYear, viewMonth, 1);
            const target = new Date(parsed.getFullYear(), parsed.getMonth(), parsed.getDate() + offset);
            const targetIso = toIsoDate(target.getFullYear(), target.getMonth(), target.getDate());
            if (target.getFullYear() !== viewYear || target.getMonth() !== viewMonth) {
                viewYear = target.getFullYear();
                viewMonth = target.getMonth();
                renderDays();
            }
            const nextEl = grid.querySelector(`.sgc-cal-day[data-iso="${targetIso}"]`);
            nextEl?.focus?.({ preventScroll: true });
        }

        grid.addEventListener('keydown', (event) => {
            if (pickerMode !== 'days') return;
            const deltas = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
            if (event.key in deltas) {
                event.preventDefault();
                moveFocusByDays(deltas[event.key]);
            } else if (event.key === 'PageUp') {
                event.preventDefault();
                const next = new Date(viewYear, viewMonth - 1, 1);
                viewYear = next.getFullYear();
                viewMonth = next.getMonth();
                renderDays();
                grid.querySelector('.sgc-cal-day:not(.is-outside):not(:disabled)')?.focus?.({ preventScroll: true });
            } else if (event.key === 'PageDown') {
                event.preventDefault();
                const next = new Date(viewYear, viewMonth + 1, 1);
                viewYear = next.getFullYear();
                viewMonth = next.getMonth();
                renderDays();
                grid.querySelector('.sgc-cal-day:not(.is-outside):not(:disabled)')?.focus?.({ preventScroll: true });
            }
        });

        const navigatePrev = () => {
            if (pickerMode === 'years') {
                yearRangeStart -= 12;
                renderYears();
            } else if (pickerMode === 'months') {
                viewYear -= 1;
                renderMonths();
            } else {
                const next = new Date(viewYear, viewMonth - 1, 1);
                viewYear = next.getFullYear();
                viewMonth = next.getMonth();
                renderDays();
            }
        };

        const navigateNext = () => {
            if (pickerMode === 'years') {
                yearRangeStart += 12;
                renderYears();
            } else if (pickerMode === 'months') {
                viewYear += 1;
                renderMonths();
            } else {
                const next = new Date(viewYear, viewMonth + 1, 1);
                viewYear = next.getFullYear();
                viewMonth = next.getMonth();
                renderDays();
            }
        };

        prevBtn.addEventListener('click', navigatePrev);
        nextBtn.addEventListener('click', navigateNext);

        bindCalendarSwipe(body, {
            getTarget: () => (pickerMode === 'years' ? yearPanel : pickerMode === 'months' ? monthPanel : grid),
            onPrev: navigatePrev,
            onNext: navigateNext,
        });

        titleBtn.addEventListener('click', () => {
            if (pickerMode === 'days') {
                renderMonths();
            } else if (pickerMode === 'months') {
                yearRangeStart = viewYear - (viewYear % 12);
                renderYears();
            } else {
                renderDays();
            }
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

        const fieldTitle = resolveFieldTitle(input, 'Selecionar mês');
        const popover = document.createElement('div');
        popover.className = 'sgc-ui-popover sgc-popover-calendar';
        popover.setAttribute('role', 'dialog');
        popover.setAttribute('aria-modal', 'true');
        popover.setAttribute('aria-label', fieldTitle);

        const sheetHead = createSheetHeader(fieldTitle, () => closeActivePopover({ restoreFocus: true }));
        const minMonth = (input.min || '').slice(0, 7);
        const maxMonth = (input.max || '').slice(0, 7);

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
        const currentMonthIso = toIsoMonth(today.getFullYear(), today.getMonth());
        thisMonthBtn.disabled = Boolean((minMonth && currentMonthIso < minMonth) || (maxMonth && currentMonthIso > maxMonth));
        const clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'sgc-cal-foot-btn';
        clearBtn.textContent = 'Limpar';
        clearBtn.hidden = input.required;
        footer.append(thisMonthBtn, clearBtn);

        popover.append(sheetHead, header, body, footer);

        const applyMonth = (val) => {
            commitControlValue(input, val, trigger);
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
                btn.disabled = Boolean((minMonth && iso < minMonth) || (maxMonth && iso > maxMonth));
                btn.textContent = label;
                btn.addEventListener('click', () => applyMonth(iso));
                frag.append(btn);
            });
            monthPanel.replaceChildren(frag);
        };

        const navigatePrevYear = () => { viewYear -= 1; render(); };
        const navigateNextYear = () => { viewYear += 1; render(); };
        prevBtn.addEventListener('click', navigatePrevYear);
        nextBtn.addEventListener('click', navigateNextYear);
        bindCalendarSwipe(body, {
            getTarget: () => monthPanel,
            onPrev: navigatePrevYear,
            onNext: navigateNextYear,
        });
        thisMonthBtn.addEventListener('click', () => applyMonth(currentMonthIso));
        clearBtn.addEventListener('click', () => applyMonth(''));

        render();
        if (openPopover(popover, trigger)) {
            positionPopover(popover, trigger);
            (popover.querySelector('.sgc-cal-month-btn.is-selected') || popover.querySelector('.sgc-cal-month-btn:not(:disabled)') || prevBtn)?.focus?.({ preventScroll: true });
        }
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

        const fieldTitle = resolveFieldTitle(select, 'Opções');
        const popover = document.createElement('div');
        popover.className = 'sgc-ui-popover sgc-popover-select';
        popover.setAttribute('role', 'dialog');
        popover.setAttribute('aria-modal', 'true');
        popover.setAttribute('aria-label', fieldTitle);

        const sheetHead = createSheetHeader(fieldTitle, () => closeActivePopover({ restoreFocus: true }));
        popover.append(sheetHead);

        const allOptions = [...select.options];
        const showSearch = select.hasAttribute('data-campo-search') || allOptions.length >= 7;

        let searchInput = null;
        let searchClearBtn = null;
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
            searchClearBtn = document.createElement('button');
            searchClearBtn.type = 'button';
            searchClearBtn.className = 'sgc-select-search-clear';
            searchClearBtn.setAttribute('aria-label', 'Limpar busca');
            searchClearBtn.innerHTML = '<i class="ph ph-x" aria-hidden="true"></i>';
            searchClearBtn.hidden = true;
            searchWrap.append(searchIcon, searchInput, searchClearBtn);
            popover.append(searchWrap);
        }

        const list = document.createElement('div');
        list.className = 'sgc-select-list';
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', fieldTitle);
        popover.append(list);

        const iconUrlCache = new Map();
        const resolveOptionIcon = (option) => {
            if (!option) return '';
            const direct = option.dataset?.iconUrl || '';
            if (direct) return direct;
            const productName = option.dataset?.productName || '';
            if (!productName) return '';
            if (iconUrlCache.has(productName)) return iconUrlCache.get(productName);
            const resolved = typeof window.campoProductImage === 'function'
                ? window.campoProductImage({ name: productName }, 26, true)
                : '';
            iconUrlCache.set(productName, resolved);
            return resolved;
        };

        let focusedIdx = -1;
        let visibleItems = [];
        let pendingEntries = [];
        let batchObserver = null;
        let sentinelBtn = null;
        const BATCH_SIZE = 40;

        function cleanupBatchObserver() {
            if (batchObserver) {
                batchObserver.disconnect();
                batchObserver = null;
            }
            if (sentinelBtn) {
                sentinelBtn.remove();
                sentinelBtn = null;
            }
        }

        function setFocused(idx) {
            visibleItems.forEach((btn, i) => btn.classList.toggle('is-focused', i === idx));
            focusedIdx = idx;
            if (idx >= 0 && visibleItems[idx]) {
                visibleItems[idx].scrollIntoView({ block: 'nearest' });
            }
        }

        function chooseOption(option) {
            if (!option || option.disabled) return;
            cleanupBatchObserver();
            commitControlValue(select, option.value, trigger);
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

            const iconUrl = resolveOptionIcon(option);
            if (iconUrl) {
                const img = document.createElement('img');
                img.className = 'sgc-select-option-icon';
                img.src = iconUrl;
                img.alt = '';
                img.width = 26;
                img.height = 26;
                img.loading = 'lazy';
                img.decoding = 'async';
                btn.append(img);
            }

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

        function appendNextBatch() {
            if (!pendingEntries.length) {
                cleanupBatchObserver();
                return;
            }
            const chunk = pendingEntries.splice(0, BATCH_SIZE);
            const frag = document.createDocumentFragment();
            chunk.forEach((entry) => {
                if (entry.type === 'group') {
                    const groupLabel = document.createElement('div');
                    groupLabel.className = 'sgc-select-group-label';
                    groupLabel.textContent = entry.label;
                    frag.append(groupLabel);
                } else {
                    const btn = buildOptionButton(entry.option);
                    frag.append(btn);
                    if (!entry.option.disabled) visibleItems.push(btn);
                }
            });

            if (sentinelBtn && sentinelBtn.parentElement === list) {
                list.insertBefore(frag, sentinelBtn);
            } else {
                list.append(frag);
            }

            if (pendingEntries.length > 0) {
                if (!sentinelBtn) {
                    sentinelBtn = document.createElement('button');
                    sentinelBtn.type = 'button';
                    sentinelBtn.className = 'sgc-select-more-btn';
                    sentinelBtn.addEventListener('click', (event) => {
                        event.preventDefault();
                        appendNextBatch();
                    });
                    list.append(sentinelBtn);
                }
                sentinelBtn.textContent = `Carregar mais (${pendingEntries.length} restantes)`;
                if (!batchObserver && typeof IntersectionObserver !== 'undefined') {
                    batchObserver = new IntersectionObserver((entries) => {
                        if (entries.some((e) => e.isIntersecting)) {
                            appendNextBatch();
                        }
                    }, { root: list, rootMargin: '120px' });
                    batchObserver.observe(sentinelBtn);
                }
            } else {
                cleanupBatchObserver();
            }
        }

        function renderOptions(term = '') {
            cleanupBatchObserver();
            const query = normalize(term).trim();
            const words = query ? query.split(/\s+/) : [];
            visibleItems = [];
            pendingEntries = [];

            [...select.children].forEach((child) => {
                if (child.tagName === 'OPTGROUP') {
                    const groupOpts = [];
                    [...child.children].forEach((opt) => {
                        if (opt.tagName !== 'OPTION' || opt.hidden) return;
                        const text = opt.textContent.trim();
                        if (words.length && !words.every((w) => normalize(text).includes(w))) return;
                        groupOpts.push({ type: 'option', option: opt });
                    });
                    if (groupOpts.length) {
                        pendingEntries.push({ type: 'group', label: child.label }, ...groupOpts);
                    }
                } else if (child.tagName === 'OPTION' && !child.hidden) {
                    const text = child.textContent.trim();
                    if (words.length && !words.every((w) => normalize(text).includes(w))) return;
                    pendingEntries.push({ type: 'option', option: child });
                }
            });

            list.replaceChildren();
            if (!pendingEntries.length) {
                const empty = document.createElement('div');
                empty.className = 'sgc-select-empty';
                empty.textContent = 'Nenhum resultado encontrado.';
                list.append(empty);
                setFocused(-1);
                return;
            }

            appendNextBatch();
            const selectedIdx = visibleItems.findIndex((b) => b.classList.contains('is-selected'));
            setFocused(selectedIdx >= 0 ? selectedIdx : -1);
        }

        if (searchInput) {
            const syncSearchClear = () => {
                const hasText = searchInput.value.length > 0;
                if (searchClearBtn) searchClearBtn.hidden = !hasText;
                searchInput.classList.toggle('has-clear', hasText);
            };
            searchInput.addEventListener('input', () => {
                syncSearchClear();
                renderOptions(searchInput.value);
            });
            searchClearBtn?.addEventListener('click', (event) => {
                event.preventDefault();
                searchInput.value = '';
                syncSearchClear();
                renderOptions('');
                searchInput.focus({ preventScroll: true });
            });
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
        if (select.multiple || select.hasAttribute('data-native-select') || select.hasAttribute('data-custom-select')) return;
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
        const valueIcon = document.createElement('img');
        valueIcon.className = 'sgc-select-trigger-icon';
        valueIcon.alt = '';
        valueIcon.width = 22;
        valueIcon.height = 22;
        valueIcon.decoding = 'async';
        valueIcon.hidden = true;
        const caret = document.createElement('i');
        caret.className = 'ph ph-caret-down sgc-select-caret sgc-ui-trailing-icon';
        caret.setAttribute('aria-hidden', 'true');

        trigger.append(valueIcon, valueSpan, caret);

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
            const iconUrl = option?.dataset?.iconUrl
                || (option?.dataset?.productName && typeof window.campoProductImage === 'function'
                    ? window.campoProductImage({ name: option.dataset.productName }, 22, true)
                    : '');
            if (iconUrl && option?.value !== '') {
                valueIcon.src = iconUrl;
                valueIcon.hidden = false;
            } else {
                valueIcon.removeAttribute('src');
                valueIcon.hidden = true;
            }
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
        trigger.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                openSelectPopover(select, trigger);
            }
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
        close: (opts) => closeActivePopover(opts),
        handleBack: () => {
            if (!activePopover || !activePopover.isConnected) {
                activePopover = null;
                activeTrigger = null;
                return false;
            }
            closeActivePopover({ restoreFocus: true });
            return true;
        },
        isOpen: () => Boolean(activePopover && activePopover.isConnected),
        sync: (el) => syncers.get(el)?.(),
    });

    function start() {
        try {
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
        } catch (error) {
            console.error('SGC CustomControls init failed', error);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
})();
