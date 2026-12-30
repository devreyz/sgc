/**
 * SGC Keyboard — DesktopUI
 * Experiência discreta para teclado físico:
 *  - Painel de sugestões contextuais próximo ao campo ativo (mouse + setas + Enter + Escape)
 *  - Botão compacto "Calc · Alt+K" junto a campos numéricos/monetários
 *  - Janela flutuante arrastável da Calculadora + 8 Gadgets controlada pelo teclado físico ou mouse
 */
import { GadgetsSuite } from '../gadgets/index.js';

export class DesktopUI {
    constructor({ storage, onApplySuggestion, onDismissSuggestion, onPinSuggestion, onInsertCalcValue, getContext }) {
        this.storage = storage;
        this.onApplySuggestion = onApplySuggestion;
        this.onDismissSuggestion = onDismissSuggestion;
        this.onPinSuggestion = onPinSuggestion;
        this.onInsertCalcValue = onInsertCalcValue;
        this.getContext = getContext;

        this.suggestions = [];
        this.activeIndex = -1;
        this.suggestOpen = false;
        this.calcOpen = false;
        this.calcMinimized = false;
        this.anchorEl = null;

        this._buildSuggestPopover();
        this._buildCalcTrigger();
        this._buildCalcWindow();
    }

    _buildSuggestPopover() {
        this.suggestEl = document.createElement('div');
        this.suggestEl.className = 'sgc-kb-root sgc-kb-desktop-suggest';
        this.suggestEl.setAttribute('role', 'listbox');
        this.suggestEl.setAttribute('aria-label', 'Sugestões inteligentes');
        this.suggestEl.hidden = true;
        document.body.append(this.suggestEl);
    }

    _buildCalcTrigger() {
        this.calcFab = document.createElement('button');
        this.calcFab.type = 'button';
        this.calcFab.className = 'sgc-kb-root sgc-kb-calc-fab';
        this.calcFab.innerHTML = '<i class="ph-fill ph-calculator" aria-hidden="true"></i><span>Calc</span><kbd>Alt+K</kbd>';
        this.calcFab.title = 'Abrir calculadora SGC (Alt+K)';
        this.calcFab.hidden = true;
        this.calcFab.addEventListener('pointerdown', (e) => e.preventDefault());
        this.calcFab.addEventListener('click', () => this.toggleCalc());
        document.body.append(this.calcFab);
    }

    _buildCalcWindow() {
        this.calcWin = document.createElement('aside');
        this.calcWin.className = 'sgc-kb-root sgc-kb-desktop-calc';
        this.calcWin.setAttribute('role', 'dialog');
        this.calcWin.setAttribute('aria-label', 'Calculadora SGC');
        this.calcWin.tabIndex = -1;
        this.calcWin.hidden = true;

        const head = document.createElement('header');
        head.className = 'sgc-kb-calc-win-head';
        head.innerHTML = `
            <span class="sgc-kb-calc-win-title"><i class="ph-fill ph-calculator" aria-hidden="true"></i> Calculadora SGC <kbd>Alt+K</kbd></span>
            <div class="sgc-kb-calc-win-actions">
                <button type="button" class="sgc-kb-icon-btn" data-calc-min aria-label="Minimizar" title="Minimizar"><i class="ph ph-minus" aria-hidden="true"></i></button>
                <button type="button" class="sgc-kb-icon-btn" data-calc-close aria-label="Fechar" title="Fechar (Esc)"><i class="ph ph-x" aria-hidden="true"></i></button>
            </div>
        `;

        head.querySelector('[data-calc-min]').addEventListener('click', () => {
            this.calcMinimized = !this.calcMinimized;
            this.calcWin.classList.toggle('is-minimized', this.calcMinimized);
        });
        head.querySelector('[data-calc-close]').addEventListener('click', () => this.closeCalc());

        // Arrastar janela pelo cabeçalho
        let drag = null;
        head.addEventListener('pointerdown', (e) => {
            if (e.target.closest('button')) return;
            const rect = this.calcWin.getBoundingClientRect();
            drag = { dx: e.clientX - rect.left, dy: e.clientY - rect.top };
            head.setPointerCapture?.(e.pointerId);
        });
        head.addEventListener('pointermove', (e) => {
            if (!drag) return;
            const maxLeft = Math.max(8, window.innerWidth - this.calcWin.offsetWidth - 8);
            const maxTop = Math.max(8, window.innerHeight - 60);
            const left = Math.max(8, Math.min(maxLeft, e.clientX - drag.dx));
            const top = Math.max(8, Math.min(maxTop, e.clientY - drag.dy));
            this.calcWin.style.left = `${left}px`;
            this.calcWin.style.top = `${top}px`;
            this.calcWin.style.right = 'auto';
            this.calcWin.style.bottom = 'auto';
        });
        head.addEventListener('pointerup', () => { drag = null; });

        this.gadgets = new GadgetsSuite({
            storage: this.storage,
            getContext: this.getContext,
            onInsert: (formatted, num) => {
                this.onInsertCalcValue?.(formatted, num);
            },
            onClose: () => this.closeCalc(),
        });

        this.calcWin.append(head, this.gadgets.el);
        document.body.append(this.calcWin);
    }

