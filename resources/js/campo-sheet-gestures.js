/**
 * Sinorb Campo — Gestos de Arrastar para Fechar (Swipe-Down) para Sheets & Modais Mobile
 * Exporta funções puras testáveis sem DOM + instalador global leve e seguro.
 */

export function evaluateSheetDragDismiss({ deltaY = 0, velocityY = 0, sheetHeight = 400 } = {}) {
    if (!Number.isFinite(deltaY) || deltaY <= 0) return false;
    const height = Number.isFinite(sheetHeight) && sheetHeight > 0 ? sheetHeight : 400;
    const distanceThreshold = Math.min(120, Math.max(68, height * 0.24));
    if (deltaY >= distanceThreshold) return true;
    if (deltaY >= 28 && Number.isFinite(velocityY) && velocityY >= 0.55) return true;
    return false;
}

export function computeSheetDragOffset(rawDy = 0) {
    if (!Number.isFinite(rawDy)) return 0;
    if (rawDy >= 0) return rawDy;
    return -Math.min(18, Math.pow(Math.abs(rawDy), 0.58));
}

export function computeBackdropFade(deltaY = 0, sheetHeight = 400) {
    const height = Number.isFinite(sheetHeight) && sheetHeight > 0 ? sheetHeight : 400;
    const positive = Math.max(0, Number.isFinite(deltaY) ? deltaY : 0);
    const ratio = positive / (height * 0.9);
    return Math.max(0.25, Math.min(1, 1 - ratio * 0.75));
}

const SHEET_PANEL_SELECTOR = [
    '.campo-sheet',
    '.user-menu-sheet.active',
    '.home-day-panel',
    '.pr-sheet',
    '.modal-box',
    '.dm-box',
    '.em-box',
    '.delivery-notes-box',
    '.dqa-box',
    '.dr-panel',
    '.dist-summary-box',
    '.pam-modal-card',
    '.ca-dialog-panel',
    'dialog[open].svc-dialog',
    'dialog[open].expense-dialog',
    'dialog[open].expense-picker-dialog',
    'dialog[open].expense-date-dialog',
    'dialog[open].sg-dialog',
    'dialog[open].cm-dialog',
].join(', ');

const HANDLE_SELECTOR = [
    '.campo-modal-grip',
    '.user-menu-drag',
    '.user-menu-header',
    '.home-day-sheet-handle',
    '.pr-sheet-head',
    '.campo-modal-head',
    '.home-day-head',
    '.ca-dialog-head',
    '.modal-header',
    '.dm-head',
    '.em-head',
    '.delivery-notes-head',
    '.dqa-head',
    '.dr-head',
    '.dist-summary-head',
    '.pam-modal-head',
    '.expense-dialog-head',
].join(', ');

const INTERACTIVE_SKIP_SELECTOR = 'button, a[href], input, select, textarea, label, [role="button"], [contenteditable="true"]';

const OVERLAY_ROOT_SELECTOR = [
    '.campo-overlay',
    '.user-menu-overlay',
    '.pr-overlay',
    '.modal-overlay',
    '.pam-modal',
    '#dm-overlay',
    '#em-overlay',
    '#delivery-notes-overlay',
    '#dqa-overlay',
    '.dr-modal',
    '.dist-summary-overlay',
    'dialog[open]',
].join(', ');

let installed = false;
let activeDrag = null;

export function isDraggingSheet() {
    return Boolean(activeDrag && activeDrag.dragging);
}

function isMobileViewport() {
    if (typeof window === 'undefined') return false;
    return window.matchMedia?.('(max-width: 768px)').matches || window.matchMedia?.('(pointer: coarse)').matches || false;
}

function findOverlayForPanel(panel) {
    if (!panel) return null;
    if (panel.tagName === 'DIALOG') return panel;
    if (panel.id === 'userMenuSheet') return document.getElementById('userMenuOverlay');
    return panel.closest?.(OVERLAY_ROOT_SELECTOR) || null;
}

function findScrollableAncestor(target, boundary) {
    let cur = target;
    while (cur && cur !== boundary && cur !== document.body) {
        if (cur.nodeType === 1) {
            try {
                const cs = window.getComputedStyle(cur);
                if ((cs.overflowY === 'auto' || cs.overflowY === 'scroll') && cur.scrollHeight > cur.clientHeight + 1) {
                    return cur;
                }
            } catch {}
        }
        cur = cur.parentElement;
    }
    if (boundary?.nodeType === 1) {
        try {
            const cs = window.getComputedStyle(boundary);
            if ((cs.overflowY === 'auto' || cs.overflowY === 'scroll') && boundary.scrollHeight > boundary.clientHeight + 1) {
                return boundary;
            }
        } catch {}
    }
    return null;
}

