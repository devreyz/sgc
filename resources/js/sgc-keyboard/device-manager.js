/**
 * SGC Keyboard — DeviceManager
 * Detecção híbrida multi-sinal (toque, largura, Capacitor Android e teclado físico/Bluetooth),
 * respeitando sempre a preferência explícita do usuário.
 */

export class DeviceManager {
    constructor({ storage } = {}) {
        this.storage = storage;
        this.physicalKeyboardDetected = false;
        this.lastPhysicalKeyAt = 0;
        this.listeners = new Set();

        this._coarseQuery = typeof window !== 'undefined' && window.matchMedia
            ? window.matchMedia('(pointer: coarse)')
            : null;
        this._smallQuery = typeof window !== 'undefined' && window.matchMedia
            ? window.matchMedia('(max-width: 900px)')
            : null;

        this._onMediaChange = () => this._notify();
        this._coarseQuery?.addEventListener?.('change', this._onMediaChange);
        this._smallQuery?.addEventListener?.('change', this._onMediaChange);
    }

    get isAndroidApp() {
        return typeof navigator !== 'undefined' && /SGCAndroid\//i.test(navigator.userAgent || '');
    }

    get hasTouch() {
        if (typeof window === 'undefined') return false;
        return (navigator.maxTouchPoints > 0) || Boolean(this._coarseQuery?.matches);
    }

    get isSmallViewport() {
        if (typeof window === 'undefined') return false;
        return Boolean(this._smallQuery?.matches);
    }

    /**
     * Registra um evento real de teclado físico (ex.: Bluetooth em tablet/smartphone).
     */
    recordPhysicalKey(event) {
        if (!event || !event.isTrusted) return;
        // Ignora teclas de controle do sistema Android (Unidentified / Process)
        if (!event.key || event.key === 'Unidentified' || event.key === 'Process' || event.key === 'Dead') return;
        if (event.metaKey || event.ctrlKey || event.altKey || /^[a-zA-Z0-9]$/.test(event.key) || ['Tab', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Enter', 'Backspace', 'Escape'].includes(event.key)) {
            // Somente considera teclado físico externo em touch se for hardware (e.keyCode !== 229)
            if (event.keyCode === 229) return;
            const changed = !this.physicalKeyboardDetected;
            this.physicalKeyboardDetected = true;
            this.lastPhysicalKeyAt = Date.now();
            if (changed) this._notify();
        }
    }

    resetPhysicalKeyboardDetection() {
        if (this.physicalKeyboardDetected) {
            this.physicalKeyboardDetected = false;
            this._notify();
        }
    }

    /**
     * Retorna: 'mobile' | 'desktop' | 'native' | 'off'
     */
    getEffectiveMode() {
        const pref = this.storage?.getPrefs()?.mode || 'auto';
        if (pref === 'off') return 'off';
        if (pref === 'native') return 'native';
        if (pref === 'virtual') return 'mobile';

        // Modo 'auto': se detectou teclado físico/Bluetooth recente em dispositivo touch, usa fluxo desktop
        if (this.physicalKeyboardDetected && Date.now() - this.lastPhysicalKeyAt < 5 * 60 * 1000) {
            return 'desktop';
        }
        if ((this.hasTouch && this.isSmallViewport) || this.isAndroidApp) {
            return 'mobile';
        }
        return 'desktop';
    }

    shouldUseVirtualKeyboard() {
        return this.getEffectiveMode() === 'mobile';
    }

    shouldShowDesktopSuggestions() {
        const mode = this.getEffectiveMode();
        if (mode === 'off') return false;
        return Boolean(this.storage?.getPrefs()?.desktopSuggestions !== false);
    }

    onChange(callback) {
        this.listeners.add(callback);
        return () => this.listeners.delete(callback);
    }

    _notify() {
        const mode = this.getEffectiveMode();
        this.listeners.forEach((cb) => cb(mode));
    }

    destroy() {
        this._coarseQuery?.removeEventListener?.('change', this._onMediaChange);
        this._smallQuery?.removeEventListener?.('change', this._onMediaChange);
        this.listeners.clear();
    }
}