    _mountFor(el, node) {
        if (!node) return;
        const host = el?.closest?.('dialog[open]:not(.sgc-kb-prefs-dialog)') || document.body;
        if (node.parentElement !== host) {
            host.append(node);
        }
    }

    _restoreToBody(node) {
        if (node && node.parentElement !== document.body) {
            document.body.append(node);
        }
    }

    showCalcFabFor(el, isNumeric) {
        this.anchorEl = el;
        const show = Boolean(el && isNumeric && !this.calcOpen);
        if (show) this._mountFor(el, this.calcFab);
        else this._restoreToBody(this.calcFab);
        this.calcFab.hidden = !show;
    }

    hideCalcFab() {
        this.calcFab.hidden = true;
        this._restoreToBody(this.calcFab);
    }

    toggleCalc() {
        if (this.calcOpen) this.closeCalc();
        else this.openCalc();
    }

    openCalc() {
        this.calcOpen = true;
        this.calcMinimized = false;
        this.calcWin.classList.remove('is-minimized');
        this._mountFor(this.anchorEl, this.calcWin);
        this.calcWin.hidden = false;
        this.calcFab.hidden = true;
        this.gadgets.setTab('calculator');
        this.gadgets.seedFromContext();
        this.calcWin.focus?.({ preventScroll: true });
    }

    closeCalc() {
        const hadFocusInside = this.calcWin.contains(document.activeElement);
        this.calcOpen = false;
        this.calcWin.hidden = true;
        this._restoreToBody(this.calcWin);
        if (hadFocusInside && this.anchorEl?.isConnected) {
            this.anchorEl.focus?.({ preventScroll: true });
        }
    }

    isCalcActive() {
        return this.calcOpen && !this.calcMinimized;
    }

    handleCalcKey(key) {
        return this.gadgets.handleKey(key);
    }