function findHorizontalScrollableAncestor(target, boundary) {
    let cur = target;
    while (cur && cur !== boundary && cur !== document.body) {
        if (cur.nodeType === 1) {
            try {
                const cs = window.getComputedStyle(cur);
                if ((cs.overflowX === 'auto' || cs.overflowX === 'scroll') && cur.scrollWidth > cur.clientWidth + 1) {
                    return cur;
                }
            } catch {}
        }
        cur = cur.parentElement;
    }
    return null;
}

function closeSheet(panel, overlay) {
    const closeBtn = panel?.querySelector?.('[data-campo-modal-close], [data-back-close], .campo-modal-close, .user-menu-close, .ca-dialog-close, .pr-close, .modal-close, .dm-close, .em-close, .dqa-close, .dr-close, .pam-close');

    if (overlay?.classList?.contains('campo-overlay') && window.SgcOverlayManager?.close) {
        window.SgcOverlayManager.close(overlay);
        return;
    }

    if (closeBtn && typeof closeBtn.click === 'function') {
        closeBtn.click();
        return;
    }

    if (overlay && overlay.tagName === 'DIALOG' && overlay.open && typeof overlay.close === 'function') {
        overlay.close();
    }
}

function clearDragStyles(panel, overlay) {
    if (panel) {
        panel.classList.remove('is-dragging');
        panel.style.transition = '';
        panel.style.transform = '';
    }
    if (overlay && overlay.tagName !== 'DIALOG') {
        overlay.style.transition = '';
        overlay.style.removeProperty('--campo-backdrop-alpha');
        if (!overlay.classList?.contains('campo-overlay')) {
            overlay.style.backgroundColor = '';
        }
    }
}

function cleanupActiveDrag(animateBack = false) {
    const drag = activeDrag;
    activeDrag = null;
    if (!drag) return;

    const { panel, overlay } = drag;
    if (animateBack && drag.dragging && panel?.isConnected) {
        panel.classList.remove('is-dragging');
        panel.style.transition = 'transform 0.22s cubic-bezier(0.22, 1, 0.36, 1)';
        panel.style.transform = 'translateY(0)';
        if (overlay && overlay.tagName !== 'DIALOG') {
            if (overlay.classList?.contains('campo-overlay')) {
                overlay.style.transition = '';
                overlay.style.setProperty('--campo-backdrop-alpha', '1');
            } else {
                overlay.style.transition = 'background-color 0.2s ease';
                overlay.style.backgroundColor = '';
            }
        }
        window.setTimeout(() => clearDragStyles(panel, overlay), 240);
    } else {
        clearDragStyles(panel, overlay);
    }
}

