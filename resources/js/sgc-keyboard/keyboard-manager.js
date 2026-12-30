/**
 * SGC Keyboard — KeyboardManager
 * Orquestrador central (único núcleo para Mobile e Desktop).
 * Integra DeviceManager, ContextManager, SuggestionEngine, AutocompleteEngine,
 * InputAdapter, ShortcutManager, StorageManager, MobileKeyboard e DesktopUI.
 */
import { StorageManager } from './storage-manager.js';
import { DeviceManager } from './device-manager.js';
import { ContextManager } from './context-manager.js';
import { SuggestionEngine } from './suggestion-engine.js';
import { applySuggestion } from './autocomplete-engine.js';
import { InputAdapter } from './input-adapter.js';
import { ShortcutManager } from './shortcut-manager.js';
import { FeedbackEngine } from './feedback-engine.js';
import { MobileKeyboard } from './layouts/mobile-keyboard.js';
import { DesktopUI } from './layouts/desktop-ui.js';

export function shouldCloseKeyboardOnNavigate(event, currentHref = '', activeElConnected = true) {
    if (!event || !event.destination?.url) {
        return !activeElConnected;
    }
    try {
        const curr = new URL(String(currentHref || 'http://localhost/'));
        const dest = new URL(String(event.destination.url), curr.href);
        if (event.navigationType === 'replace' && dest.origin === curr.origin && dest.pathname === curr.pathname) {
            return false;
        }
        if (event.hashChange && activeElConnected) {
            return false;
        }
    } catch {
        if (activeElConnected) return false;
    }
    return true;
}

export class KeyboardManager {
    constructor(config = {}) {
        this.config = config;
        this.storage = new StorageManager({
            tenantSlug: config.tenantSlug || 'global',
            userKey: config.userKey || 'guest',
        });
        this.device = new DeviceManager({ storage: this.storage });
        this.contextManager = new ContextManager({ routeName: config.routeName || '' });
        this.suggestions = new SuggestionEngine({
            storage: this.storage,
            suggestionsUrl: config.suggestionsUrl || null,
        });
        this.adapter = new InputAdapter();
        this.feedback = new FeedbackEngine({ storage: this.storage });

        this.activeContext = null;
        this.lastValidContext = null;
        this.prefsDialog = null;
        this.returnPill = null;
        this.returnPillDismissed = false;
        this._interactiveTapUntil = 0;
        this._outsideTap = null;
        this._armRaf = null;
        this._baselineViewportHeight = typeof window !== 'undefined' ? (window.visualViewport?.height || window.innerHeight || 0) : 0;
        this._imeRecoveryAttempted = new WeakSet();
        this._closeWatcher = null;
        this._suppressGhostClickUntil = 0;
        this._lastKeyboardInteractAt = 0;
        this._suggestRefreshQueued = false;

        const callbacks = {
            storage: this.storage,
            getContext: () => this.activeContext || this.lastValidContext,
            onApplySuggestion: (item) => this._applySuggestion(item),
            onDismissSuggestion: (item) => this._dismissSuggestion(item),
            onPinSuggestion: (item) => this._pinSuggestion(item),
        };

        this.mobile = new MobileKeyboard({
            ...callbacks,
            feedback: this.feedback,
            onInsertText: (txt) => {
                if (!this.activeContext) return;
                const opts = this.mobile.mode === 'numeric' || this.activeContext.isNumeric
                    ? { maxDecimals: this.activeContext.decimals, allowNegative: this.activeContext.allowNegative }
                    : undefined;
                this.adapter.insertText(this.activeContext.element, txt, opts);
                this._keepActiveInputInView('typing');
                this._scheduleSuggestionsRefresh();
            },
            onToggleSign: () => {
                if (!this.activeContext || !this.activeContext.allowNegative) return;
                this.adapter.toggleSign(this.activeContext.element);
                this._keepActiveInputInView('typing');
                this._scheduleSuggestionsRefresh();
            },
            onBackspace: () => {
                if (!this.activeContext) return;
                this.adapter.backspace(this.activeContext.element);
                this._keepActiveInputInView('typing');
                this._scheduleSuggestionsRefresh();
            },
            onMoveCursor: (delta) => {
                if (!this.activeContext) return;
                this.adapter.moveCursor(this.activeContext.element, delta);
                this._keepActiveInputInView('typing');
                this._scheduleSuggestionsRefresh();
            },
            onSetValue: (val, opts) => {
                const target = this.activeContext || this.lastValidContext;
                if (!target) return;
                this.adapter.setValue(target.element, val, opts);
                this._keepActiveInputInView('typing');
                this._scheduleSuggestionsRefresh();
            },
            onClear: () => {
                if (!this.activeContext) return;
                this.adapter.setValue(this.activeContext.element, '', { dispatchChange: true });
                this._keepActiveInputInView('typing');
                this._scheduleSuggestionsRefresh();
            },
            onEnter: () => this._handleEnter(),
            onUseNative: () => this._switchToNativeTemporarily(),
            onClose: (blur = false, opts = {}) => this._closeMobile(blur, { suppressGhostClick: true, ...opts }),
            onHeightChange: () => this._syncKeyboardViewportState(),
        });

        this.desktop = new DesktopUI({
            ...callbacks,
            onInsertCalcValue: (formatted) => {
                const target = this.lastValidContext || this.activeContext;
                if (!target || !target.element?.isConnected) return;
                this.adapter.setValue(target.element, formatted, { dispatchChange: true });
                target.element.focus?.({ preventScroll: true });
                this.desktop.closeCalc();
            },
        });

        this.shortcuts = new ShortcutManager({
            onToggleCalc: () => {
                if (this.device.getEffectiveMode() === 'off') return;
                if (this.device.shouldUseVirtualKeyboard()) {
                    const ctx = this.activeContext || this.lastValidContext;
                    if (!ctx?.isNumeric) return;
                    if (this.mobile.visible) this.mobile.setMode(this.mobile.mode === 'calc' ? 'numeric' : 'calc');
                    else this.desktop.toggleCalc();
                } else {
                    this.desktop.toggleCalc();
                }
            },
            isCalcActive: () => this.desktop.isCalcActive(),
            onCalcKey: (key) => this.desktop.handleCalcKey(key),
        });

        this._buildReturnPill();
        this._isolateKeyboardSurface(this.mobile.root);
        this._isolateKeyboardSurface(this.mobile.keyPopup);
        this._isolateKeyboardSurface(this.mobile.accentPopup);
        this._isolateKeyboardSurface(this.desktop.suggestEl);
        this._isolateKeyboardSurface(this.desktop.calcWin);
        this._isolateKeyboardSurface(this.desktop.calcFab);
        this._isolateKeyboardSurface(this.returnPill);
        this._bindGlobalEvents();
        if (typeof ResizeObserver !== 'undefined') {
            this._kbResizeObserver = new ResizeObserver(() => this._syncKeyboardViewportState());
            this._kbResizeObserver.observe(this.mobile.root);
        }
        this._syncInputArming();
        this._syncMenuLabel();
    }

