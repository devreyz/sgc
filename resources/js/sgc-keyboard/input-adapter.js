/**
 * SGC Keyboard — InputAdapter
 * Compatível com inputs nativos, textareas, number, Livewire, Alpine.js e modais dinâmicos.
 * Controla supressão segura do teclado nativo no mobile (inputmode="none") e rolagem do campo ativo.
 */
import { getWordBounds } from './autocomplete-engine.js';

const nativeInputValueSetter = typeof HTMLInputElement !== 'undefined'
    ? Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set
    : null;
const nativeTextareaValueSetter = typeof HTMLTextAreaElement !== 'undefined'
    ? Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value')?.set
    : null;

function supportsSelection(el) {
    if (!el) return false;
    if (el.tagName === 'TEXTAREA') return true;
    if (el.tagName !== 'INPUT') return false;
    const type = (el.type || 'text').toLowerCase();
    return ['text', 'search', 'url', 'tel', 'password'].includes(type);
}

export class InputAdapter {
    constructor() {
        this.suppressedElement = null;
        this.paddedContainer = null;
        this.previousPadding = '';
        this.pendingDecimal = new WeakMap();
        this.pendingSign = new WeakMap();
    }

    getValue(el) {
        return String(el?.value ?? '');
    }

    setValue(el, rawValue, { dispatchChange = false, cursorPos = null } = {}) {
        if (!el || !el.isConnected) return;

        this.pendingDecimal.delete(el);
        this.pendingSign.delete(el);

        let value = String(rawValue ?? '');
        // Para <input type="number">, o DOM exige ponto decimal (nunca vírgula)
        if (el.tagName === 'INPUT' && (el.type || '').toLowerCase() === 'number') {
            value = value.replace(',', '.');
            // Remove múltiplos pontos ou caracteres inválidos
            value = value.replace(/[^0-9.\-]/g, '');
        }

        const setter = el.tagName === 'TEXTAREA' ? nativeTextareaValueSetter : nativeInputValueSetter;
        if (setter) {
            setter.call(el, value);
        } else {
            el.value = value;
        }

        if (cursorPos !== null && supportsSelection(el)) {
            try {
                const pos = Math.max(0, Math.min(value.length, cursorPos));
                el.setSelectionRange(pos, pos);
            } catch {}
        }

        // Dispara InputEvent + change compatíveis com Alpine.js, Livewire e vanilla JS
        try {
            el.dispatchEvent(new InputEvent('input', { bubbles: true, cancelable: false, data: value }));
        } catch {
            el.dispatchEvent(new Event('input', { bubbles: true }));
        }

        if (dispatchChange) {
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    getCursor(el) {
        const val = this.getValue(el);
        if (!supportsSelection(el)) {
            return { start: val.length, end: val.length };
        }
        try {
            return {
                start: el.selectionStart ?? val.length,
                end: el.selectionEnd ?? val.length,
            };
        } catch {
            return { start: val.length, end: val.length };
        }
    }

    getWordAtCursor(el) {
        const val = this.getValue(el);
        const { start } = this.getCursor(el);
        return getWordBounds(val, start);
    }

    insertText(el, text, { maxDecimals = null, allowNegative = true } = {}) {
        if (!el || !el.isConnected) return;
        const val = this.getValue(el);
        const isNumber = el.tagName === 'INPUT' && (el.type || '').toLowerCase() === 'number';

        if (isNumber) {
            let chunk = String(text);
            if (chunk === ',') chunk = '.';
            if (chunk === '.') {
                if (maxDecimals === 0 || val.includes('.')) return;
                this.pendingDecimal.set(el, true);
                return;
            }
            if (chunk === '-') {
                if (!allowNegative) return;
                this.toggleSign(el);
                return;
            }
            if (!/^[0-9]+$/.test(chunk)) return;

            let next;
            if (this.pendingDecimal.get(el)) {
                const negPrefix = !val && this.pendingSign.get(el) ? '-' : '';
                const base = val === '' || val === '-' ? `${negPrefix}0` : val;
                next = `${base}.${chunk}`;
                this.pendingDecimal.delete(el);
                this.pendingSign.delete(el);
            } else if (this.pendingSign.get(el)) {
                next = `-${chunk}`;
                this.pendingSign.delete(el);
            } else {
                next = val + chunk;
            }

            if (maxDecimals !== null && next.includes('.')) {
                const frac = next.split('.')[1] || '';
                if (frac.length > maxDecimals) return;
            }

            this.setValue(el, next);
            return;
        }

        // Inputs numéricos baseados em texto (ex.: inputmode="decimal")
        const chunk = String(text);
        if (maxDecimals !== null && (chunk === ',' || chunk === '.')) {
            if (maxDecimals === 0 || /[.,]/.test(val)) return;
        }
        if (maxDecimals !== null && maxDecimals >= 0 && /^[0-9]+$/.test(chunk) && /[.,]/.test(val)) {
            const { start, end } = this.getCursor(el);
            const candidate = val.slice(0, start) + chunk + val.slice(end);
            const match = /[.,](\d*)$/.exec(candidate);
            if (match && match[1].length > maxDecimals) return;
        }

        const { start, end } = this.getCursor(el);
        const next = val.slice(0, start) + chunk + val.slice(end);
        this.setValue(el, next, { cursorPos: start + chunk.length });
    }

    hasPendingDecimal(el) {
        return Boolean(el && this.pendingDecimal.get(el));
    }

    toggleSign(el) {
        if (!el || !el.isConnected) return;
        const val = this.getValue(el);
        const isNumber = el.tagName === 'INPUT' && (el.type || '').toLowerCase() === 'number';

        if (!val) {
            if (isNumber) {
                if (this.pendingSign.get(el)) this.pendingSign.delete(el);
                else this.pendingSign.set(el, true);
            } else {
                this.setValue(el, '-', { cursorPos: 1 });
            }
            return;
        }

        if (val.startsWith('-')) {
            this.setValue(el, val.slice(1));
        } else {
            this.setValue(el, `-${val}`);
        }
    }

    backspace(el) {
        if (!el || !el.isConnected) return;
        if (this.pendingDecimal.get(el)) {
            this.pendingDecimal.delete(el);
            return;
        }
        if (this.pendingSign.get(el)) {
            this.pendingSign.delete(el);
            return;
        }
        const val = this.getValue(el);
        if (!val.length) return;

        if (!supportsSelection(el)) {
            this.setValue(el, val.slice(0, -1));
            return;
        }

        const { start, end } = this.getCursor(el);
        if (start !== end) {
            this.setValue(el, val.slice(0, start) + val.slice(end), { cursorPos: start });
        } else if (start > 0) {
            this.setValue(el, val.slice(0, start - 1) + val.slice(end), { cursorPos: start - 1 });
        }
    }

    moveCursor(el, delta) {
        if (!el || !supportsSelection(el)) return;
        const val = this.getValue(el);
        const { start } = this.getCursor(el);
        const next = Math.max(0, Math.min(val.length, start + delta));
        try {
            el.setSelectionRange(next, next);
        } catch {}
    }

    suppressNativeIme(el) {
        if (this.suppressedElement && this.suppressedElement !== el) {
            this.restoreNativeIme(this.suppressedElement);
        }
        if (!el || el.hasAttribute('data-sgc-orig-inputmode')) return;
        const current = el.getAttribute('inputmode');
        el.setAttribute('data-sgc-orig-inputmode', current === null ? '__none__' : current);
        el.setAttribute('inputmode', 'none');
        this.suppressedElement = el;
    }

    restoreNativeIme(el = null) {
        const target = el || this.suppressedElement;
        if (!target) return;
        if (target.hasAttribute('data-sgc-orig-inputmode')) {
            const orig = target.getAttribute('data-sgc-orig-inputmode');
            if (orig === '__none__') target.removeAttribute('inputmode');
            else target.setAttribute('inputmode', orig);
            target.removeAttribute('data-sgc-orig-inputmode');
        }
        if (target === this.suppressedElement) {
            this.suppressedElement = null;
        }
    }

    ensureVisible(el, keyboardHeight = 310) {
        if (!el || !el.isConnected) return;
        const dialog = el.closest('dialog[open]');
        const container = dialog || document.body;

        if (this.paddedContainer && this.paddedContainer !== container) {
            this.clearPadding();
        }
        if (!this.paddedContainer) {
            this.paddedContainer = container;
            this.previousPadding = container.style.paddingBottom || '';
        }
        container.style.paddingBottom = `${Math.max(240, keyboardHeight + 28)}px`;

        requestAnimationFrame(() => {
            try {
                const rect = el.getBoundingClientRect();
                const visibleBottom = window.innerHeight - keyboardHeight - 16;
                if (rect.bottom > visibleBottom || rect.top < 72) {
                    el.scrollIntoView({ block: 'center', behavior: 'smooth' });
                }
            } catch {}
        });
    }

    clearPadding() {
        if (!this.paddedContainer) return;
        this.paddedContainer.style.paddingBottom = this.previousPadding;
        this.paddedContainer = null;
        this.previousPadding = '';
    }
}
