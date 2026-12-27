/**
 * SGC Keyboard — MobileKeyboard
 * Teclado virtual completo PT-BR (QWERTY + acentos + símbolos + numérico especializado + slider
 * + calculadora e 8 gadgets). Usa preventDefault() em pointerdown para nunca roubar o foco do campo.
 */
import { GadgetsSuite } from '../gadgets/index.js';
import { formatBr } from '../calculator-engine.js';

const QWERTY_ROWS = [
    ['q', 'w', 'e', 'r', 't', 'y', 'u', 'i', 'o', 'p'],
    ['a', 's', 'd', 'f', 'g', 'h', 'j', 'k', 'l', 'ç'],
    ['z', 'x', 'c', 'v', 'b', 'n', 'm'],
];

const SYMBOL_ROWS = [
    ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'],
    ['-', '/', ':', ';', '(', ')', '$', '&', '@', '"'],
    ['.', ',', '?', '!', "'", '+', '%', '=', '#'],
];

const ACCENT_ROW = ['á', 'é', 'í', 'ó', 'ú', 'â', 'ê', 'ô', 'ã', 'õ'];

export class MobileKeyboard {
    constructor({ storage, onInsertText, onToggleSign, onBackspace, onMoveCursor, onSetValue, onClear, onApplySuggestion, onDismissSuggestion, onUseNative, onClose, onEnter, getContext }) {
        this.storage = storage;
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

        this.visible = false;
        this.minimized = false;
        this.mode = 'text'; // 'text' | 'numeric' | 'calc'
        this.layer = 'alpha'; // 'alpha' | 'symbols'
        this.shift = false;
        this.caps = false;
        this.lastShiftTap = 0;
        this.holdTimer = null;
        this.holdInterval = null;

        this.root = document.createElement('section');
        this.root.className = 'sgc-kb-root sgc-kb-mobile';
        this.root.setAttribute('role', 'region');
        this.root.setAttribute('aria-label', 'Teclado inteligente SGC');
        this.root.hidden = true;

        this.gadgets = new GadgetsSuite({
            storage: this.storage,
            getContext: this.getContext,
            onInsert: (formatted) => {
                this.onSetValue?.(formatted, { dispatchChange: true });
                this.setMode(this.getContext()?.isNumeric ? 'numeric' : 'text');
            },
            onClose: () => this.setMode(this.getContext()?.isNumeric ? 'numeric' : 'text'),
        });

        this._build();
    }

    _vibrate() {
        try {
            if (this.storage?.getPrefs()?.haptics && typeof navigator !== 'undefined' && navigator.vibrate) {
                navigator.vibrate(7);
            }
        } catch {}
    }

    _build() {
        // Barra de sugestões prioritárias (até 3)
        this.suggestBar = document.createElement('div');
        this.suggestBar.className = 'sgc-kb-suggest-bar';

        // Barra de ferramentas / modos
        this.toolbar = document.createElement('div');
        this.toolbar.className = 'sgc-kb-toolbar';
        this.toolbar.innerHTML = `
            <div class="sgc-kb-modes">
                <button type="button" class="sgc-kb-mode-btn" data-mode="text">ABC</button>
                <button type="button" class="sgc-kb-mode-btn" data-mode="numeric">123</button>
                <button type="button" class="sgc-kb-mode-btn" data-mode="calc"><i class="ph-fill ph-calculator" aria-hidden="true"></i> Calc</button>
            </div>
            <div class="sgc-kb-actions">
                <button type="button" class="sgc-kb-icon-btn" data-action="native" title="Usar teclado do sistema" aria-label="Usar teclado do sistema"><i class="ph ph-keyboard" aria-hidden="true"></i></button>
                <button type="button" class="sgc-kb-icon-btn" data-action="minimize" title="Minimizar" aria-label="Minimizar teclado"><i class="ph ph-caret-down" aria-hidden="true"></i></button>
                <button type="button" class="sgc-kb-icon-btn is-done" data-action="done" title="Concluir" aria-label="Concluir"><i class="ph ph-check" aria-hidden="true"></i></button>
            </div>
        `;

        this.toolbar.querySelectorAll('button').forEach((btn) => {
            btn.addEventListener('pointerdown', (e) => e.preventDefault());
        });
        this.toolbar.querySelectorAll('[data-mode]').forEach((btn) => {
            btn.addEventListener('click', () => {
                this._vibrate();
                this.setMode(btn.dataset.mode);
            });
        });
        this.toolbar.querySelector('[data-action="native"]').addEventListener('click', () => {
            this._vibrate();
            this.onUseNative?.();
        });
        this.toolbar.querySelector('[data-action="minimize"]').addEventListener('click', () => {
            this._vibrate();
            this.toggleMinimize();
        });
        this.toolbar.querySelector('[data-action="done"]').addEventListener('click', () => {
            this._vibrate();
            this.onClose?.(true);
        });

        this.body = document.createElement('div');
        this.body.className = 'sgc-kb-body';

        this.root.append(this.suggestBar, this.toolbar, this.body);
        document.body.append(this.root);
    }