export function installSheetGestures() {
    if (installed || typeof document === 'undefined') return;
    installed = true;

    if (typeof window !== 'undefined' && !window.SgcSheetGestures) {
        window.SgcSheetGestures = Object.freeze({
            evaluateSheetDragDismiss,
            computeSheetDragOffset,
            computeBackdropFade,
            isDraggingSheet,
        });
    }

    const onStart = (event) => {
        if (!isMobileViewport()) return;
        if (window.SgcKeyboard?.mobile?.visible) return;
        if (event.touches && event.touches.length > 1) return;

        const target = event.target;
        if (!target || target.closest?.('.sgc-kb-root, .sgc-ui-popover')) return;

        const panel = target.closest?.(SHEET_PANEL_SELECTOR);
        if (!panel) return;

        const overlay = findOverlayForPanel(panel);
        if (overlay?.getAttribute?.('data-static-backdrop') === 'true') return;

        const inHandle = Boolean(target.closest?.(HANDLE_SELECTOR));
        if (inHandle && target.closest?.(INTERACTIVE_SKIP_SELECTOR)) return;

        const scrollable = inHandle ? null : findScrollableAncestor(target, panel);
        const horizontalScrollable = inHandle ? null : findHorizontalScrollableAncestor(target, panel);
        if (!inHandle && scrollable && scrollable.scrollTop > 1) return;

        const point = event.touches?.[0] || event;
        activeDrag = {
            panel,
            overlay,
            inHandle,
            scrollable,
            horizontalScrollable,
            startX: Number(point.clientX || 0),
            startY: Number(point.clientY || 0),
            lastY: Number(point.clientY || 0),
            lastTime: performance.now(),
            velocityY: 0,
            deltaY: 0,
            dragging: false,
            aborted: false,
        };
    };

    const onMove = (event) => {
        const drag = activeDrag;
        if (!drag || drag.aborted) return;

        const point = event.touches?.[0] || event;
        const x = Number(point.clientX || 0);
        const y = Number(point.clientY || 0);
        const dx = x - drag.startX;
        const dy = y - drag.startY;

        if (!drag.dragging) {
            if (!drag.inHandle && drag.scrollable && drag.scrollable.scrollTop > 1) {
                drag.aborted = true;
                return;
            }
            if (drag.horizontalScrollable && Math.abs(dx) > 5 && Math.abs(dx) >= Math.abs(dy)) {
                drag.aborted = true;
                return;
            }
            if (Math.abs(dx) > 8 && Math.abs(dx) > Math.abs(dy)) {
                drag.aborted = true;
                return;
            }
            if (!drag.inHandle && dy < -8) {
                drag.aborted = true;
                return;
            }
            const startThreshold = drag.inHandle ? 5 : 10;
            if (dy > startThreshold && Math.abs(dy) > Math.abs(dx) * 1.35) {
                drag.dragging = true;
                drag.panel.classList.add('is-dragging');
                drag.panel.style.transition = 'none';
                if (drag.overlay && drag.overlay.tagName !== 'DIALOG') {
                    drag.overlay.style.transition = 'none';
                }
            } else {
                return;
            }
        }

        if (event.cancelable) event.preventDefault();

        const now = performance.now();
        const dt = Math.max(8, now - drag.lastTime);
        drag.velocityY = (y - drag.lastY) / dt;
        drag.lastY = y;
        drag.lastTime = now;
        drag.deltaY = dy;

        const offset = computeSheetDragOffset(dy);
        drag.panel.style.transform = `translateY(${offset}px)`;

        if (drag.overlay && drag.overlay.tagName !== 'DIALOG') {
            const h = drag.panel.offsetHeight || window.innerHeight * 0.7;
            const alpha = computeBackdropFade(offset, h);
            if (drag.overlay.classList?.contains('campo-overlay')) {
                drag.overlay.style.setProperty('--campo-backdrop-alpha', String(alpha));
            } else {
                drag.overlay.style.backgroundColor = `rgba(11, 27, 21, ${(0.56 * alpha).toFixed(3)})`;
            }
        }
    };

    const onEnd = () => {
        const drag = activeDrag;
        if (!drag) return;

        if (!drag.dragging) {
            activeDrag = null;
            return;
        }

        const { panel, overlay, deltaY, velocityY } = drag;
        const height = panel.offsetHeight || window.innerHeight * 0.7;
        const shouldDismiss = evaluateSheetDragDismiss({ deltaY, velocityY, sheetHeight: height });

        if (!shouldDismiss) {
            cleanupActiveDrag(true);
            return;
        }

        activeDrag = null;
        panel.classList.remove('is-dragging');
        panel.style.transition = 'transform 0.22s cubic-bezier(0.32, 0.72, 0, 1)';
        panel.style.transform = `translateY(${Math.max(height + 32, 320)}px)`;
        if (overlay && overlay.tagName !== 'DIALOG') {
            if (overlay.classList?.contains('campo-overlay')) {
                overlay.style.transition = '';
                overlay.style.setProperty('--campo-backdrop-alpha', '0');
            } else {
                overlay.style.transition = 'background-color 0.22s ease';
                overlay.style.backgroundColor = 'rgba(11, 27, 21, 0)';
            }
        }

        window.setTimeout(() => {
            clearDragStyles(panel, overlay);
            if (overlay?.classList?.contains('campo-overlay') && window.SgcOverlayManager?.close) {
                window.SgcOverlayManager.close(overlay, { immediate: true });
            } else {
                closeSheet(panel, overlay);
            }
        }, 215);
    };

    const onCancel = () => cleanupActiveDrag(true);

    document.addEventListener('touchstart', onStart, { passive: true, capture: true });
    document.addEventListener('touchmove', onMove, { passive: false, capture: true });
    document.addEventListener('touchend', onEnd, { passive: true, capture: true });
    document.addEventListener('touchcancel', onCancel, { passive: true, capture: true });
}
