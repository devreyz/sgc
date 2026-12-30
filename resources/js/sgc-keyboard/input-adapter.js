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

/**
 * Calcula o scrollTop ideal para deixar o campo em foco posicionado
 * ~80px abaixo do header fixo, sem ficar escondido atrás do teclado virtual.
 * Retorna null quando o campo já está bem posicionado (evita micro-jitter).
 */
export function computeKeyboardTargetScroll({
    currentScrollTop = 0,
    elementTop = 0,
    elementBottom = 0,
    viewportHeight = 800,
    keyboardHeight = 310,
    headerBottom = 0,
    offsetBelowHeader = 80,
    forceAlign = false,
} = {}) {
    const safeHeader = Math.max(0, Number(headerBottom) || 0);
    const safeKb = Math.max(0, Number(keyboardHeight) || 0);
    const safeOffset = Math.max(12, Number(offsetBelowHeader) || 80);
    const visibleBottom = Math.max(safeHeader + 48, viewportHeight - safeKb - 16);
    const elementHeight = Math.max(0, elementBottom - elementTop);

    let desiredTop = safeHeader + safeOffset;
    if (desiredTop + elementHeight > visibleBottom) {
        desiredTop = Math.max(safeHeader + 12, visibleBottom - elementHeight);
    }

    const needsScroll = forceAlign
        ? Math.abs(elementTop - desiredTop) > 12
        : (elementTop < safeHeader + 16 || elementBottom > visibleBottom || elementTop > desiredTop + 48);

    if (!needsScroll) return null;

    const target = Math.max(0, Math.round(currentScrollTop + (elementTop - desiredTop)));
    if (Math.abs(target - currentScrollTop) <= 4) return null;
    return target;
}

