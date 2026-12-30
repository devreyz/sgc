/**
 * SGC Keyboard — KeyInputController
 * Controlador multi-toque com rollover cronológico para digitação rápida no mobile.
 *
 * Modos de commit:
 *  - 'immediate': dispara onPress() imediatamente no pointerdown (zero latência; imune a pointerleave/cancel espúrios)
 *  - 'accent':    aguarda até 320ms para long-press de acentos; confirma no rollover, pointerup,
 *                 ou pointercancel espúrio (<280ms e <48px)
 *  - 'repeat':    dispara imediatamente no pointerdown e repete após 360ms a cada 65ms
 *  - 'release':   confirma no pointerup se o deslocamento for <88px
 */

export const ACCENT_HOLD_MS = 320;
export const REPEAT_DELAY_MS = 360;
export const REPEAT_INTERVAL_MS = 65;
export const SPURIOUS_CANCEL_MS = 280;
export const SPURIOUS_CANCEL_DIST = 48;
export const ABORT_DRAG_DIST = 96;
export const RELEASE_ABORT_DIST = 88;

export function shouldCommitSpuriousCancel({ elapsed, distance, longPressTriggered }) {
    if (longPressTriggered) return false;
    return elapsed < SPURIOUS_CANCEL_MS && distance < SPURIOUS_CANCEL_DIST;
}

export class KeyInputController {
    constructor({
        onFeedback = null,
        onShowPopup = null,
        onHidePopup = null,
        onOpenAccents = null,
        onMoveAccents = null,
        onCommitAccent = null,
        onCloseAccents = null,
        now = () => Date.now(),
        setTimer = (fn, ms) => setTimeout(fn, ms),
        clearTimer = (id) => clearTimeout(id),
        setRepeat = (fn, ms) => setInterval(fn, ms),
        clearRepeat = (id) => clearInterval(id),
        windowRef = null,
    } = {}) {
        this.onFeedback = onFeedback;
        this.onShowPopup = onShowPopup;
        this.onHidePopup = onHidePopup;
        this.onOpenAccents = onOpenAccents;
        this.onMoveAccents = onMoveAccents;
        this.onCommitAccent = onCommitAccent;
        this.onCloseAccents = onCloseAccents;
        this._now = now;
        this._setTimer = setTimer;
        this._clearTimer = clearTimer;
        this._setRepeat = setRepeat;
        this._clearRepeat = clearRepeat;
        this._windowRef = windowRef;

        /** @type {Map<number, object>} */
        this.activePresses = new Map();
        this._globalBound = false;
        this._onGlobalPointerUp = (e) => {
            const id = e?.pointerId;
            if (id === undefined || !this.activePresses.has(id)) return;
            this.handlePointerUp(id, e);
        };
        this._onGlobalPointerCancel = (e) => {
            const id = e?.pointerId;
            if (id === undefined || !this.activePresses.has(id)) return;
            this.handlePointerCancel(id, e);
        };
    }

    _win() {
        if (this._windowRef !== null) return this._windowRef;
        return typeof window !== 'undefined' ? window : null;
    }

    _ensureGlobalListeners() {
        if (this._globalBound) return;
        const win = this._win();
        if (!win || typeof win.addEventListener !== 'function') return;
        win.addEventListener('pointerup', this._onGlobalPointerUp, true);
        win.addEventListener('pointercancel', this._onGlobalPointerCancel, true);
        this._globalBound = true;
    }

    _releaseGlobalListenersIfIdle() {
        if (!this._globalBound || this.activePresses.size > 0) return;
        const win = this._win();
        if (win && typeof win.removeEventListener === 'function') {
            win.removeEventListener('pointerup', this._onGlobalPointerUp, true);
            win.removeEventListener('pointercancel', this._onGlobalPointerCancel, true);
        }
        this._globalBound = false;
    }

