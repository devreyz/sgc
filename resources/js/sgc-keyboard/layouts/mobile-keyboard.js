/**
 * SGC Keyboard — MobileKeyboard (Contextual, Simples & Tátil)
 * - Adequação estrita por tipo de campo:
 *     Texto   → apenas teclado QWERTY PT-BR (sem calculadora nem 123/Calc)
 *     Numérico → teclado numérico especializado + seletor compacto [123 | Calc]
 * - Cabeçalho único limpo (sem barras empilhadas)
 * - Long-press de acentos (320ms) com popup flutuante e seleção por deslize/toque
 * - Feedback visual (estado .is-pressed + balão ampliado) e sensitivo (FeedbackEngine)
 */
import { GadgetsSuite } from '../gadgets/index.js';
import { formatBr } from '../calculator-engine.js';
import { KeyInputController } from '../key-input-controller.js';

export const NUMBER_ROW = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'];

const QWERTY_ROWS = [
    ['q', 'w', 'e', 'r', 't', 'y', 'u', 'i', 'o', 'p'],
    ['a', 's', 'd', 'f', 'g', 'h', 'j', 'k', 'l'],
    ['z', 'x', 'c', 'v', 'b', 'n', 'm'],
];

const SYMBOL_ROWS = [
    ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'],
    ['-', '/', ':', ';', '(', ')', '$', '&', '@', '"'],
    ['.', ',', '?', '!', "'", '+', '%', '=', '#'],
];

const ACCENT_MAP = {
    a: ['á', 'à', 'â', 'ã'],
    e: ['é', 'ê'],
    i: ['í'],
    o: ['ó', 'ô', 'õ'],
    u: ['ú'],
    c: ['ç'],
    n: ['ñ'],
};

export const KB_ICONS = {
    shift: '<svg class="sgc-kb-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.35" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4.2 4.3 12.6h4.4v6.7a1 1 0 0 0 1 1h4.6a1 1 0 0 0 1-1v-6.7h4.4L12 4.2Z"/></svg>',
    shiftActive: '<svg class="sgc-kb-svg" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true"><path d="M12 4.2 4.3 12.6h4.4v6.7a1 1 0 0 0 1 1h4.6a1 1 0 0 0 1-1v-6.7h4.4L12 4.2Z"/></svg>',
    caps: '<svg class="sgc-kb-svg" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3.2 4.3 11.4h4.4v5.1a1 1 0 0 0 1 1h4.6a1 1 0 0 0 1-1v-5.1h4.4L12 3.2Z"/><rect x="6.5" y="19.6" width="11" height="2.4" rx="1.2" stroke="none"/></svg>',
    backspace: '<svg class="sgc-kb-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.1 5.5h10.2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H9.1a2 2 0 0 1-1.5-.68L2.9 12.5a.8.8 0 0 1 0-1l4.7-5.32a2 2 0 0 1 1.5-.68Z"/><path d="m12.2 9.4 5.2 5.2m0-5.2-5.2 5.2"/></svg>',
    cursorLeft: '<svg class="sgc-kb-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m14.8 6-6 6 6 6"/></svg>',
    cursorRight: '<svg class="sgc-kb-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9.2 6 6 6-6 6"/></svg>',
    enter: '<svg class="sgc-kb-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.45" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19.5 6.5v5a2 2 0 0 1-2 2H5.2"/><path d="m9.4 9.3-4.4 4.2 4.4 4.2"/></svg>',
    check: '<svg class="sgc-kb-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.6 4.7 4.7L19 7.8"/></svg>',
    search: '<svg class="sgc-kb-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.3"/><path d="m15.6 15.6 4.2 4.2"/></svg>',
    keyboard: '<svg class="sgc-kb-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2.8" y="5.5" width="18.4" height="13" rx="2.4"/><path d="M6.8 9.8h.01M10.2 9.8h.01M13.6 9.8h.01M17 9.8h.01M7.6 14.2h8.8"/></svg>',
    hideKeyboard: '<svg class="sgc-kb-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="11" rx="2.2"/><path d="M7 7.8h.01M10.3 7.8h.01M13.7 7.8h.01M17 7.8h.01M8.2 11.4h7.6"/><path d="m9 18.2 3 2.8 3-2.8"/></svg>',
};

/**
 * Helper puro exportado para testes automatizados.
 * Garante que campos de texto nunca ofereçam calculadora e campos numéricos
 * nunca misturem teclado alfabético.
 */
export function allowedModesForContext(ctx) {
    return ctx?.isNumeric ? ['numeric', 'calc'] : ['text'];
}