    _isolateKeyboardSurface(el) {
        if (!el || typeof el.addEventListener !== 'function') return;
        const markInteract = new Set(['pointerdown', 'touchstart', 'mousedown']);
        const events = ['pointerdown', 'pointerup', 'mousedown', 'mouseup', 'touchstart', 'touchend', 'click'];
        events.forEach((type) => {
            el.addEventListener(type, (event) => {
                if (markInteract.has(type)) {
                    this._lastKeyboardInteractAt = Date.now();
                }
                event.stopPropagation();
            });
        });
    }

    _syncKeyboardViewportState() {
        if (typeof document === 'undefined' || !document.documentElement) return;
        if (this.mobile.visible) {
            const h = Math.ceil(this.mobile.root.getBoundingClientRect?.().height || this.mobile.getHeight() || 0);
            document.documentElement.style.setProperty('--sgc-kb-height', `${h}px`);
            document.documentElement.classList.add('sgc-kb-open');
        } else {
            document.documentElement.classList.remove('sgc-kb-open');
            document.documentElement.style.setProperty('--sgc-kb-height', '0px');
        }
    }

    _syncInputArming() {
        if (this.device.shouldUseVirtualKeyboard()) {
            this.adapter.armTree(document.body, (el) => this.contextManager.isSupported(el));
        } else {
            this.adapter.disarmAll();
        }
    }

    _scheduleInputArming() {
        if (this._armRaf || !this.device.shouldUseVirtualKeyboard()) return;
        this._armRaf = requestAnimationFrame(() => {
            this._armRaf = null;
            this._syncInputArming();
        });
    }

    _isInteractiveOutsideTarget(target) {
        if (!target || typeof target.closest !== 'function') return false;
        if (target.closest('.sgc-kb-root')) return false;
        return Boolean(target.closest(
            'a[href], button, [role="button"], [role="option"], [role="menuitem"], [role="tab"], label, select, summary, .modal-item, [onclick], [data-action], [tabindex]:not([tabindex="-1"])'
        ));
    }

    _extractEventPoint(event) {
        const touch = event?.touches?.[0] || event?.changedTouches?.[0];
        if (touch) {
            return { x: Number(touch.clientX || 0), y: Number(touch.clientY || 0) };
        }
        return { x: Number(event?.clientX || 0), y: Number(event?.clientY || 0) };
    }

    _startOutsideTap(event) {
        const { x, y } = this._extractEventPoint(event);
        this._outsideTap = {
            x,
            y,
            time: Date.now(),
            pointerId: event?.pointerId ?? null,
            moved: false,
        };
    }

    _trackOutsideMove(event) {
        const tap = this._outsideTap;
        if (!tap || tap.moved) return;
        if (tap.pointerId !== null && event?.pointerId !== undefined && event.pointerId !== tap.pointerId) return;
        const { x, y } = this._extractEventPoint(event);
        if (Math.hypot(x - tap.x, y - tap.y) > 10) {
            tap.moved = true;
        }
    }