    _clearEntryTimers(entry) {
        if (entry.accentTimer !== null) {
            this._clearTimer(entry.accentTimer);
            entry.accentTimer = null;
        }
        if (entry.repeatDelayTimer !== null) {
            this._clearTimer(entry.repeatDelayTimer);
            entry.repeatDelayTimer = null;
        }
        if (entry.repeatIntervalTimer !== null) {
            this._clearRepeat(entry.repeatIntervalTimer);
            entry.repeatIntervalTimer = null;
        }
    }

    _releaseVisual(entry) {
        entry.btn?.classList?.remove('is-pressed');
        if (entry.showedPopup) {
            this.onHidePopup?.(entry.btn);
            entry.showedPopup = false;
        }
    }

    _distance(entry, event) {
        const x = Number(event?.clientX ?? entry.startX);
        const y = Number(event?.clientY ?? entry.startY);
        return Math.hypot(x - entry.startX, y - entry.startY);
    }

    /**
     * Confirma imediatamente teclas pendentes anteriores (rollover cronológico)
     * antes de processar o novo toque, mantendo a ordem exata de pointerdown.
     */
    flushPending(excludePointerId = null) {
        for (const [id, entry] of this.activePresses.entries()) {
            if (id === excludePointerId) continue;
            if (entry.committed || entry.longPressTriggered) continue;
            if (entry.mode === 'accent' || entry.mode === 'release') {
                if (entry.accentTimer !== null) {
                    this._clearTimer(entry.accentTimer);
                    entry.accentTimer = null;
                }
                entry.committed = true;
                entry.spec.onPress?.();
            }
        }
    }

    /**
     * @param {HTMLElement} btn
     * @param {object} spec - { label, getLabel?, mode, kind, popup, getAccents?, accents?, onPress }
     */
    bind(btn, spec) {
        const handleDown = (e) => {
            if (typeof e?.preventDefault === 'function') e.preventDefault();
            const pointerId = e?.pointerId ?? 0;
            this.handlePointerDown(pointerId, btn, spec, e);
        };
        const handleMove = (e) => {
            const pointerId = e?.pointerId ?? 0;
            this.handlePointerMove(pointerId, e);
        };
        const handleUp = (e) => {
            if (typeof e?.preventDefault === 'function') e.preventDefault();
            const pointerId = e?.pointerId ?? 0;
            this.handlePointerUp(pointerId, e);
        };
        const handleCancel = (e) => {
            const pointerId = e?.pointerId ?? 0;
            this.handlePointerCancel(pointerId, e);
        };
        const handleClick = (e) => {
            if (typeof e?.preventDefault === 'function') e.preventDefault();
            if (typeof e?.stopPropagation === 'function') e.stopPropagation();
        };

        btn.addEventListener('pointerdown', handleDown);
        btn.addEventListener('pointermove', handleMove);
        btn.addEventListener('pointerup', handleUp);
        btn.addEventListener('pointercancel', handleCancel);
        btn.addEventListener('click', handleClick);
    }