    open(ctx) {
        this.visible = true;
        this.minimized = false;
        this.root.classList.remove('is-minimized');
        this.root.hidden = false;
        this.mode = ctx?.defaultKeyboardMode || 'text';
        this.layer = 'alpha';
        this.shift = false;
        this._renderBody();
        this._syncModeButtons();
    }

    close() {
        this._stopHold();
        this.visible = false;
        this.root.hidden = true;
    }

    toggleMinimize() {
        this.minimized = !this.minimized;
        this.root.classList.toggle('is-minimized', this.minimized);
        const icon = this.toolbar.querySelector('[data-action="minimize"] i');
        if (icon) icon.className = this.minimized ? 'ph ph-caret-up' : 'ph ph-caret-down';
    }

    setMode(mode) {
        this.mode = mode;
        this.minimized = false;
        this.root.classList.remove('is-minimized');
        if (mode === 'calc') {
            this.gadgets.setTab('calculator');
            this.gadgets.seedFromContext();
        }
        this._renderBody();
        this._syncModeButtons();
    }

    getHeight() {
        if (!this.visible) return 0;
        return this.root.offsetHeight || (this.minimized ? 52 : 308);
    }

    _syncModeButtons() {
        this.toolbar.querySelectorAll('[data-mode]').forEach((btn) => {
            btn.classList.toggle('is-active', btn.dataset.mode === this.mode);
        });
    }

    renderSuggestions(items = []) {
        const top = (items || []).slice(0, 3);
        if (!top.length || this.mode !== 'text') {
            this.suggestBar.innerHTML = '';
            this.suggestBar.hidden = true;
            return;
        }
        this.suggestBar.hidden = false;
        const frag = document.createDocumentFragment();
        top.forEach((item) => {
            const chip = document.createElement('div');
            chip.className = 'sgc-kb-sug-chip';
            if (item.category === 'Correção') chip.classList.add('is-correction');

            const mainBtn = document.createElement('button');
            mainBtn.type = 'button';
            mainBtn.className = 'sgc-kb-sug-main';
            mainBtn.textContent = item.label || item.value;
            if (item.meta) {
                const meta = document.createElement('small');
                meta.textContent = item.meta;
                mainBtn.append(' ', meta);
            }
            mainBtn.addEventListener('pointerdown', (e) => e.preventDefault());
            mainBtn.addEventListener('click', () => {
                this._vibrate();
                this.onApplySuggestion?.(item);
            });

            const closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.className = 'sgc-kb-sug-dismiss';
            closeBtn.setAttribute('aria-label', `Descartar ${item.label || item.value}`);
            closeBtn.textContent = '×';
            closeBtn.addEventListener('pointerdown', (e) => e.preventDefault());
            closeBtn.addEventListener('click', () => this.onDismissSuggestion?.(item));

            chip.append(mainBtn, closeBtn);
            frag.append(chip);
        });
        this.suggestBar.replaceChildren(frag);
    }

    _startHold(action) {
        this._stopHold();
        action();
        this.holdTimer = setTimeout(() => {
            this.holdInterval = setInterval(action, 65);
        }, 380);
    }

    _stopHold() {
        clearTimeout(this.holdTimer);
        clearInterval(this.holdInterval);
        this.holdTimer = null;
        this.holdInterval = null;
    }

    _makeKey(label, { className = '', onPress, ariaLabel = null, repeat = false } = {}) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = `sgc-kb-key ${className}`.trim();
        btn.textContent = label;
        if (ariaLabel) btn.setAttribute('aria-label', ariaLabel);