    _finishOutsideTap(event) {
        const tap = this._outsideTap;
        if (!tap) return false;
        if (tap.pointerId !== null && event?.pointerId !== undefined && event.pointerId !== tap.pointerId) return false;
        this._outsideTap = null;
        if (tap.moved || !this.mobile.visible) return false;

        const { x, y } = this._extractEventPoint(event);
        if (Math.hypot(x - tap.x, y - tap.y) > 10) return false;
        if (Date.now() - tap.time > 550) return false;

        const target = event?.target;
        if (target?.closest?.('.sgc-kb-root')) return false;
        if (this.contextManager.isSupported(target)) return false;
        if (this._isInteractiveOutsideTarget(target)) return false;

        const isOverlayBackdrop = typeof target?.matches === 'function' && target.matches(
            'dialog[open], .campo-overlay, .modal-overlay, .pr-overlay, .pam-modal, #dm-overlay, #em-overlay, #delivery-notes-overlay, #dqa-overlay, .dr-modal, .dist-summary-overlay, .sgc-ui-backdrop, [data-sgc-kb-overlay="1"]'
        );
        this._closeMobile(true, { suppressGhostClick: isOverlayBackdrop });
        return true;
    }

    _attachCloseWatcher() {
        if (this._closeWatcher) return;
        if (typeof window === 'undefined' || typeof window.CloseWatcher !== 'function') return;
        try {
            const watcher = new window.CloseWatcher();
            this._closeWatcher = watcher;
            watcher.addEventListener('close', () => this._onCloseWatcherClose(watcher));
        } catch {}
    }

    _onCloseWatcherClose(watcher) {
        if (this._closeWatcher === watcher) {
            this._closeWatcher = null;
        }
        if (!this.mobile.visible) return;
        if (this.mobile.closeTransientUi?.()) {
            this._attachCloseWatcher();
            return;
        }
        this._closeMobile(true);
    }

    _destroyCloseWatcher() {
        const watcher = this._closeWatcher;
        this._closeWatcher = null;
        if (watcher && typeof watcher.destroy === 'function') {
            try {
                watcher.destroy();
            } catch {}
        }
    }

    _keepActiveInputInView(reason = 'typing') {
        if (!this.mobile?.visible || !this.activeContext?.element?.isConnected) return;
        const now = Date.now();
        if (reason === 'typing' && now - (this._lastScrollEnsureAt || 0) < 140) return;
        this._lastScrollEnsureAt = now;
        this.adapter.ensureVisible(this.activeContext.element, this.mobile.getHeight(), {
            reason,
            offsetBelowHeader: 80,
        });
    }

    _openMobile(ctx) {
        this._hideReturnPill();
        this.adapter.armElement(ctx.element);
        this.adapter.setActiveField(ctx.element);
        this.adapter.hideVirtualKeyboardApi();
        this.desktop.hideSuggestions();
        this.desktop.hideCalcFab();
        this.mobile.open(ctx);
        this._attachCloseWatcher();
        this._syncKeyboardViewportState();
        this._keepActiveInputInView('open');
        this._refreshSuggestions();
    }

    _buildReturnPill() {
        this.returnPill = document.createElement('div');
        this.returnPill.className = 'sgc-kb-root sgc-kb-return-pill';
        this.returnPill.hidden = true;
        this.returnPill.setAttribute('role', 'region');
        this.returnPill.setAttribute('aria-label', 'Voltar ao teclado SGC');
        this.returnPill.innerHTML = `
            <button type="button" class="sgc-kb-return-btn" data-return-sgc>
                <i class="ph-fill ph-keyboard" aria-hidden="true"></i>
                <span>Teclado SGC</span>
            </button>
            <button type="button" class="sgc-kb-return-close" data-return-dismiss aria-label="Ocultar aviso">×</button>
        `;

        this.returnPill.querySelectorAll('button').forEach((btn) => {
            btn.addEventListener('pointerdown', (e) => e.preventDefault());
        });
        this.returnPill.querySelector('[data-return-sgc]').addEventListener('click', () => {
            this.feedback.trigger('fn');
            this._switchBackToSgcKeyboard();
        });
        this.returnPill.querySelector('[data-return-dismiss]').addEventListener('click', () => {
            this.returnPillDismissed = true;
            this._hideReturnPill();
        });

        document.body.append(this.returnPill);
    }

    _shouldOfferReturnPill() {
        const mode = this.storage.getPrefs().mode;
        if (mode !== 'native') return false;
        return Boolean((this.device.hasTouch && this.device.isSmallViewport) || this.device.isAndroidApp);
    }

    _positionReturnPill() {
        if (!this.returnPill || this.returnPill.hidden) return;
        const vv = window.visualViewport;
        if (vv) {
            const bottomOffset = Math.max(8, Math.round(window.innerHeight - (vv.height + vv.offsetTop) + 8));
            this.returnPill.style.bottom = `${bottomOffset}px`;
        } else {
            this.returnPill.style.bottom = 'calc(12px + env(safe-area-inset-bottom, 0px))';
        }
    }

