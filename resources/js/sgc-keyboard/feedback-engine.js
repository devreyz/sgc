/**
 * SGC Keyboard — FeedbackEngine
 * Feedback sensorial leve e opcional:
 *  - Háptico diferenciado via navigator.vibrate (e Capacitor Haptics quando disponível)
 *  - Clique suave sintetizado via Web Audio API (offline, zero arquivos externos, off por padrão)
 */

const VIBRATE_PATTERNS = {
    key: 10,
    fn: 16,
    accent: [8, 18, 8],
    done: 14,
    error: [18, 24, 18],
};

const TONE_PRESETS = {
    key: { freq: 520, dur: 0.014, gain: 0.032 },
    fn: { freq: 410, dur: 0.016, gain: 0.036 },
    accent: { freq: 640, dur: 0.018, gain: 0.035 },
    done: { freq: 720, dur: 0.022, gain: 0.04 },
    error: { freq: 210, dur: 0.035, gain: 0.04 },
};

export class FeedbackEngine {
    constructor({ storage = null, navigatorRef = null, windowRef = null } = {}) {
        this.storage = storage;
        this._navigator = navigatorRef;
        this._window = windowRef;
        this._audioCtx = null;
    }

    _nav() {
        if (this._navigator !== null) return this._navigator;
        return typeof navigator !== 'undefined' ? navigator : null;
    }

    _win() {
        if (this._window !== null) return this._window;
        return typeof window !== 'undefined' ? window : null;
    }

    _prefs() {
        const prefs = this.storage?.getPrefs?.() || {};
        return {
            haptics: prefs.haptics !== false,
            sound: prefs.sound === true,
        };
    }

    trigger(kind = 'key') {
        const prefs = this._prefs();
        if (prefs.haptics) {
            this._vibrate(kind);
        }
        if (prefs.sound) {
            this._beep(kind);
        }
    }

    _vibrate(kind) {
        try {
            const win = this._win();
            const capHaptics = win?.Capacitor?.Plugins?.Haptics;
            if (capHaptics?.impact) {
                const style = kind === 'key' ? 'LIGHT' : kind === 'error' ? 'HEAVY' : 'MEDIUM';
                capHaptics.impact({ style }).catch?.(() => {});
                return;
            }
            const nav = this._nav();
            const pattern = VIBRATE_PATTERNS[kind] ?? VIBRATE_PATTERNS.key;
            if (typeof nav?.vibrate === 'function') {
                nav.vibrate(pattern);
            }
        } catch {
            // Ambiente sem suporte ou bloqueado
        }
    }

    _ensureAudioContext() {
        if (this._audioCtx) return this._audioCtx;
        try {
            const win = this._win();
            const AudioCtx = win?.AudioContext || win?.webkitAudioContext;
            if (!AudioCtx) return null;
            this._audioCtx = new AudioCtx();
            return this._audioCtx;
        } catch {
            return null;
        }
    }

    _beep(kind) {
        try {
            const ctx = this._ensureAudioContext();
            if (!ctx) return;
            if (ctx.state === 'suspended' && typeof ctx.resume === 'function') {
                ctx.resume().catch?.(() => {});
            }
            const preset = TONE_PRESETS[kind] ?? TONE_PRESETS.key;
            const now = ctx.currentTime;
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'triangle';
            osc.frequency.setValueAtTime(preset.freq, now);
            gain.gain.setValueAtTime(0.0001, now);
            gain.gain.exponentialRampToValueAtTime(preset.gain, now + 0.002);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + preset.dur);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(now);
            osc.stop(now + preset.dur + 0.004);
        } catch {
            // Silencioso caso o navegador bloqueie áudio
        }
    }

    destroy() {
        try {
            if (this._audioCtx && typeof this._audioCtx.close === 'function') {
                this._audioCtx.close().catch?.(() => {});
            }
        } catch {}
        this._audioCtx = null;
    }
}