    handlePointerDown(pointerId, btn, spec, event = {}) {
        // Se o mesmo pointerId já existia por perda de evento anterior, encerra sem duplicar
        if (this.activePresses.has(pointerId)) {
            this.handlePointerCancel(pointerId, { clientX: event.clientX, clientY: event.clientY, forceAbort: true });
        }

        // Rollover cronológico: confirma qualquer tecla pendente mais antiga
        this.flushPending(pointerId);

        const mode = spec.mode || 'immediate';
        const accents = typeof spec.getAccents === 'function' ? spec.getAccents() : spec.accents;
        const label = typeof spec.getLabel === 'function' ? spec.getLabel() : spec.label;

        const entry = {
            pointerId,
            btn,
            spec,
            mode,
            startX: Number(event?.clientX ?? 0),
            startY: Number(event?.clientY ?? 0),
            startTime: this._now(),
            committed: false,
            longPressTriggered: false,
            showedPopup: false,
            accentTimer: null,
            repeatDelayTimer: null,
            repeatIntervalTimer: null,
        };

        this.activePresses.set(pointerId, entry);
        this._ensureGlobalListeners();
        btn?.classList?.add('is-pressed');
        try {
            btn?.setPointerCapture?.(pointerId);
        } catch {}

        this.onFeedback?.(spec.kind || 'key');

        if (spec.popup && label) {
            this.onShowPopup?.(btn, label);
            entry.showedPopup = true;
        }

        if (mode === 'immediate') {
            entry.committed = true;
            spec.onPress?.();
            return;
        }

        if (mode === 'repeat') {
            entry.committed = true;
            spec.onPress?.();
            entry.repeatDelayTimer = this._setTimer(() => {
                if (!this.activePresses.has(pointerId)) return;
                entry.repeatDelayTimer = null;
                entry.repeatIntervalTimer = this._setRepeat(() => {
                    if (!this.activePresses.has(pointerId)) return;
                    spec.onPress?.();
                }, REPEAT_INTERVAL_MS);
            }, REPEAT_DELAY_MS);
            return;
        }

        if (mode === 'accent' && accents?.length) {
            entry.accentTimer = this._setTimer(() => {
                entry.accentTimer = null;
                if (!this.activePresses.has(pointerId) || entry.committed) return;
                const liveAccents = typeof spec.getAccents === 'function' ? spec.getAccents() : spec.accents;
                if (!liveAccents?.length) return;
                entry.longPressTriggered = true;
                if (entry.showedPopup) {
                    this.onHidePopup?.(entry.btn);
                    entry.showedPopup = false;
                }
                this.onOpenAccents?.(btn, liveAccents);
            }, ACCENT_HOLD_MS);
        }
    }

    handlePointerMove(pointerId, event = {}) {
        const entry = this.activePresses.get(pointerId);
        if (!entry) return;

        if (entry.longPressTriggered) {
            this.onMoveAccents?.(Number(event?.clientX ?? entry.startX));
            return;
        }

        if (entry.mode === 'accent' && !entry.committed) {
            if (this._distance(entry, event) > ABORT_DRAG_DIST) {
                this._clearEntryTimers(entry);
                entry.abortedByDrag = true;
            }
        }
    }

    handlePointerUp(pointerId, event = {}) {
        const entry = this.activePresses.get(pointerId);
        if (!entry) return;

        this.activePresses.delete(pointerId);
        this._clearEntryTimers(entry);
        this._releaseVisual(entry);

        if (entry.longPressTriggered) {
            this.onCommitAccent?.();
            this._releaseGlobalListenersIfIdle();
            return;
        }

        if (!entry.committed && !entry.abortedByDrag) {
            const dist = this._distance(entry, event);
            if (entry.mode === 'accent') {
                if (dist <= ABORT_DRAG_DIST) {
                    entry.committed = true;
                    entry.spec.onPress?.();
                }
            } else if (entry.mode === 'release') {
                if (dist < RELEASE_ABORT_DIST) {
                    entry.committed = true;
                    entry.spec.onPress?.();
                }
            }
        }

        this._releaseGlobalListenersIfIdle();
    }

    handlePointerCancel(pointerId, event = {}) {
        const entry = this.activePresses.get(pointerId);
        if (!entry) return;

        this.activePresses.delete(pointerId);
        this._clearEntryTimers(entry);
        this._releaseVisual(entry);

        if (entry.longPressTriggered) {
            this.onCloseAccents?.();
            this._releaseGlobalListenersIfIdle();
            return;
        }

        if (!event?.forceAbort && !entry.committed && !entry.abortedByDrag && entry.mode === 'accent') {
            const elapsed = this._now() - entry.startTime;
            const distance = this._distance(entry, event);
            if (shouldCommitSpuriousCancel({ elapsed, distance, longPressTriggered: false })) {
                entry.committed = true;
                entry.spec.onPress?.();
            }
        }

        this._releaseGlobalListenersIfIdle();
    }

    reset() {
        for (const entry of this.activePresses.values()) {
            this._clearEntryTimers(entry);
            this._releaseVisual(entry);
            if (entry.longPressTriggered) {
                this.onCloseAccents?.();
            }
        }
        this.activePresses.clear();
        this._releaseGlobalListenersIfIdle();
    }

    destroy() {
        this.reset();
    }
}