    _showReturnPill() {
        if (!this.returnPill || this.returnPillDismissed) return;
        const hostDialog = this.activeContext?.element?.closest?.('dialog[open]:not(.sgc-kb-prefs-dialog)')
            || [...document.querySelectorAll('dialog[open]:not(.sgc-kb-prefs-dialog)')].at(-1)
            || document.body;
        if (this.returnPill.parentElement !== hostDialog) {
            hostDialog.append(this.returnPill);
        }
        this.returnPill.hidden = false;
        this._positionReturnPill();
    }

    _hideReturnPill() {
        if (!this.returnPill) return;
        this.returnPill.hidden = true;
        if (this.returnPill.parentElement !== document.body) {
            document.body.append(this.returnPill);
        }
    }

    _switchBackToSgcKeyboard() {
        const ctx = this.activeContext || this.lastValidContext;
        this.returnPillDismissed = false;
        this._hideReturnPill();
        this.storage.updatePrefs({ mode: 'auto' });
        this.device.resetPhysicalKeyboardDetection();
        this._syncMenuLabel();

        if (ctx?.element?.isConnected) {
            this.activeContext = ctx;
            this.adapter.armTree(document.body, (el) => this.contextManager.isSupported(el));
            this.adapter.armElement(ctx.element);
            this.adapter.hideVirtualKeyboardApi();
            const wasFocused = document.activeElement === ctx.element;
            if (wasFocused && typeof ctx.element.blur === 'function') {
                ctx.element.blur();
                setTimeout(() => {
                    if (!ctx.element.isConnected) return;
                    this.activeContext = ctx;
                    ctx.element.focus?.({ preventScroll: true });
                    this._openMobile(ctx);
                }, 40);
                return;
            }
            ctx.element.focus?.({ preventScroll: true });
            this._openMobile(ctx);
        }
    }