export class MobileKeyboard {
    constructor({
        storage,
        feedback = null,
        onInsertText,
        onToggleSign,
        onBackspace,
        onMoveCursor,
        onSetValue,
        onClear,
        onApplySuggestion,
        onDismissSuggestion,
        onUseNative,
        onClose,
        onEnter,
        getContext,
        onHeightChange = null,
    }) {
        this.storage = storage;
        this.feedback = feedback;
        this.onInsertText = onInsertText;
        this.onToggleSign = onToggleSign;
        this.onBackspace = onBackspace;
        this.onMoveCursor = onMoveCursor;
        this.onSetValue = onSetValue;
        this.onClear = onClear;
        this.onApplySuggestion = onApplySuggestion;
        this.onDismissSuggestion = onDismissSuggestion;
        this.onUseNative = onUseNative;
        this.onClose = onClose;
        this.onEnter = onEnter;
        this.getContext = getContext;
        this.onHeightChange = onHeightChange;

        this.visible = false;
        this.mode = 'text'; // 'text' | 'numeric' | 'calc'
        this.layer = 'alpha'; // 'alpha' | 'symbols'
        this.shift = false;
        this.caps = false;
        this.lastShiftTap = 0;
        this.currentSuggestions = [];
        this._lastSuggestionsSig = '';

        this.accentPopupOpen = false;
        this.accentOptions = [];
        this.accentSelectedIndex = -1;
        this._alphaKeyRefs = [];
        this._shiftBtnRef = null;
        this._mountHost = document.body;
        this._boundHostDialog = null;
        this._onHostDialogClose = null;

        this.keyInput = new KeyInputController({
            onFeedback: (kind) => this._pulse(kind),
            onShowPopup: (btn, label) => this._showKeyPopup(btn, label),
            onHidePopup: () => this._hideKeyPopup(),
            onOpenAccents: (btn, variants) => this._openAccentPopup(btn, variants),
            onMoveAccents: (clientX) => this._updateAccentSelectionFromPoint(clientX),
            onCommitAccent: () => {
                const chosen = this.accentOptions[this.accentSelectedIndex];
                if (chosen) this._typeChar(chosen);
                this._closeAccentPopup();
            },
            onCloseAccents: () => this._closeAccentPopup(),
        });

        this.root = document.createElement('section');
        this.root.className = 'sgc-kb-root sgc-kb-mobile';
        this.root.setAttribute('role', 'region');
        this.root.setAttribute('aria-label', 'Teclado inteligente SGC');
        if ('showPopover' in this.root) this.root.setAttribute('popover', 'manual');
        this.root.hidden = true;

        this.keyPopup = document.createElement('div');
        this.keyPopup.className = 'sgc-kb-root sgc-kb-key-popup';
        this.keyPopup.setAttribute('aria-hidden', 'true');
        if ('showPopover' in this.keyPopup) this.keyPopup.setAttribute('popover', 'manual');
        this.keyPopup.hidden = true;

        this.accentPopup = document.createElement('div');
        this.accentPopup.className = 'sgc-kb-root sgc-kb-accent-popup';
        this.accentPopup.setAttribute('role', 'menu');
        this.accentPopup.setAttribute('aria-label', 'Acentos');
        if ('showPopover' in this.accentPopup) this.accentPopup.setAttribute('popover', 'manual');
        this.accentPopup.hidden = true;

        this.gadgets = new GadgetsSuite({
            storage: this.storage,
            getContext: this.getContext,
            onInsert: (formatted) => {
                this._pulse('done');
                this.onSetValue?.(formatted, { dispatchChange: true });
                this.setMode('numeric');
            },
            onClose: () => this.setMode('numeric'),
        });

        this._build();
    }

    _pulse(kind = 'key') {
        this.feedback?.trigger?.(kind);
    }

