/**
 * SGC Keyboard — Entry point global
 * Carregado uma única vez via resources/js/app.js.
 * Pode ser desativado via SGC_KEYBOARD_ENABLED=false no .env ou nas preferências do usuário.
 */
import { KeyboardManager } from './keyboard-manager.js';

function boot() {
    if (window.SgcKeyboard) return;
    if (document.body?.classList.contains('fi-body')) return;
    const config = window.SgcKeyboardConfig;
    if (!config || config.enabled === false) return;

    try {
        window.SgcKeyboard = new KeyboardManager(config);
    } catch (error) {
        console.error('SGC Keyboard boot failed', error);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, { once: true });
} else {
    boot();
}