    renderSuggestions(el, items = []) {
        this.anchorEl = el;
        this.suggestions = (items || []).slice(0, 6);
        this.activeIndex = -1;

        if (!el || !el.isConnected || !this.suggestions.length) {
            this.hideSuggestions();
            return;
        }

        const frag = document.createDocumentFragment();
        this.suggestions.forEach((item, idx) => {
            const row = document.createElement('div');
            row.className = 'sgc-kb-ds-row';
            row.dataset.index = String(idx);
            row.setAttribute('role', 'option');
            row.setAttribute('aria-selected', 'false');

            const mainBtn = document.createElement('button');
            mainBtn.type = 'button';
            mainBtn.className = 'sgc-kb-ds-main';
            mainBtn.addEventListener('pointerdown', (e) => e.preventDefault());
            mainBtn.addEventListener('click', () => {
                this.onApplySuggestion?.(item);
                this.hideSuggestions();
            });

            const label = document.createElement('span');
            label.className = 'sgc-kb-ds-label';
            label.textContent = item.label || item.value;
            mainBtn.append(label);

            if (item.meta) {
                const meta = document.createElement('small');
                meta.className = 'sgc-kb-ds-meta';
                meta.textContent = item.meta;
                mainBtn.append(meta);
            }

            const tag = document.createElement('span');
            tag.className = `sgc-kb-ds-tag ${item.category === 'Correção' ? 'is-correction' : ''}`;
            tag.textContent = item.category || 'Sugestão';

            const pinBtn = document.createElement('button');
            pinBtn.type = 'button';
            pinBtn.className = `sgc-kb-ds-action ${item.pinned ? 'is-pinned' : ''}`;
            pinBtn.title = item.pinned ? 'Remover favorito' : 'Fixar sugestão';
            pinBtn.setAttribute('aria-label', pinBtn.title);
            pinBtn.innerHTML = `<i class="${item.pinned ? 'ph-fill' : 'ph'} ph-push-pin" aria-hidden="true"></i>`;
            pinBtn.addEventListener('pointerdown', (e) => e.preventDefault());
            pinBtn.addEventListener('click', () => this.onPinSuggestion?.(item));

            const dismissBtn = document.createElement('button');
            dismissBtn.type = 'button';
            dismissBtn.className = 'sgc-kb-ds-action';
            dismissBtn.title = 'Descartar sugestão';
            dismissBtn.setAttribute('aria-label', 'Descartar sugestão');
            dismissBtn.innerHTML = '<i class="ph ph-x" aria-hidden="true"></i>';
            dismissBtn.addEventListener('pointerdown', (e) => e.preventDefault());
            dismissBtn.addEventListener('click', () => this.onDismissSuggestion?.(item));

            row.append(mainBtn, tag, pinBtn, dismissBtn);
            frag.append(row);
        });

        this._mountFor(el, this.suggestEl);
        this.suggestEl.replaceChildren(frag);
        this.suggestEl.hidden = false;
        this.suggestOpen = true;
        this.reposition();
    }

    reposition() {
        if (!this.suggestOpen || !this.anchorEl || !this.anchorEl.isConnected) return;
        const rect = this.anchorEl.getBoundingClientRect();
        const width = Math.min(Math.max(rect.width, 280), 420, window.innerWidth - 20);
        this.suggestEl.style.width = `${width}px`;
        const height = this.suggestEl.offsetHeight || 220;
        const spaceBelow = window.innerHeight - rect.bottom - 10;
        const top = spaceBelow >= Math.min(height, 180)
            ? rect.bottom + 4
            : Math.max(8, rect.top - height - 4);
        const left = Math.max(10, Math.min(window.innerWidth - width - 10, rect.left));
        this.suggestEl.style.top = `${Math.round(top)}px`;
        this.suggestEl.style.left = `${Math.round(left)}px`;
    }

    hideSuggestions() {
        this.suggestOpen = false;
        this.activeIndex = -1;
        this.suggestEl.hidden = true;
        this._restoreToBody(this.suggestEl);
    }

    handleSuggestionKey(event) {
        if (!this.suggestOpen || !this.suggestions.length) return false;

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            this._setHighlight((this.activeIndex + 1) % this.suggestions.length);
            return true;
        }
        if (event.key === 'ArrowUp') {
            event.preventDefault();
            this._setHighlight((this.activeIndex - 1 + this.suggestions.length) % this.suggestions.length);
            return true;
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            this.hideSuggestions();
            return true;
        }
        if (event.key === 'Enter' && this.activeIndex >= 0) {
            event.preventDefault();
            const chosen = this.suggestions[this.activeIndex];
            if (chosen) {
                this.onApplySuggestion?.(chosen);
                this.hideSuggestions();
            }
            return true;
        }
        return false;
    }

    _setHighlight(idx) {
        this.activeIndex = idx;
        this.suggestEl.querySelectorAll('.sgc-kb-ds-row').forEach((row, i) => {
            const active = i === idx;
            row.classList.toggle('is-active', active);
            row.setAttribute('aria-selected', active ? 'true' : 'false');
        });
    }

    destroy() {
        this.suggestEl.remove();
        this.calcFab.remove();
        this.calcWin.remove();
    }
}