    _build() {
        // Indicador superior interativo (tocar ou deslizar para baixo oculta o teclado)
        this.grip = document.createElement('div');
        this.grip.className = 'sgc-kb-grip-bar';
        this.grip.setAttribute('role', 'button');
        this.grip.tabIndex = -1;
        this.grip.setAttribute('aria-label', 'Ocultar teclado');
        this.grip.title = 'Deslizar para baixo ou tocar para ocultar';
        const gripPill = document.createElement('span');
        gripPill.className = 'sgc-kb-grip';
        gripPill.setAttribute('aria-hidden', 'true');
        this.grip.append(gripPill);

        let gripStartY = 0;
        let gripDy = 0;
        let gripPointerId = null;
        let gripMoved = false;
        const resetGripTransform = () => {
            this.root.style.transition = '';
            this.root.style.transform = '';
        };
        this.grip.addEventListener('pointerdown', (e) => {
            e.preventDefault();
            gripPointerId = e.pointerId ?? null;
            gripStartY = e.clientY ?? 0;
            gripDy = 0;
            gripMoved = false;
            this.grip.setPointerCapture?.(e.pointerId);
        });
        this.grip.addEventListener('pointermove', (e) => {
            if (gripPointerId === null || (e.pointerId !== undefined && e.pointerId !== gripPointerId)) return;
            gripDy = Math.max(0, (e.clientY ?? 0) - gripStartY);
            if (gripDy > 6) {
                gripMoved = true;
                this.root.style.transition = 'none';
                this.root.style.transform = `translateY(${Math.min(gripDy, 180)}px)`;
            }
        });
        const finishGrip = (e, cancelled = false) => {
            if (gripPointerId === null || (e.pointerId !== undefined && e.pointerId !== gripPointerId)) return;
            const shouldClose = !cancelled && (!gripMoved || gripDy >= 36);
            gripPointerId = null;
            gripMoved = false;
            gripDy = 0;
            resetGripTransform();
            if (shouldClose) {
                this._pulse('fn');
                this.onClose?.(true);
            }
        };
        this.grip.addEventListener('pointerup', (e) => finishGrip(e, false));
        this.grip.addEventListener('pointercancel', (e) => finishGrip(e, true));
        this.grip.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
        });

        // Cabeçalho único limpo
        this.topStrip = document.createElement('div');
        this.topStrip.className = 'sgc-kb-top-strip';

        this.topMain = document.createElement('div');
        this.topMain.className = 'sgc-kb-top-main';

        this.topActions = document.createElement('div');
        this.topActions.className = 'sgc-kb-actions';
        this.topActions.innerHTML = `
            <button type="button" class="sgc-kb-icon-btn" data-action="native" title="Usar teclado do sistema" aria-label="Usar teclado do sistema">${KB_ICONS.keyboard}</button>
            <button type="button" class="sgc-kb-icon-btn is-hide" data-action="done" title="Ocultar teclado" aria-label="Ocultar teclado">${KB_ICONS.hideKeyboard}</button>
        `;

        this.topActions.querySelectorAll('button').forEach((btn) => {
            btn.addEventListener('pointerdown', (e) => e.preventDefault());
        });
        this.topActions.querySelector('[data-action="native"]').addEventListener('click', () => {
            this._pulse('fn');
            this.onUseNative?.();
        });
        this.topActions.querySelector('[data-action="done"]').addEventListener('click', () => {
            this._pulse('done');
            this.onClose?.(true);
        });

        this.topStrip.append(this.topMain, this.topActions);

        this.body = document.createElement('div');
        this.body.className = 'sgc-kb-body';

        this.root.append(this.grip, this.topStrip, this.body);
        document.body.append(this.root, this.keyPopup, this.accentPopup);

        // Mantém o foco no campo ativo ao tocar em áreas de espaçamento/borda do teclado
        const keepFocus = (e) => {
            if (!e.target?.closest?.('input, select, textarea')) {
                e.preventDefault();
            }
        };
        [this.root, this.keyPopup, this.accentPopup].forEach((surface) => {
            surface.addEventListener('pointerdown', keepFocus);
            surface.addEventListener('mousedown', keepFocus);
        });
    }

    _resolveMountHost(ctx) {
        const direct = ctx?.element?.closest?.('dialog[open]:not(.sgc-kb-prefs-dialog)');
        if (direct) return direct;
        const dialogs = typeof document.querySelectorAll === 'function'
            ? [...document.querySelectorAll('dialog[open]:not(.sgc-kb-prefs-dialog)')]
            : [];
        return dialogs.at(-1) || document.body;
    }

    ensureMountHost(host = document.body) {
        const target = host && host.isConnected ? host : document.body;

        if (this._boundHostDialog && this._boundHostDialog !== target) {
            this._boundHostDialog.removeEventListener('close', this._onHostDialogClose);
            this._boundHostDialog = null;
            this._onHostDialogClose = null;
        }

        [this.root, this.keyPopup, this.accentPopup].forEach((node) => {
            if (!node || node.parentElement === target) return;
            if (typeof node.hidePopover === 'function' && typeof node.matches === 'function') {
                try {
                    if (node.matches(':popover-open')) node.hidePopover();
                } catch {}
            }
            target.append(node);
        });

        this._mountHost = target;

        if (target !== document.body && target.tagName === 'DIALOG' && this._boundHostDialog !== target) {
            this._onHostDialogClose = () => {
                this.ensureMountHost(document.body);
                if (this.visible) {
                    this.onClose?.(false);
                }
            };
            this._boundHostDialog = target;
            target.addEventListener('close', this._onHostDialogClose);
        }
    }

    _showLayer(el, promote = false) {
        if (!el) return;
        el.hidden = false;
        if (typeof el.showPopover !== 'function') return;
        try {
            const isOpen = typeof el.matches === 'function' && el.matches(':popover-open');
            if (promote && isOpen) {
                el.hidePopover();
            }
            if (!isOpen || promote) {
                el.showPopover();
            }
        } catch {}
    }

    _hideLayer(el) {
        if (!el) return;
        if (typeof el.hidePopover === 'function') {
            try {
                if (typeof el.matches === 'function' && el.matches(':popover-open')) {
                    el.hidePopover();
                }
            } catch {}
        }
        el.hidden = true;
    }

    _notifyHeight() {
        this.onHeightChange?.();
    }

    open(ctx) {
        this._hideKeyPopup();
        this._closeAccentPopup();
        this.root.style.transition = '';
        this.root.style.transform = '';
        this.visible = true;
        const host = this._resolveMountHost(ctx);
        this.ensureMountHost(host);
        this._showLayer(this.root, host !== document.body);
        const allowed = allowedModesForContext(ctx);
        this.mode = allowed[0]; // 'numeric' ou 'text'
        this.layer = 'alpha';
        this.shift = false;
        this.currentSuggestions = [];
        this._lastSuggestionsSig = '';
        this._renderTopStrip();
        this._renderBody();
        this._notifyHeight();
    }

    close() {
        this.keyInput.reset();
        this._hideKeyPopup();
        this._closeAccentPopup();
        this.gadgets.closeToolsMenu();
        this.root.style.transition = '';
        this.root.style.transform = '';
        this.visible = false;
        this._hideLayer(this.root);
        this.ensureMountHost(document.body);
        this._notifyHeight();
    }

    /**
     * Fecha pop-ups internos (acentos ou menu de ferramentas) antes de fechar o teclado.
     */
    closeTransientUi() {
        if (this.accentPopupOpen) {
            this._closeAccentPopup();
            return true;
        }
        if (this.mode === 'calc' && this.gadgets.closeToolsMenu()) {
            return true;
        }
        return false;
    }

    setMode(mode) {
        const ctx = this.getContext?.();
        const allowed = allowedModesForContext(ctx);
        if (!allowed.includes(mode)) {
            this._pulse('error');
            return;
        }
        this.keyInput.reset();
        this._hideKeyPopup();
        this._closeAccentPopup();
        this.mode = mode;
        if (mode === 'calc') {
            this.gadgets.setTab('calculator');
            this.gadgets.seedFromContext();
        }
        this._renderTopStrip();
        this._renderBody();
        this._notifyHeight();
    }

    getHeight() {
        if (!this.visible) return 0;
        return this.root.offsetHeight || 286;
    }

    renderSuggestions(items = []) {
        const next = (items || []).slice(0, 6);
        const sig = next.map((i) => `${i.value}|${i.meta || ''}|${i.category || ''}`).join('\0');
        if (sig === this._lastSuggestionsSig) return;
        this._lastSuggestionsSig = sig;
        this.currentSuggestions = next;
        if (this.mode === 'text' && this.visible) {
            this._renderTopStrip();
        }
    }

    _renderTopStrip() {
        const ctx = this.getContext?.() || {};

        if (ctx.isNumeric) {
            const seg = document.createElement('div');
            seg.className = 'sgc-kb-modes';
            seg.setAttribute('role', 'tablist');
            [
                { id: 'numeric', label: '123', icon: '' },
                { id: 'calc', label: 'Calc', icon: 'ph-fill ph-calculator' },
            ].forEach((m) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = `sgc-kb-mode-btn ${this.mode === m.id ? 'is-active' : ''}`;
                btn.setAttribute('role', 'tab');
                btn.setAttribute('aria-selected', String(this.mode === m.id));
                if (m.icon) {
                    const ic = document.createElement('i');
                    ic.className = m.icon;
                    ic.setAttribute('aria-hidden', 'true');
                    btn.append(ic, ' ');
                }
                btn.append(m.label);
                btn.addEventListener('pointerdown', (e) => e.preventDefault());
                btn.addEventListener('click', () => {
                    this._pulse('fn');
                    this.setMode(m.id);
                });
                seg.append(btn);
            });

            this.topMain.replaceChildren(seg);
            this.topMain.classList.remove('is-suggestions', 'has-chips');
            return;
        }

        // Modo texto: barra horizontal rolável com até 6 chips de sugestão ou rótulo discreto do campo
        this.topMain.classList.add('is-suggestions');
        this.topMain.classList.toggle('has-chips', this.currentSuggestions.length > 0);
        if (!this.currentSuggestions.length) {
            const label = document.createElement('span');
            label.className = 'sgc-kb-field-hint';
            label.textContent = ctx.label || 'Digitar texto';
            this.topMain.replaceChildren(label);
            return;
        }

        const frag = document.createDocumentFragment();
        this.currentSuggestions.forEach((item) => {
            const chip = document.createElement('div');
            const kindClass = item.category === 'Correção'
                ? 'is-correction'
                : item.category === 'Frase'
                    ? 'is-phrase'
                    : ['Produto', 'Associado', 'Cliente', 'Serviço', 'Projeto', 'Local'].includes(item.category)
                        ? 'is-entity'
                        : '';
            chip.className = `sgc-kb-sug-chip ${kindClass}`.trim();

            const mainBtn = document.createElement('button');
            mainBtn.type = 'button';
            mainBtn.className = 'sgc-kb-sug-main';
            mainBtn.textContent = item.label || item.value;
            const badgeText = item.meta || (item.category === 'Frase' ? 'Frase' : '');
            if (badgeText) {
                const meta = document.createElement('small');
                meta.textContent = badgeText;
                mainBtn.append(' ', meta);
            }
            mainBtn.addEventListener('mousedown', (e) => e.preventDefault());
            mainBtn.addEventListener('click', () => {
                this._pulse('fn');
                this.onApplySuggestion?.(item);
            });

            const closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.className = 'sgc-kb-sug-dismiss';
            closeBtn.setAttribute('aria-label', `Descartar ${item.label || item.value}`);
            closeBtn.textContent = '×';
            closeBtn.addEventListener('mousedown', (e) => e.preventDefault());
            closeBtn.addEventListener('click', () => {
                this._pulse('key');
                this.onDismissSuggestion?.(item);
            });

            chip.append(mainBtn, closeBtn);
            frag.append(chip);
        });
        this.topMain.replaceChildren(frag);
    }

    _showKeyPopup(btn, label) {
        if (!btn || !this.visible) return;
        const rect = btn.getBoundingClientRect();
        this.keyPopup.textContent = label;
        this._showLayer(this.keyPopup, true);
        const popupW = Math.max(44, rect.width + 12);
        const popupH = 52;
        const left = Math.max(6, Math.min(window.innerWidth - popupW - 6, rect.left + rect.width / 2 - popupW / 2));
        const top = Math.max(6, rect.top - popupH - 8);
        this.keyPopup.style.width = `${Math.round(popupW)}px`;
        this.keyPopup.style.height = `${popupH}px`;
        this.keyPopup.style.left = `${Math.round(left)}px`;
        this.keyPopup.style.top = `${Math.round(top)}px`;
    }

    _hideKeyPopup() {
        this._hideLayer(this.keyPopup);
    }

    _openAccentPopup(btn, variants) {
        this._hideKeyPopup();
        this.accentPopupOpen = true;
        this.accentOptions = variants;
        this.accentSelectedIndex = 0;

        const frag = document.createDocumentFragment();
        variants.forEach((ch, idx) => {
            const opt = document.createElement('button');
            opt.type = 'button';
            opt.className = `sgc-kb-accent-opt ${idx === 0 ? 'is-selected' : ''}`;
            opt.dataset.char = ch;
            opt.setAttribute('role', 'menuitem');
            opt.textContent = ch;
            opt.addEventListener('pointerdown', (e) => e.preventDefault());
            opt.addEventListener('click', () => {
                this._pulse('key');
                this._typeChar(ch);
                this._closeAccentPopup();
            });
            frag.append(opt);
        });
        this.accentPopup.replaceChildren(frag);
        this._showLayer(this.accentPopup, true);

        const rect = btn.getBoundingClientRect();
        const popW = this.accentPopup.offsetWidth || variants.length * 42 + 12;
        const popH = this.accentPopup.offsetHeight || 50;
        const left = Math.max(8, Math.min(window.innerWidth - popW - 8, rect.left + rect.width / 2 - popW / 2));
        const top = Math.max(8, rect.top - popH - 10);
        this.accentPopup.style.left = `${Math.round(left)}px`;
        this.accentPopup.style.top = `${Math.round(top)}px`;
        this._pulse('accent');
    }

    _updateAccentSelectionFromPoint(clientX) {
        if (!this.accentPopupOpen) return;
        const opts = Array.from(this.accentPopup.querySelectorAll('.sgc-kb-accent-opt'));
        if (!opts.length) return;
        let bestIdx = 0;
        let bestDist = Infinity;
        opts.forEach((opt, idx) => {
            const r = opt.getBoundingClientRect();
            const center = r.left + r.width / 2;
            const d = Math.abs(clientX - center);
            if (d < bestDist) {
                bestDist = d;
                bestIdx = idx;
            }
        });
        this.accentSelectedIndex = bestIdx;
        opts.forEach((opt, idx) => opt.classList.toggle('is-selected', idx === bestIdx));
    }

    _closeAccentPopup() {
        this.accentPopupOpen = false;
        this.accentOptions = [];
        this.accentSelectedIndex = -1;
        this._hideLayer(this.accentPopup);
    }

    _makeKey(label, { className = '', onPress, ariaLabel = null, repeat = false, popup = false, accents = null, kind = 'key', icon = null, commitMode = null, specOut = null } = {}) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = `sgc-kb-key ${className} ${accents?.length ? 'has-accents' : ''}`.trim();
        if (icon) {
            btn.innerHTML = label ? `${icon}<span>${label}</span>` : icon;
        } else {
            btn.textContent = label;
        }
        if (ariaLabel) btn.setAttribute('aria-label', ariaLabel);

        const resolvedMode = commitMode || (repeat ? 'repeat' : (accents?.length ? 'accent' : 'immediate'));
        const spec = specOut || {};
        spec.label = label;
        spec.accents = accents;
        spec.mode = resolvedMode;
        spec.kind = kind;
        spec.popup = Boolean(popup);
        spec.onPress = onPress;
        spec.getLabel = () => spec.label;
        spec.getAccents = () => spec.accents;

        this.keyInput.bind(btn, spec);
        return btn;
    }

    _renderBody() {
        this.keyInput.reset();
        this._alphaKeyRefs = [];
        this._shiftBtnRef = null;
        if (this.mode === 'numeric') {
            this._renderNumeric();
        } else if (this.mode === 'calc') {
            this.body.replaceChildren(this.gadgets.el);
            this.gadgets.syncContext();
        } else {
            this._renderText();
        }
    }

    _syncCaseLabels() {
        const upper = this.layer === 'alpha' && (this.shift || this.caps);
        if (this._shiftBtnRef) {
            const shiftIcon = this.caps ? KB_ICONS.caps : (this.shift ? KB_ICONS.shiftActive : KB_ICONS.shift);
            this._shiftBtnRef.innerHTML = shiftIcon;
            this._shiftBtnRef.classList.toggle('is-active', Boolean(this.shift || this.caps));
            this._shiftBtnRef.setAttribute('aria-label', this.caps ? 'Caps Lock ativo' : 'Maiúsculas');
        }
        for (const ref of this._alphaKeyRefs) {
            const out = upper ? ref.base.toUpperCase() : ref.base;
            ref.btn.textContent = out;
            ref.spec.label = out;
            ref.spec.accents = ref.rawAccents ? ref.rawAccents.map((a) => (upper ? a.toUpperCase() : a)) : null;
        }
    }

    _renderText() {
        this.keyInput.reset();
        this._alphaKeyRefs = [];
        this._shiftBtnRef = null;
        const ctx = this.getContext?.() || {};
        const wrap = document.createElement('div');
        wrap.className = 'sgc-kb-text-pad';

        const rows = this.layer === 'alpha' ? QWERTY_ROWS : SYMBOL_ROWS;
        const upper = this.layer === 'alpha' && (this.shift || this.caps);

        if (this.layer === 'alpha') {
            const numRow = document.createElement('div');
            numRow.className = 'sgc-kb-row is-row-numbers';
            NUMBER_ROW.forEach((digit) => {
                numRow.append(this._makeKey(digit, {
                    className: 'is-number-key',
                    popup: true,
                    commitMode: 'immediate',
                    onPress: () => this.onInsertText?.(digit),
                }));
            });
            wrap.append(numRow);
        }

        rows.forEach((chars, rowIdx) => {
            const row = document.createElement('div');
            row.className = `sgc-kb-row is-row-${rowIdx}`;

            if (rowIdx === 2 && this.layer === 'alpha') {
                const shiftIcon = this.caps ? KB_ICONS.caps : (this.shift ? KB_ICONS.shiftActive : KB_ICONS.shift);
                const shiftBtn = this._makeKey('', {
                    icon: shiftIcon,
                    className: `is-fn is-shift ${(this.shift || this.caps) ? 'is-active' : ''}`,
                    ariaLabel: this.caps ? 'Caps Lock ativo' : 'Maiúsculas',
                    kind: 'fn',
                    commitMode: 'immediate',
                    onPress: () => {
                        const now = Date.now();
                        if (now - this.lastShiftTap < 320) {
                            this.caps = !this.caps;
                            this.shift = false;
                        } else if (this.caps) {
                            this.caps = false;
                            this.shift = false;
                        } else {
                            this.shift = !this.shift;
                        }
                        this.lastShiftTap = now;
                        this._syncCaseLabels();
                    },
                });
                this._shiftBtnRef = shiftBtn;
                row.append(shiftBtn);
            }

            chars.forEach((ch) => {
                const out = upper ? ch.toUpperCase() : ch;
                const rawAccents = this.layer === 'alpha' ? ACCENT_MAP[ch] : null;
                const accents = rawAccents ? rawAccents.map((a) => (upper ? a.toUpperCase() : a)) : null;
                const specOut = {};
                const keyBtn = this._makeKey(out, {
                    popup: true,
                    accents,
                    commitMode: accents?.length ? 'accent' : 'immediate',
                    specOut,
                    onPress: () => this._typeChar(specOut.label),
                });
                if (this.layer === 'alpha') {
                    this._alphaKeyRefs.push({ btn: keyBtn, base: ch, rawAccents, spec: specOut });
                }
                row.append(keyBtn);
            });

            if (rowIdx === 2) {
                row.append(this._makeKey('', {
                    icon: KB_ICONS.backspace,
                    className: 'is-fn is-backspace',
                    ariaLabel: 'Apagar',
                    repeat: true,
                    kind: 'fn',
                    onPress: () => this.onBackspace?.(),
                }));
            }

            wrap.append(row);
        });

        // Linha inferior limpa e contextual (sem texto truncado no botão Buscar)
        const isTextarea = ctx.tag === 'TEXTAREA';
        const isSearch = ctx.type === 'search';
        const enterLabel = '';
        const enterIcon = isTextarea ? KB_ICONS.enter : (isSearch ? KB_ICONS.search : KB_ICONS.check);
        const enterAria = isTextarea ? 'Nova linha' : (isSearch ? 'Buscar' : 'Confirmar');

        const bottom = document.createElement('div');
        bottom.className = 'sgc-kb-row is-bottom';
        bottom.append(
            this._makeKey(this.layer === 'alpha' ? '?123' : 'ABC', {
                className: 'is-fn',
                kind: 'fn',
                commitMode: 'immediate',
                onPress: () => {
                    this.layer = this.layer === 'alpha' ? 'symbols' : 'alpha';
                    this._renderText();
                },
            }),
            this._makeKey('', { icon: KB_ICONS.cursorLeft, className: 'is-fn is-cursor', ariaLabel: 'Cursor à esquerda', repeat: true, kind: 'fn', onPress: () => this.onMoveCursor?.(-1) }),
            this._makeKey('espaço', { className: 'is-space', commitMode: 'immediate', onPress: () => this.onInsertText?.(' ') }),
            this._makeKey('', { icon: KB_ICONS.cursorRight, className: 'is-fn is-cursor', ariaLabel: 'Cursor à direita', repeat: true, kind: 'fn', onPress: () => this.onMoveCursor?.(1) }),
            this._makeKey(',', { className: 'is-fn', popup: true, commitMode: 'immediate', onPress: () => this.onInsertText?.(',') }),
            this._makeKey(enterLabel, { icon: enterIcon, className: 'is-enter', ariaLabel: enterAria, kind: 'done', commitMode: 'release', onPress: () => this.onEnter?.() })
        );
        wrap.append(bottom);

        this.body.replaceChildren(wrap);
        this._notifyHeight();
    }

    _typeChar(ch) {
        this.onInsertText?.(ch);
        if (this.shift && !this.caps) {
            this.shift = false;
            this._syncCaseLabels();
        }
    }

    _renderNumeric() {
        const ctx = this.getContext?.() || {};
        const wrap = document.createElement('div');
        wrap.className = 'sgc-kb-num-pad';

        // Barra compacta de contexto: unidade, saldo/decimais e botão ±
        const info = document.createElement('div');
        info.className = 'sgc-kb-num-info';

        const badge = document.createElement('span');
        badge.className = 'sgc-kb-unit-badge';

        const desc = document.createElement('span');
        const op = ctx.operationalMeta;
        if (op && (op.product || op.balance !== null)) {
            badge.textContent = ctx.unit || ctx.inputKind || 'Número';
            if (op.product) desc.append(`${op.product}${op.balance !== null ? ' · ' : ''}`);
            if (op.balance !== null) {
                desc.append('Saldo: ');
                const bal = document.createElement('b');
                bal.textContent = formatBr(op.balance, ctx.decimals, { trimZeros: true });
                desc.append(bal);
            }
        } else {
            const labelMap = { money: 'Monetário', quantity: 'Quantidade', percent: 'Percentual', integer: 'Inteiro', decimal: 'Decimal' };
            badge.textContent = ctx.unit || labelMap[ctx.inputKind] || 'Número';
            const fieldHint = ctx.label && ctx.label !== 'Campo' ? `${ctx.label} · ` : '';
            desc.textContent = `${fieldHint}${ctx.decimals > 0 ? `Até ${ctx.decimals} casas` : 'Somente inteiros'}`;
        }

        const leftInfo = document.createElement('div');
        leftInfo.className = 'sgc-kb-num-info-main';
        leftInfo.append(badge, desc);
        info.append(leftInfo);

        if (ctx.allowNegative) {
            const signBtn = document.createElement('button');
            signBtn.type = 'button';
            signBtn.className = 'sgc-kb-sign-btn';
            signBtn.setAttribute('aria-label', 'Inverter sinal positivo ou negativo');
            signBtn.title = 'Inverter sinal (±)';
            signBtn.textContent = '±';
            signBtn.addEventListener('pointerdown', (e) => e.preventDefault());
            signBtn.addEventListener('click', () => {
                this._pulse('fn');
                this.onToggleSign?.();
            });
            info.append(signBtn);
        }
        wrap.append(info);

        if (Number.isFinite(ctx.min) && Number.isFinite(ctx.max) && ctx.max > ctx.min) {
            const sliderWrap = document.createElement('div');
            sliderWrap.className = 'sgc-kb-slider-wrap';
            const slider = document.createElement('input');
            slider.type = 'range';
            slider.className = 'sgc-kb-slider';
            slider.min = String(ctx.min);
            slider.max = String(ctx.max);
            slider.step = String(ctx.step || 1);
            slider.value = String(ctx.element?.value || ctx.min);
            slider.addEventListener('input', () => this.onSetValue?.(slider.value));
            sliderWrap.append(document.createTextNode(String(ctx.min)), slider, document.createTextNode(String(ctx.max)));
            wrap.append(sliderWrap);
        }

        const grid = document.createElement('div');
        grid.className = 'sgc-kb-num-grid';
        const step = (delta) => {
            const el = ctx.element;
            if (!el) return;
            const cur = Number(String(el.value || '0').replace(',', '.')) || 0;
            let next = Number((cur + delta).toFixed(ctx.decimals || 0));
            if (Number.isFinite(ctx.min)) next = Math.max(ctx.min, next);
            if (Number.isFinite(ctx.max)) next = Math.min(ctx.max, next);
            this.onSetValue?.(String(next));
        };

        const padKeys = [
            { l: '7', popup: true, fn: () => this.onInsertText?.('7') },
            { l: '8', popup: true, fn: () => this.onInsertText?.('8') },
            { l: '9', popup: true, fn: () => this.onInsertText?.('9') },
            { l: '', icon: KB_ICONS.backspace, c: 'is-fn is-backspace', aria: 'Apagar', repeat: true, kind: 'fn', fn: () => this.onBackspace?.() },
            { l: '4', popup: true, fn: () => this.onInsertText?.('4') },
            { l: '5', popup: true, fn: () => this.onInsertText?.('5') },
            { l: '6', popup: true, fn: () => this.onInsertText?.('6') },
            { l: '+1', c: 'is-fn', kind: 'fn', fn: () => step(1) },
            { l: '1', popup: true, fn: () => this.onInsertText?.('1') },
            { l: '2', popup: true, fn: () => this.onInsertText?.('2') },
            { l: '3', popup: true, fn: () => this.onInsertText?.('3') },
            { l: '−1', c: 'is-fn', kind: 'fn', fn: () => step(-1) },
            { l: 'C', c: 'is-fn', aria: 'Limpar', kind: 'fn', fn: () => this.onClear?.() },
            { l: '0', popup: true, fn: () => this.onInsertText?.('0') },
            { l: ctx.decimals > 0 ? ',' : '00', c: ctx.decimals > 0 ? '' : 'is-fn', popup: ctx.decimals > 0, fn: () => this.onInsertText?.(ctx.decimals > 0 ? ',' : '00') },
            { l: '', icon: KB_ICONS.check, c: 'is-enter', aria: 'Confirmar', kind: 'done', fn: () => this.onClose?.(true) },
        ];

        padKeys.forEach((def) => {
            grid.append(this._makeKey(def.l, {
                icon: def.icon || null,
                className: def.c || '',
                ariaLabel: def.aria || null,
                repeat: Boolean(def.repeat),
                popup: Boolean(def.popup),
                kind: def.kind || 'key',
                onPress: def.fn,
            }));
        });

        wrap.append(grid);
        this.body.replaceChildren(wrap);
        this._notifyHeight();
    }

    destroy() {
        this.keyInput.destroy();
        this._hideKeyPopup();
        this._closeAccentPopup();
        this.keyPopup.remove();
        this.accentPopup.remove();
        this.root.remove();
    }
}