        btn.addEventListener('pointerdown', (e) => {
            e.preventDefault();
            this._vibrate();
            if (repeat) this._startHold(() => onPress?.());
        });
        if (repeat) {
            ['pointerup', 'pointerleave', 'pointercancel'].forEach((ev) => {
                btn.addEventListener(ev, () => this._stopHold());
            });
        } else {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                onPress?.();
            });
        }
        return btn;
    }

    _renderBody() {
        if (this.mode === 'numeric') {
            this.suggestBar.hidden = true;
            this._renderNumeric();
        } else if (this.mode === 'calc') {
            this.suggestBar.hidden = true;
            this.body.replaceChildren(this.gadgets.el);
            this.gadgets.syncContext();
        } else {
            this._renderText();
        }
    }

    _renderText() {
        const wrap = document.createElement('div');
        wrap.className = 'sgc-kb-text-pad';

        // Barra rápida de acentos em português
        if (this.layer === 'alpha') {
            const accentRow = document.createElement('div');
            accentRow.className = 'sgc-kb-accent-row';
            ACCENT_ROW.forEach((ch) => {
                const out = (this.shift || this.caps) ? ch.toUpperCase() : ch;
                accentRow.append(this._makeKey(out, {
                    className: 'is-accent',
                    onPress: () => this._typeChar(out),
                }));
            });
            wrap.append(accentRow);
        }

        const rows = this.layer === 'alpha' ? QWERTY_ROWS : SYMBOL_ROWS;
        rows.forEach((chars, rowIdx) => {
            const row = document.createElement('div');
            row.className = `sgc-kb-row is-row-${rowIdx}`;

            if (rowIdx === 2 && this.layer === 'alpha') {
                const shiftBtn = this._makeKey(this.caps ? '⇪' : '⇧', {
                    className: `is-fn is-shift ${(this.shift || this.caps) ? 'is-active' : ''}`,
                    ariaLabel: this.caps ? 'Caps Lock ativo' : 'Maiúsculas',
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
                        this._renderText();
                    },
                });
                row.append(shiftBtn);
            }

            chars.forEach((ch) => {
                const out = (this.layer === 'alpha' && (this.shift || this.caps)) ? ch.toUpperCase() : ch;
                row.append(this._makeKey(out, {
                    onPress: () => this._typeChar(out),
                }));
            });

            if (rowIdx === 2) {
                row.append(this._makeKey('⌫', {
                    className: 'is-fn is-backspace',
                    ariaLabel: 'Apagar',
                    repeat: true,
                    onPress: () => this.onBackspace?.(),
                }));
            }

            wrap.append(row);
        });

        // Linha inferior: símbolos, setas cursor, espaço, ponto e concluir
        const bottom = document.createElement('div');
        bottom.className = 'sgc-kb-row is-bottom';
        bottom.append(
            this._makeKey(this.layer === 'alpha' ? '#+=' : 'ABC', {
                className: 'is-fn',
                onPress: () => {
                    this.layer = this.layer === 'alpha' ? 'symbols' : 'alpha';
                    this._renderText();
                },
            }),
            this._makeKey('←', { className: 'is-fn is-cursor', ariaLabel: 'Cursor à esquerda', repeat: true, onPress: () => this.onMoveCursor?.(-1) }),
            this._makeKey('espaço', { className: 'is-space', onPress: () => this.onInsertText?.(' ') }),
            this._makeKey('→', { className: 'is-fn is-cursor', ariaLabel: 'Cursor à direita', repeat: true, onPress: () => this.onMoveCursor?.(1) }),
            this._makeKey('.', { className: 'is-fn', onPress: () => this.onInsertText?.('.') }),
            this._makeKey('↵', { className: 'is-enter', ariaLabel: 'Confirmar', onPress: () => this.onEnter?.() })
        );
        wrap.append(bottom);

        this.body.replaceChildren(wrap);
    }

    _typeChar(ch) {
        this.onInsertText?.(ch);
        if (this.shift && !this.caps) {
            this.shift = false;
            this._renderText();
        }
    }

    _renderNumeric() {
        const ctx = this.getContext() || {};
        const wrap = document.createElement('div');
        wrap.className = 'sgc-kb-num-pad';

        // Barra informativa: unidade, precisão, sinal e contexto operacional (segura contra XSS)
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
            desc.textContent = ctx.decimals > 0 ? `Até ${ctx.decimals} casas decimais` : 'Somente inteiros';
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
                this._vibrate();
                this.onToggleSign?.();
            });
            info.append(signBtn);
        }
        wrap.append(info);

        // Slider automático quando min e max finitos existem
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
            { l: '7', fn: () => this.onInsertText?.('7') },
            { l: '8', fn: () => this.onInsertText?.('8') },
            { l: '9', fn: () => this.onInsertText?.('9') },
            { l: '⌫', c: 'is-fn', aria: 'Apagar', repeat: true, fn: () => this.onBackspace?.() },
            { l: '4', fn: () => this.onInsertText?.('4') },
            { l: '5', fn: () => this.onInsertText?.('5') },
            { l: '6', fn: () => this.onInsertText?.('6') },
            { l: '+1', c: 'is-fn', fn: () => step(1) },
            { l: '1', fn: () => this.onInsertText?.('1') },
            { l: '2', fn: () => this.onInsertText?.('2') },
            { l: '3', fn: () => this.onInsertText?.('3') },
            { l: '−1', c: 'is-fn', fn: () => step(-1) },
            { l: 'C', c: 'is-fn', aria: 'Limpar', fn: () => this.onClear?.() },
            { l: '0', fn: () => this.onInsertText?.('0') },
            { l: ctx.decimals > 0 ? ',' : '00', c: ctx.decimals > 0 ? '' : 'is-fn', fn: () => this.onInsertText?.(ctx.decimals > 0 ? ',' : '00') },
            { l: '✓', c: 'is-enter', aria: 'Confirmar', fn: () => this.onClose?.(true) },
        ];

        padKeys.forEach((def) => {
            grid.append(this._makeKey(def.l, {
                className: def.c || '',
                ariaLabel: def.aria || null,
                repeat: Boolean(def.repeat),
                onPress: def.fn,
            }));
        });

        wrap.append(grid);
        this.body.replaceChildren(wrap);
    }

    destroy() {
        this._stopHold();
        this.root.remove();
    }
}