    _bindGlobalEvents() {
        const preArmTarget = (e) => {
            if (!this.device.shouldUseVirtualKeyboard()) return;
            const target = e.target;
            if (target?.closest?.('.sgc-kb-root')) return;

            if (this.contextManager.isSupported(target)) {
                this.adapter.armElement(target);
                return;
            }
            const submitter = target.closest?.('button[type="submit"], button:not([type]), input[type="submit"]');
            if (submitter && !submitter.closest?.('.sgc-kb-root')) {
                const form = submitter.form || submitter.closest?.('form');
                if (form) {
                    this.adapter.disarmTree(form);
                }
            }

            if (this.mobile.visible) {
                if (this._isInteractiveOutsideTarget(target)) {
                    // Preserva layout durante o toque para que o click/link/botão navegue no 1º toque
                    this._interactiveTapUntil = Date.now() + 380;
                    this._outsideTap = null;
                } else {
                    // Não fecha imediatamente: aguarda soltar sem deslize/scroll
                    this._startOutsideTap(e);
                }
            }
        };
        document.addEventListener('pointerdown', preArmTarget, true);
        document.addEventListener('touchstart', preArmTarget, { capture: true, passive: true });
        document.addEventListener('pointermove', (e) => this._trackOutsideMove(e), { capture: true, passive: true });
        document.addEventListener('touchmove', (e) => this._trackOutsideMove(e), { capture: true, passive: true });
        document.addEventListener('pointerup', (e) => this._finishOutsideTap(e), true);
        document.addEventListener('touchend', (e) => this._finishOutsideTap(e), true);
        document.addEventListener('pointercancel', () => { this._outsideTap = null; }, true);
        document.addEventListener('touchcancel', () => { this._outsideTap = null; }, true);

        document.addEventListener('focusin', (e) => this._onFocusIn(e), true);
        document.addEventListener('focusout', (e) => this._onFocusOut(e), true);
        document.addEventListener('input', (e) => this._onInput(e), true);
        document.addEventListener('keydown', (e) => this._onKeyDown(e), true);
        document.addEventListener('scroll', () => {
            if (this._outsideTap) this._outsideTap.moved = true;
            this.desktop.reposition();
        }, { passive: true, capture: true });
        window.addEventListener('resize', () => {
            this.desktop.reposition();
            this._positionReturnPill();
            if (!this.mobile.visible) {
                this._baselineViewportHeight = window.visualViewport?.height || window.innerHeight || 0;
            }
        }, { passive: true });
        if (window.visualViewport) {
            const onViewportChange = () => {
                this._positionReturnPill();
                const vv = window.visualViewport;
                if (!vv) return;
                if (!this.mobile.visible) {
                    this._baselineViewportHeight = Math.max(this._baselineViewportHeight, vv.height, window.innerHeight || 0);
                    return;
                }
                const delta = this._baselineViewportHeight - vv.height;
                if (delta > 150 && this.device.shouldUseVirtualKeyboard()) {
                    this.adapter.hideVirtualKeyboardApi();
                    const activeEl = this.activeContext?.element;
                    if (activeEl?.isConnected) {
                        this.adapter.armElement(activeEl);
                        if (!this._imeRecoveryAttempted.has(activeEl)) {
                            this._imeRecoveryAttempted.add(activeEl);
                            setTimeout(() => {
                                if (!this.mobile.visible || !activeEl.isConnected) return;
                                activeEl.blur?.();
                                setTimeout(() => {
                                    if (!this.mobile.visible || !activeEl.isConnected) return;
                                    this.adapter.armElement(activeEl);
                                    this.adapter.hideVirtualKeyboardApi();
                                    activeEl.focus?.({ preventScroll: true });
                                }, 50);
                            }, 0);
                        }
                    }
                }
            };
            window.visualViewport.addEventListener('resize', onViewportChange, { passive: true });
            window.visualViewport.addEventListener('scroll', onViewportChange, { passive: true });
        }
        document.addEventListener('click', (e) => {
            if (this._suppressGhostClickUntil && Date.now() < this._suppressGhostClickUntil) {
                if (!e.target?.closest?.('.sgc-kb-root')) {
                    this._suppressGhostClickUntil = 0;
                    e.preventDefault();
                    e.stopImmediatePropagation?.();
                    e.stopPropagation();
                    return;
                }
            }
            if (e.target.closest?.('[data-sgc-keyboard-prefs-toggle]')) {
                e.preventDefault();
                this.openPreferences();
                return;
            }
            const submitter = e.target.closest?.('button[type="submit"], button:not([type]), input[type="submit"]');
            if (submitter && !submitter.closest?.('.sgc-kb-root') && this.device.shouldUseVirtualKeyboard()) {
                const form = submitter.form || submitter.closest?.('form');
                if (form) {
                    this.adapter.disarmTree(form);
                    setTimeout(() => this._syncInputArming(), 250);
                }
            }
            if (!e.target.closest?.('.sgc-kb-root') && !e.target.matches?.('input, textarea')) {
                this.desktop.hideSuggestions();
            }
            if (
                this.device.shouldUseVirtualKeyboard()
                && !this.mobile.visible
                && !e.target.closest?.('.sgc-kb-root')
                && this.contextManager.isSupported(e.target)
                && document.activeElement === e.target
            ) {
                const ctx = this.contextManager.analyze(e.target);
                if (ctx) {
                    this.activeContext = ctx;
                    this.lastValidContext = ctx;
                    this._openMobile(ctx);
                }
            }
        }, true);

        window.addEventListener('pagehide', () => this._destroyCloseWatcher());
        if (typeof window !== 'undefined' && window.navigation && typeof window.navigation.addEventListener === 'function') {
            window.navigation.addEventListener('navigate', (event) => {
                if (this.mobile.visible && shouldCloseKeyboardOnNavigate(event, window.location.href, Boolean(this.activeContext?.element?.isConnected))) {
                    this._closeMobile(false);
                }
            });
        }

        // Limpa referências se o campo ativo for removido (com tolerância curta para re-render) e mantém novos inputs armados no mobile
        this._domObserver = new MutationObserver((mutations) => {
            if (this.activeContext && !this.activeContext.element.isConnected) {
                const prevEl = this.activeContext.element;
                const prevCtx = this.activeContext;
                const prevId = prevEl.id || '';
                const prevName = prevEl.getAttribute?.('name') || '';
                if (!this._disconnectCheckTimer) {
                    this._disconnectCheckTimer = setTimeout(() => {
                        this._disconnectCheckTimer = null;
                        if (this.activeContext !== prevCtx || prevCtx.element?.isConnected) return;
                        const activeNow = document.activeElement;
                        if (activeNow && this.contextManager.isSupported(activeNow)) {
                            const nextCtx = this.contextManager.analyze(activeNow);
                            if (nextCtx) {
                                this.activeContext = nextCtx;
                                this.lastValidContext = nextCtx;
                                return;
                            }
                        }
                        const replacement = (prevId && document.getElementById(prevId))
                            || (prevName && document.querySelector(`input[name="${prevName.replace(/"/g, '\\"')}"], textarea[name="${prevName.replace(/"/g, '\\"')}"]`));
                        if (replacement && this.contextManager.isSupported(replacement)) {
                            const nextCtx = this.contextManager.analyze(replacement);
                            if (nextCtx) {
                                this.activeContext = nextCtx;
                                this.lastValidContext = nextCtx;
                                this.adapter.armElement(replacement);
                                this.adapter.setActiveField(replacement);
                                return;
                            }
                        }
                        this._closeMobile(false);
                        this.desktop.hideSuggestions();
                        this.desktop.hideCalcFab();
                        this.activeContext = null;
                    }, 45);
                }
            }
            if (this.device.shouldUseVirtualKeyboard() && mutations.some((m) => m.addedNodes?.length)) {
                this._scheduleInputArming();
            }
        });
        this._domObserver.observe(document.body, { childList: true, subtree: true });

        // Re-sincroniza em navegações Livewire SPA se presente
        document.addEventListener('livewire:navigated', () => {
            this._closeMobile(false);
            this.desktop.hideSuggestions();
            this._syncInputArming();
        });

        this.device.onChange((mode) => {
            if (mode !== 'mobile' && this.mobile.visible) {
                this._closeMobile(false);
            }
            this._syncInputArming();
            this._syncMenuLabel();
        });
    }

