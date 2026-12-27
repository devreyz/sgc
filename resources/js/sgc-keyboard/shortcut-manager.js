/**
 * SGC Keyboard — ShortcutManager
 * Gerencia atalho global da calculadora (Alt+K) e captura segura do teclado físico
 * SOMENTE quando a calculadora desktop estiver aberta e ativa (zero interferência nos formulários).
 */

export class ShortcutManager {
    constructor({ onToggleCalc, isCalcActive, onCalcKey } = {}) {
        this.onToggleCalc = onToggleCalc;
        this.isCalcActive = isCalcActive;
        this.onCalcKey = onCalcKey;
        this._boundKeyDown = (event) => this._handleKeyDown(event);
        document.addEventListener('keydown', this._boundKeyDown, true);
    }

    _handleKeyDown(event) {
        if (event.defaultPrevented) return;

        // Atalho global Alt+K para abrir/fechar a calculadora sem interferir na digitação
        if (event.altKey && !event.ctrlKey && !event.metaKey && (event.key === 'k' || event.key === 'K')) {
            event.preventDefault();
            event.stopPropagation();
            this.onToggleCalc?.();
            return;
        }

        // Quando a calculadora desktop está aberta, captura teclas matemáticas somente se
        // o usuário não estiver digitando em outro campo ou em um input interno de gadget
        if (!this.isCalcActive?.()) return;
        const target = event.target;
        const insideCalcInput = target && target.closest?.('.sgc-kb-gadget-input');
        if (insideCalcInput) return;

        const key = event.key;
        if (key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            this.onCalcKey?.('Escape');
            return;
        }

        if (event.ctrlKey || event.metaKey || event.altKey) return;

        if (/^[0-9+\-*/().,%=]$/.test(key) || key === 'Enter' || key === 'Backspace' || key === 'Delete') {
            // Não roubar digitação se o usuário clicou fora para preencher um formulário normal
            if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA') && !target.closest?.('.sgc-kb-desktop-calc')) {
                return;
            }
            event.preventDefault();
            event.stopPropagation();
            this.onCalcKey?.(key);
        }
    }

    destroy() {
        document.removeEventListener('keydown', this._boundKeyDown, true);
    }
}
