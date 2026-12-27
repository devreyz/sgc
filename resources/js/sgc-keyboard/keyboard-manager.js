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
                this._refreshSuggestions();
            },
            onToggleSign: () => {
                if (!this.activeContext || !this.activeContext.allowNegative) return;
                this.adapter.toggleSign(this.activeContext.element);
                this._refreshSuggestions();
            },
            onBackspace: () => {
                if (!this.activeContext) return;
                this.adapter.backspace(this.activeContext.element);
                this._refreshSuggestions();
            },
            onMoveCursor: (delta) => {
                if (!this.activeContext) return;
                this.adapter.moveCursor(this.activeContext.element, delta);
                this._refreshSuggestions();
            },
            onSetValue: (val, opts) => {
                const target = this.activeContext || this.lastValidContext;
                if (!target) return;
                this.adapter.setValue(target.element, val, opts);
                this._refreshSuggestions();
            },
            onClear: () => {
                if (!this.activeContext) return;
                this.adapter.setValue(this.activeContext.element, '', { dispatchChange: true });
                this._refreshSuggestions();
            },
            onEnter: () => this._handleEnter(),
            onUseNative: () => this._switchToNativeTemporarily(),
            onClose: (blur = false) => this._closeMobile(blur),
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
        this._bindGlobalEvents();
        this._syncMenuLabel();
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
                <span>Usar teclado SGC</span>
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
        this.returnPill.hidden = false;
        this._positionReturnPill();
    }

    _hideReturnPill() {
        if (!this.returnPill) return;
        this.returnPill.hidden = true;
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
            this.adapter.suppressNativeIme(ctx.element);
            this.desktop.hideSuggestions();
            this.desktop.hideCalcFab();
            ctx.element.focus?.({ preventScroll: true });
            this.mobile.open(ctx);
            this.adapter.ensureVisible(ctx.element, this.mobile.getHeight());
            this._refreshSuggestions();
        }
    }

    _bindGlobalEvents() {
        document.addEventListener('focusin', (e) => this._onFocusIn(e), true);
        document.addEventListener('focusout', (e) => this._onFocusOut(e), true);
        document.addEventListener('input', (e) => this._onInput(e), true);
        document.addEventListener('keydown', (e) => this._onKeyDown(e), true);
        document.addEventListener('scroll', () => this.desktop.reposition(), { passive: true, capture: true });
        window.addEventListener('resize', () => {
            this.desktop.reposition();
            this._positionReturnPill();
        }, { passive: true });
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', () => this._positionReturnPill(), { passive: true });
            window.visualViewport.addEventListener('scroll', () => this._positionReturnPill(), { passive: true });
        }
        document.addEventListener('click', (e) => {
            if (e.target.closest?.('[data-sgc-keyboard-prefs-toggle]')) {
                e.preventDefault();
                this.openPreferences();
                return;
            }
            if (!e.target.closest?.('.sgc-kb-root') && !e.target.matches?.('input, textarea')) {
                this.desktop.hideSuggestions();
            }
        });

        // Limpa referências se o campo ativo for removido (ex.: morph do Livewire ou modal fechado)
        this._domObserver = new MutationObserver(() => {
            if (this.activeContext && !this.activeContext.element.isConnected) {
                this._closeMobile(false);
                this.desktop.hideSuggestions();
                this.desktop.hideCalcFab();
                this.activeContext = null;
            }
        });
        this._domObserver.observe(document.body, { childList: true, subtree: true });

        // Re-sincroniza em navegações Livewire SPA se presente
        document.addEventListener('livewire:navigated', () => {
            this._closeMobile(false);
            this.desktop.hideSuggestions();
        });

        this.device.onChange((mode) => {
            if (mode !== 'mobile' && this.mobile.visible) {
                this.adapter.restoreNativeIme();
                this._closeMobile(false);
            }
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
            this._hideReturnPill();
            this.adapter.suppressNativeIme(el);
            this.desktop.hideSuggestions();
            this.desktop.hideCalcFab();
            this.mobile.open(ctx);
            this.adapter.ensureVisible(el, this.mobile.getHeight());
            this._refreshSuggestions();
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

        setTimeout(() => {
            const nowFocused = document.activeElement;
            if (nowFocused && nowFocused.closest?.('.sgc-kb-root')) return;
            if (this.activeContext && nowFocused === this.activeContext.element) return;
            this.adapter.restoreNativeIme(el);
            this.suggestions.cancelPending();
            this.desktop.hideSuggestions();
            this._hideReturnPill();
            if (this.mobile.visible) {
                this._closeMobile(false);
            }
        }, 120);
    }

    _onInput(event) {
        if (!this.activeContext || event.target !== this.activeContext.element) return;
        this._refreshSuggestions();
    }

    _onKeyDown(event) {
        // Detecta teclado físico / Bluetooth externo fora da UI do SGC Keyboard
        if (!event.target.closest?.('.sgc-kb-root')) {
            this.device.recordPhysicalKey(event);
        }

        if (this.device.getEffectiveMode() === 'desktop' && this.desktop.suggestOpen) {
            this.desktop.handleSuggestionKey(event);
        }
    }

    _refreshSuggestions() {
        const ctx = this.activeContext;
        if (!ctx || ctx.isNumeric || ctx.sensitive) {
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
        const isEntity = ['product', 'associate', 'customer', 'service', 'address'].includes(ctx.entityContext);
        const { text, cursor } = applySuggestion(curVal, start, item, {
            appendSpace: !isEntity && ctx.tag === 'TEXTAREA',
        });

        this.adapter.setValue(ctx.element, text, { dispatchChange: true, cursorPos: cursor });
        if (!ctx.sensitive) {
            this.storage.learn(item.value, ctx.entityContext, { sensitive: false });
        }
        ctx.element.focus?.({ preventScroll: true });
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
        if (ctx.tag === 'TEXTAREA') {
            this.adapter.insertText(ctx.element, '\n');
            return;
        }
        this._closeMobile(true);
    }

    _switchToNativeTemporarily() {
        const el = this.activeContext?.element;
        this._closeMobile(false);
        this.storage.updatePrefs({ mode: 'native' });
        this.returnPillDismissed = false;
        this._syncMenuLabel();
        if (el) {
            this.adapter.restoreNativeIme(el);
            el.focus();
            if (this._shouldOfferReturnPill()) {
                this._showReturnPill();
            }
        }
    }

    _closeMobile(blurElement = false) {
        const el = this.activeContext?.element;
        this.mobile.close();
        this.adapter.clearPadding();
        this.adapter.restoreNativeIme();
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