    _onFocusIn(event) {
        const el = event.target;
        const ctx = this.contextManager.analyze(el);
        if (!ctx) return;

        this.activeContext = ctx;
        this.lastValidContext = ctx;

        const mode = this.device.getEffectiveMode();
        if (mode === 'off') return;

        if (mode === 'mobile') {
            this._imeRecoveryAttempted.delete(el);
            if (ctx.isNumeric && typeof el.setSelectionRange === 'function') {
                try {
                    const len = this.adapter.getValue(el).length;
                    el.setSelectionRange(len, len);
                } catch {}
            }
            this._openMobile(ctx);
            return;
        }

        // Em modo nativo no celular, exibe pílula flutuante para voltar ao teclado SGC em 1 toque
        this.returnPillDismissed = false;
        if (this._shouldOfferReturnPill()) {
            this._showReturnPill();
        } else {
            this._hideReturnPill();
        }

        // Desktop / teclado físico
        this.adapter.restoreNativeIme(el);
        this.desktop.showCalcFabFor(el, ctx.isNumeric);
        if (this.device.shouldShowDesktopSuggestions() && !ctx.isNumeric && !ctx.sensitive) {
            this._refreshSuggestions();
        } else {
            this.desktop.hideSuggestions();
        }
    }

    _onFocusOut(event) {
        const el = event.target;
        if (!this.activeContext || el !== this.activeContext.element) return;

        // Aprende localmente apenas termos não-sensíveis ao sair do campo
        if (!this.activeContext.sensitive && !this.activeContext.isNumeric) {
            const val = this.adapter.getValue(el).trim();
            if (val.length >= 2 && val.length <= 60) {
                this.storage.learn(val, this.activeContext.entityContext, { sensitive: false });
            }
        }

        const delay = Date.now() < this._interactiveTapUntil ? 260 : 120;
        setTimeout(() => {
            const nowFocused = document.activeElement;
            if (nowFocused && nowFocused.closest?.('.sgc-kb-root')) return;
            if (this.activeContext && nowFocused === this.activeContext.element) return;
            if (nowFocused && this.contextManager.isSupported(nowFocused)) return;
            if (this.mobile.visible && Date.now() - this._lastKeyboardInteractAt < 450 && el?.isConnected) {
                if (!nowFocused || !nowFocused.closest?.('.sgc-kb-root')) {
                    el.focus?.({ preventScroll: true });
                }
                return;
            }
            if (!this.device.shouldUseVirtualKeyboard()) {
                this.adapter.restoreNativeIme(el);
            }
            this.suggestions.cancelPending();
            this.desktop.hideSuggestions();
            this._hideReturnPill();
            if (this.mobile.visible) {
                this._closeMobile(false);
            }
        }, delay);
    }

    _onInput(event) {
        if (!this.activeContext || event.target !== this.activeContext.element) return;
        this._scheduleSuggestionsRefresh();
    }

    _scheduleSuggestionsRefresh() {
        if (this._suggestRefreshQueued) return;
        this._suggestRefreshQueued = true;
        const flush = () => {
            this._suggestRefreshQueued = false;
            this._refreshSuggestions();
        };
        if (typeof queueMicrotask === 'function') queueMicrotask(flush);
        else Promise.resolve().then(flush);
    }

    _onKeyDown(event) {
        // Detecta teclado físico / Bluetooth externo fora da UI do SGC Keyboard
        if (!event.target.closest?.('.sgc-kb-root')) {
            this.device.recordPhysicalKey(event);
        }

        if (event.key === 'Escape' && this.mobile.visible) {
            if (this.handleBack()) {
                event.preventDefault();
                event.stopPropagation();
            }
            return;
        }

        if (this.device.getEffectiveMode() === 'desktop' && this.desktop.suggestOpen) {
            this.desktop.handleSuggestionKey(event);
        }
    }

    _refreshSuggestions() {
        const ctx = this.activeContext;
        if (!ctx || ctx.isNumeric || ctx.sensitive || ctx.entityContext === 'none') {
            this.mobile.renderSuggestions([]);
            this.desktop.hideSuggestions();
            return;
        }

        const query = this.adapter.getValue(ctx.element);
        const { word } = this.adapter.getWordAtCursor(ctx.element);

        this.suggestions.request(
            {
                query,
                word,
                context: ctx.entityContext,
                moduleName: ctx.moduleName,
                inputKind: ctx.inputKind,
                sensitive: ctx.sensitive,
                limit: 6,
            },
            (items) => {
                if (this.activeContext !== ctx) return;
                if (this.device.shouldUseVirtualKeyboard()) {
                    this.mobile.renderSuggestions(items);
                } else if (this.device.shouldShowDesktopSuggestions()) {
                    this.desktop.renderSuggestions(ctx.element, items);
                }
            }
        );
    }