export class InputAdapter {
    constructor() {
        this.armedElements = new Set();
        this.activeElement = null;
        this.activeOverlay = null;
        this.activeSheet = null;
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
        const maxLen = Number(el.maxLength);
        let nextChunk = chunk;
        if (Number.isFinite(maxLen) && maxLen > 0) {
            const remaining = Math.max(0, maxLen - (val.length - Math.max(0, end - start)));
            if (remaining <= 0) return;
            if (nextChunk.length > remaining) nextChunk = nextChunk.slice(0, remaining);
        }
        const next = val.slice(0, start) + nextChunk + val.slice(end);
        this.setValue(el, next, { cursorPos: start + nextChunk.length });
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

    armElement(el) {
        if (!el || typeof el.setAttribute !== 'function') return;
        if (!el.hasAttribute('data-sgc-orig-inputmode')) {
            const currentIm = el.getAttribute('inputmode');
            el.setAttribute('data-sgc-orig-inputmode', currentIm === null ? '__none__' : currentIm);
        }
        if (!el.hasAttribute('data-sgc-orig-vkp')) {
            const currentVkp = el.getAttribute('virtualkeyboardpolicy');
            el.setAttribute('data-sgc-orig-vkp', currentVkp === null ? '__none__' : currentVkp);
        }
        if (!el.readOnly || el.hasAttribute('data-sgc-kb-readonly')) {
            el.setAttribute('data-sgc-kb-readonly', '1');
            el.setAttribute('readonly', '');
            try {
                el.readOnly = true;
            } catch {}
        }
        el.setAttribute('inputmode', 'none');
        el.setAttribute('virtualkeyboardpolicy', 'manual');
        this.armedElements.add(el);
    }

    disarmElement(el) {
        if (!el || typeof el.removeAttribute !== 'function') return;
        if (el.hasAttribute('data-sgc-kb-readonly')) {
            el.removeAttribute('data-sgc-kb-readonly');
            el.removeAttribute('readonly');
            try {
                el.readOnly = false;
            } catch {}
        }
        if (el.hasAttribute('data-sgc-kb-active')) {
            el.removeAttribute('data-sgc-kb-active');
        }
        if (this.activeElement === el) {
            this.activeElement = null;
        }
        if (el.hasAttribute('data-sgc-orig-inputmode')) {
            const orig = el.getAttribute('data-sgc-orig-inputmode');
            if (orig === '__none__') el.removeAttribute('inputmode');
            else el.setAttribute('inputmode', orig);
            el.removeAttribute('data-sgc-orig-inputmode');
        }
        if (el.hasAttribute('data-sgc-orig-vkp')) {
            const origVkp = el.getAttribute('data-sgc-orig-vkp');
            if (origVkp === '__none__') el.removeAttribute('virtualkeyboardpolicy');
            else el.setAttribute('virtualkeyboardpolicy', origVkp);
            el.removeAttribute('data-sgc-orig-vkp');
        }
        this.armedElements.delete(el);
    }

    armTree(root, predicate = null) {
        if (!root || typeof root.querySelectorAll !== 'function') return;
        const selector = 'input, textarea';
        const matchesPredicate = (el) => (typeof predicate === 'function' ? Boolean(predicate(el)) : true);
        if (typeof root.matches === 'function' && root.matches(selector) && matchesPredicate(root)) {
            this.armElement(root);
        }
        root.querySelectorAll(selector).forEach((el) => {
            if (matchesPredicate(el)) {
                this.armElement(el);
            } else if (this.armedElements.has(el) || el.hasAttribute('data-sgc-orig-inputmode')) {
                this.disarmElement(el);
            }
        });
    }

    disarmTree(root) {
        if (!root || typeof root.querySelectorAll !== 'function') return;
        if (typeof root.matches === 'function' && root.matches('[data-sgc-orig-inputmode], [data-sgc-orig-vkp], [data-sgc-kb-readonly]')) {
            this.disarmElement(root);
        }
        root.querySelectorAll('[data-sgc-orig-inputmode], [data-sgc-orig-vkp], [data-sgc-kb-readonly]').forEach((el) => {
            this.disarmElement(el);
        });
    }

    setActiveField(el) {
        if (this.activeElement && this.activeElement !== el) {
            this.clearActiveField();
        }
        if (!el || typeof el.setAttribute !== 'function') return;
        el.setAttribute('data-sgc-kb-active', '1');
        this.activeElement = el;
    }

    clearActiveField() {
        if (!this.activeElement) return;
        if (typeof this.activeElement.removeAttribute === 'function') {
            this.activeElement.removeAttribute('data-sgc-kb-active');
        }
        this.activeElement = null;
    }

    disarmAll() {
        this.clearActiveField();
        for (const el of Array.from(this.armedElements)) {
            this.disarmElement(el);
        }
        if (typeof document !== 'undefined' && typeof document.querySelectorAll === 'function') {
            document.querySelectorAll('[data-sgc-orig-inputmode], [data-sgc-orig-vkp], [data-sgc-kb-readonly]').forEach((el) => {
                this.disarmElement(el);
            });
        }
        this.armedElements.clear();
    }

    hideVirtualKeyboardApi() {
        try {
            if (typeof navigator !== 'undefined' && navigator.virtualKeyboard && typeof navigator.virtualKeyboard.hide === 'function') {
                navigator.virtualKeyboard.hide();
            }
        } catch {}
    }

    suppressNativeIme(el) {
        this.armElement(el);
    }

    restoreNativeIme(el = null) {
        if (el) {
            this.disarmElement(el);
            return;
        }
        this.disarmAll();
    }

    attachOverlayContext(el) {
        this.clearOverlayContext();
        if (!el) return { inOverlay: false, container: null };

        const knownOverlaySelector = 'dialog[open], [role="dialog"], [role="alertdialog"], .campo-overlay, .sgc-ui-popover.is-sheet, .modal-overlay, .pr-overlay, .pam-modal, #dm-overlay, #em-overlay, #delivery-notes-overlay, #dqa-overlay, .dr-modal, .dist-summary-overlay';
        const knownSheetSelector = '.campo-modal-card, .campo-sheet, .modal-box, .pr-sheet, .pam-modal-card, .dm-box, .em-box, .delivery-notes-box, .dqa-box, .dr-panel, .dist-summary-box';

        let overlay = typeof el.closest === 'function' ? el.closest(knownOverlaySelector) : null;
        let sheet = typeof el.closest === 'function' ? el.closest(knownSheetSelector) : null;

        // Fallback genérico para overlays/sheets customizados com position: fixed
        if (!overlay && !sheet && typeof window !== 'undefined' && typeof window.getComputedStyle === 'function') {
            let cur = el.parentElement;
            while (cur && cur !== document.body && cur !== document.documentElement) {
                if (!cur.classList?.contains('sgc-kb-root')) {
                    try {
                        const cs = window.getComputedStyle(cur);
                        if (cs.position === 'fixed') {
                            const rect = cur.getBoundingClientRect();
                            const isFullscreen = rect.width >= window.innerWidth * 0.92 && rect.height >= window.innerHeight * 0.8;
                            if (isFullscreen) {
                                overlay = cur;
                            } else {
                                sheet = cur;
                            }
                            break;
                        }
                    } catch {}
                }
                cur = cur.parentElement;
            }
        }

        if (overlay && overlay.tagName !== 'DIALOG') {
            overlay.setAttribute?.('data-sgc-kb-overlay', '1');
            this.activeOverlay = overlay;
            if (!sheet && overlay.children?.length) {
                for (const child of Array.from(overlay.children)) {
                    if (typeof child.contains === 'function' && child.contains(el)) {
                        sheet = child;
                        break;
                    }
                }
            }
        }

        if (sheet && sheet !== overlay && sheet.tagName !== 'DIALOG') {
            sheet.setAttribute?.('data-sgc-kb-sheet', '1');
            this.activeSheet = sheet;
        }

        const container = overlay || sheet || null;
        return { inOverlay: Boolean(container), container };
    }

    clearOverlayContext() {
        if (this.activeOverlay) {
            this.activeOverlay.removeAttribute?.('data-sgc-kb-overlay');
            this.activeOverlay = null;
        }
        if (this.activeSheet) {
            this.activeSheet.removeAttribute?.('data-sgc-kb-sheet');
            this.activeSheet = null;
        }
    }

    _getHeaderBottom() {
        if (typeof document === 'undefined' || typeof window === 'undefined') return 0;
        const header = document.querySelector?.('.app-header, .topbar');
        if (header && typeof header.getBoundingClientRect === 'function') {
            const rect = header.getBoundingClientRect();
            if (rect.height > 0 && rect.bottom > 0 && rect.top <= 4) {
                return Math.ceil(rect.bottom);
            }
        }
        try {
            const raw = window.getComputedStyle?.(document.documentElement)?.getPropertyValue('--app-header-rendered-height');
            const parsed = parseFloat(raw);
            if (Number.isFinite(parsed) && parsed > 0) return Math.ceil(parsed);
        } catch {}
        return 0;
    }

    _findOverlayScrollContainer(el, boundary) {
        if (!el || typeof window === 'undefined' || typeof window.getComputedStyle !== 'function') return null;
        const preferred = typeof el.closest === 'function'
            ? el.closest('.campo-modal-body, .dialog-body, .modal-body, .pr-sheet-body, .dm-body, .em-body')
            : null;
        if (preferred && (!boundary || boundary.contains(preferred)) && preferred.scrollHeight > preferred.clientHeight + 2) {
            return preferred;
        }
        let cur = el.parentElement;
        while (cur && cur !== document.body && cur !== document.documentElement) {
            try {
                const cs = window.getComputedStyle(cur);
                if ((cs.overflowY === 'auto' || cs.overflowY === 'scroll') && cur.scrollHeight > cur.clientHeight + 2) {
                    return cur;
                }
            } catch {}
            if (cur === boundary) break;
            cur = cur.parentElement;
        }
        return null;
    }

    ensureVisible(el, keyboardHeight = 310, options = {}) {
        if (!el || !el.isConnected) return;
        const { reason = 'open', offsetBelowHeader = 80 } = options || {};
        const forceAlign = reason === 'open';
        const { inOverlay, container: overlayContainer } = this.attachOverlayContext(el);

        if (inOverlay) {
            this.clearPadding(false);
            const scrollBox = this._findOverlayScrollContainer(el, overlayContainer);
            requestAnimationFrame(() => {
                try {
                    if (scrollBox) {
                        const boxRect = scrollBox.getBoundingClientRect();
                        const elRect = el.getBoundingClientRect();
                        const relTop = elRect.top - boxRect.top;
                        const desiredOffset = Math.min(36, Math.max(12, Math.round(boxRect.height * 0.14)));
                        const needsScroll = forceAlign
                            ? Math.abs(relTop - desiredOffset) > 12
                            : (relTop < 8 || elRect.bottom > boxRect.bottom - 12 || relTop > desiredOffset + 48);
                        if (needsScroll) {
                            const nextTop = Math.max(0, Math.round(scrollBox.scrollTop + relTop - desiredOffset));
                            if (typeof scrollBox.scrollTo === 'function') {
                                scrollBox.scrollTo({ top: nextTop, behavior: 'smooth' });
                            } else {
                                scrollBox.scrollTop = nextTop;
                            }
                        }
                    } else {
                        el.scrollIntoView({ block: 'start', behavior: 'smooth' });
                    }
                } catch {}
            });
            return;
        }

        const container = document.body;
        if (this.paddedContainer && this.paddedContainer !== container) {
            this.clearPadding(false);
        }
        if (!this.paddedContainer) {
            this.paddedContainer = container;
            this.previousPadding = container.style.paddingBottom || '';
        }
        const viewportHeight = window.innerHeight || document.documentElement?.clientHeight || 800;
        container.style.paddingBottom = `${Math.max(320, keyboardHeight + Math.round(viewportHeight * 0.45))}px`;

        requestAnimationFrame(() => {
            try {
                if (!el.isConnected) return;
                const rect = el.getBoundingClientRect();
                const currentScrollTop = window.scrollY || document.documentElement?.scrollTop || 0;
                const headerBottom = this._getHeaderBottom();
                const targetTop = computeKeyboardTargetScroll({
                    currentScrollTop,
                    elementTop: rect.top,
                    elementBottom: rect.bottom,
                    viewportHeight,
                    keyboardHeight,
                    headerBottom,
                    offsetBelowHeader,
                    forceAlign,
                });
                if (targetTop !== null) {
                    if (typeof window.scrollTo === 'function') {
                        window.scrollTo({ top: targetTop, behavior: 'smooth' });
                    } else {
                        document.documentElement.scrollTop = targetTop;
                    }
                }
            } catch {}
        });
    }

    clearPadding(clearOverlay = true) {
        if (clearOverlay) {
            this.clearOverlayContext();
        }
        if (!this.paddedContainer) return;
        this.paddedContainer.style.paddingBottom = this.previousPadding;
        this.paddedContainer = null;
        this.previousPadding = '';
    }
}