    _applySuggestion(item) {
        const ctx = this.activeContext || this.lastValidContext;
        if (!ctx || !ctx.element?.isConnected) return;

        const curVal = this.adapter.getValue(ctx.element);
        const { start } = this.adapter.getCursor(ctx.element);
        const isEntity = ['product', 'associate', 'customer', 'service', 'project', 'address'].includes(ctx.entityContext);
        const { text, cursor } = applySuggestion(curVal, start, item, {
            appendSpace: !isEntity && item.replaceMode !== 'phrase' && ctx.tag === 'TEXTAREA',
        });

        this.adapter.setValue(ctx.element, text, { dispatchChange: true, cursorPos: cursor });
        if (!ctx.sensitive) {
            this.storage.learn(item.value, ctx.entityContext, { sensitive: false });
        }
        ctx.element.focus?.({ preventScroll: true });
        this._keepActiveInputInView('typing');
        this._refreshSuggestions();
    }

    _dismissSuggestion(item) {
        this.storage.dismiss(item.value);
        this._refreshSuggestions();
    }

    _pinSuggestion(item) {
        this.storage.togglePin(item.value);
        this._refreshSuggestions();
    }

    _handleEnter() {
        const ctx = this.activeContext;
        if (!ctx) return;
        const el = ctx.element;
        if (ctx.tag === 'TEXTAREA') {
            this.adapter.insertText(el, '\n');
            this._keepActiveInputInView('typing');
            return;
        }
        const enterHint = String(el?.getAttribute?.('enterkeyhint') || '').toLowerCase();
        const isSubmitIntent = ctx.type === 'search' || ['search', 'go', 'send'].includes(enterHint);
        if (isSubmitIntent && el) {
            let enterEvent = null;
            try {
                enterEvent = new KeyboardEvent('keydown', {
                    key: 'Enter',
                    code: 'Enter',
                    keyCode: 13,
                    which: 13,
                    bubbles: true,
                    cancelable: true,
                });
            } catch {
                enterEvent = { type: 'keydown', key: 'Enter', defaultPrevented: false };
            }
            el.dispatchEvent?.(enterEvent);
            try {
                el.dispatchEvent?.(new KeyboardEvent('keyup', {
                    key: 'Enter',
                    code: 'Enter',
                    keyCode: 13,
                    which: 13,
                    bubbles: true,
                }));
            } catch {}
            const form = el.form || el.closest?.('form') || null;
            const formMethod = String(form?.getAttribute?.('method') || form?.method || 'get').toLowerCase();
            const isSearchRole = String(form?.getAttribute?.('role') || '').toLowerCase() === 'search';
            const canSubmitForm = Boolean(form && (formMethod === 'get' || isSearchRole || ['search', 'go', 'send'].includes(enterHint)));
            if (form && canSubmitForm) {
                this.adapter.disarmTree(form);
            }
            this._closeMobile(true, { suppressGhostClick: true });
            if (!enterEvent?.defaultPrevented && canSubmitForm) {
                if (typeof form.requestSubmit === 'function') form.requestSubmit();
                else form.submit?.();
            }
            return;
        }
        this._closeMobile(true, { suppressGhostClick: true });
    }

    _switchToNativeTemporarily() {
        const el = this.activeContext?.element;
        this._closeMobile(false);
        this.storage.updatePrefs({ mode: 'native' });
        this.returnPillDismissed = false;
        this.adapter.disarmAll();
        this._syncMenuLabel();
        if (el) {
            el.focus();
            if (this._shouldOfferReturnPill()) {
                this._showReturnPill();
            }
        }
    }

    _closeMobile(blurElement = false, { suppressGhostClick = false } = {}) {
        if (suppressGhostClick && this.mobile.visible) {
            this._suppressGhostClickUntil = Date.now() + 420;
        }
        this._destroyCloseWatcher();
        const el = this.activeContext?.element;
        this.mobile.close();
        this._syncKeyboardViewportState();
        this.adapter.clearActiveField();
        this.adapter.clearPadding();
        if (!this.device.shouldUseVirtualKeyboard()) {
            this.adapter.restoreNativeIme();
        }
        if (blurElement && el) {
            el.dispatchEvent(new Event('change', { bubbles: true }));
            el.blur();
        }
    }

    /**
     * Integração com o botão Voltar (Android Capacitor e Web).
     */
    handleBack() {
        if (this.prefsDialog?.open) {
            this.prefsDialog.close();
            return true;
        }
        if (this.desktop.isCalcActive()) {
            this.desktop.closeCalc();
            return true;
        }
        if (this.desktop.suggestOpen) {
            this.desktop.hideSuggestions();
            return true;
        }
        if (this.mobile.visible) {
            if (this.mobile.closeTransientUi?.()) {
                return true;
            }
            this._closeMobile(true);
            return true;
        }
        return false;
    }

    _syncMenuLabel() {
        const labels = {
            auto: 'Automático · Sugestões e calculadora',
            virtual: 'Teclado SGC ativo no celular',
            native: 'Usando teclado do sistema',
            off: 'Desativado',
        };
        const mode = this.storage.getPrefs().mode;
        document.querySelectorAll('[data-sgc-keyboard-mode-label]').forEach((el) => {
            el.textContent = labels[mode] || labels.auto;
        });
    }

    openPreferences() {
        if (!this.prefsDialog) {
            this.prefsDialog = document.createElement('dialog');
            this.prefsDialog.className = 'sgc-kb-root sgc-kb-prefs-dialog';
            this.prefsDialog.setAttribute('aria-label', 'Preferências do teclado inteligente SGC');
            document.body.append(this.prefsDialog);
        }

        const prefs = this.storage.getPrefs();
        this.prefsDialog.innerHTML = `
            <form method="dialog" class="sgc-kb-prefs-form">
                <header>
                    <div>
                        <strong>Teclado inteligente SGC</strong>
                        <small>Escolha como prefere digitar neste dispositivo.</small>
                    </div>
                    <button type="submit" class="sgc-kb-icon-btn" aria-label="Fechar"><i class="ph ph-x" aria-hidden="true"></i></button>
                </header>
                <div class="sgc-kb-prefs-body">
                    <label class="sgc-kb-pref-option"><input type="radio" name="kb_mode" value="auto" ${prefs.mode === 'auto' ? 'checked' : ''}><span><strong>Automático (recomendado)</strong><small>Teclado virtual no celular; teclado físico com sugestões no desktop.</small></span></label>
                    <label class="sgc-kb-pref-option"><input type="radio" name="kb_mode" value="virtual" ${prefs.mode === 'virtual' ? 'checked' : ''}><span><strong>Sempre teclado SGC</strong><small>Mantém o teclado virtual mesmo após detectar teclado externo.</small></span></label>
                    <label class="sgc-kb-pref-option"><input type="radio" name="kb_mode" value="native" ${prefs.mode === 'native' ? 'checked' : ''}><span><strong>Usar teclado do sistema</strong><small>Mantém sugestões e calculadora (Alt+K), mas usa o teclado nativo do aparelho.</small></span></label>
                    <label class="sgc-kb-pref-option"><input type="radio" name="kb_mode" value="off" ${prefs.mode === 'off' ? 'checked' : ''}><span><strong>Desativar SGC Keyboard</strong><small>Reverte completamente para o comportamento padrão do navegador.</small></span></label>
                    <label class="sgc-kb-pref-check"><input type="checkbox" name="kb_desktop_sug" ${prefs.desktopSuggestions ? 'checked' : ''}> Mostrar sugestões contextuais no desktop</label>
                    <label class="sgc-kb-pref-check"><input type="checkbox" name="kb_haptics" ${prefs.haptics ? 'checked' : ''}> Vibração tátil ao digitar (quando suportado)</label>
                    <label class="sgc-kb-pref-check"><input type="checkbox" name="kb_sound" ${prefs.sound ? 'checked' : ''}> Som suave ao tocar nas teclas</label>
                    <div class="sgc-kb-prefs-clear">
                        <button type="button" class="sgc-kb-btn is-secondary" data-clear-learned>Limpar termos aprendidos</button>
                        <button type="button" class="sgc-kb-btn is-secondary" data-clear-calc>Limpar cálculos</button>
                    </div>
                </div>
                <footer>
                    <button type="button" class="sgc-kb-btn is-primary" data-save-prefs>Salvar preferências</button>
                </footer>
            </form>
        `;

        this.prefsDialog.querySelector('[data-clear-learned]').addEventListener('click', (e) => {
            this.storage.clearLearned();
            e.target.textContent = 'Termos limpos!';
        });
        this.prefsDialog.querySelector('[data-clear-calc]').addEventListener('click', (e) => {
            this.storage.clearCalcHistory();
            e.target.textContent = 'Cálculos limpos!';
        });
        this.prefsDialog.querySelector('[data-save-prefs]').addEventListener('click', () => {
            const mode = this.prefsDialog.querySelector('input[name="kb_mode"]:checked')?.value || 'auto';
            const desktopSuggestions = Boolean(this.prefsDialog.querySelector('input[name="kb_desktop_sug"]')?.checked);
            const haptics = Boolean(this.prefsDialog.querySelector('input[name="kb_haptics"]')?.checked);
            const sound = Boolean(this.prefsDialog.querySelector('input[name="kb_sound"]')?.checked);
            this.storage.updatePrefs({ mode, desktopSuggestions, haptics, sound });
            this.device.resetPhysicalKeyboardDetection();
            if (mode !== 'mobile' && mode !== 'virtual') this._closeMobile(false);
            if (mode !== 'native') this._hideReturnPill();
            if (!desktopSuggestions) this.desktop.hideSuggestions();
            this._syncInputArming();
            this._syncMenuLabel();
            this.prefsDialog.close();
        });

        this.prefsDialog.showModal();
    }

    openCalculator() {
        if (this.device.shouldUseVirtualKeyboard() && this.mobile.visible) {
            this.mobile.setMode('calc');
        } else {
            this.desktop.openCalc();
        }
    }
}
