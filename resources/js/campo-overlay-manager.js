/**
 * Sinorb Campo — Gerenciador global de modais, sheets e overlays.
 *
 * Responsabilidades:
 * 1. Bloquear scroll da página de fundo enquanto qualquer modal/sheet/dialog estiver aberto.
 * 2. Compensar largura da barra de rolagem (evita layout shift no desktop).
 * 3. Prevenir fechamento acidental de modais/sheets ao tocar no SGC Keyboard ou no backdrop
 *    enquanto o teclado virtual estiver aberto (1º toque fecha apenas o teclado).
 * 4. Gerenciar abertura/fechamento declarativo para o componente <x-campo-modal>.
 */
import { installSheetGestures, isDraggingSheet } from './campo-sheet-gestures.js';

(() => {
    if (window.SgcOverlayManager) return;
    installSheetGestures();

    const OVERLAY_SELECTOR = [
        'dialog[open]:not(.sgc-kb-prefs-dialog)',
        '.campo-overlay.is-open',
        '.sgc-ui-popover.is-sheet',
        '[data-campo-modal][data-open="true"]',
        '[role="dialog"][aria-modal="true"]:not([data-sgc-ui-popover]):not(.fi-modal):not([data-fi-modal-id])',
        '[role="alertdialog"][aria-modal="true"]:not([data-sgc-ui-popover]):not(.fi-modal):not([data-fi-modal-id])',
        '.modal-overlay.open',
        '.pr-overlay.open',
        '.pam-modal.open',
        '#dm-overlay.open',
        '#em-overlay.open',
        '#delivery-notes-overlay.open',
        '#dqa-overlay.open',
        '.dr-modal.open',
        '.dist-summary-overlay.open',
        '.campo-sheet-overlay.open',
    ].join(', ');

    const BACKDROP_SELECTOR = [
        'dialog[open]:not(.sgc-kb-prefs-dialog)',
        '.campo-overlay',
        '.modal-overlay',
        '.pr-overlay',
        '.pam-modal',
        '#dm-overlay',
        '#em-overlay',
        '#delivery-notes-overlay',
        '#dqa-overlay',
        '.dr-modal',
        '.dist-summary-overlay',
        '.campo-sheet-overlay',
        '.sgc-ui-backdrop',
        '[data-sgc-kb-overlay="1"]',
    ].join(', ');

    let locked = false;
    let touchStartX = 0;
    let touchStartY = 0;
    let syncQueued = false;
    const closeTimers = new WeakMap();

    function isVisibleOverlay(el) {
        if (!el || el.hidden || el.getAttribute?.('aria-hidden') === 'true') return false;
        if (el.classList?.contains('is-closing')) return false;
        if (el.classList?.contains('fi-modal') || el.hasAttribute?.('data-fi-modal-id') || el.hasAttribute?.('x-cloak')) return false;
        if (el.closest?.('[hidden], [aria-hidden="true"], [inert]')) return false;
        try {
            const cs = window.getComputedStyle(el);
            if (cs.display === 'none' || cs.visibility === 'hidden') {
                return false;
            }
            const explicitlyOpen = el.classList?.contains('is-open')
                || el.classList?.contains('active')
                || el.getAttribute?.('data-open') === 'true'
                || el.open === true
                || el.classList?.contains('is-sheet');
            if (!explicitlyOpen && Number(cs.opacity) === 0) {
                return false;
            }
            if (!explicitlyOpen && el.tagName !== 'DIALOG') {
                if (cs.position === 'static' || cs.position === 'relative') {
                    return false;
                }
                const rect = el.getBoundingClientRect();
                if (rect.width < 40 || rect.height < 40) {
                    return false;
                }
            }
        } catch {}
        return typeof el.getClientRects === 'function' ? el.getClientRects().length > 0 : true;
    }

    function openOverlays() {
        return [...document.querySelectorAll(OVERLAY_SELECTOR)].filter(isVisibleOverlay);
    }

    function canScrollInside(target, boundary, deltaX = 0, deltaY = 0) {
        const isHorizontal = Math.abs(deltaX) > Math.abs(deltaY);
        let cur = target;
        while (cur && cur !== document.body && cur !== document.documentElement) {
            if (cur.nodeType === 1) {
                try {
                    const cs = window.getComputedStyle(cur);
                    if (isHorizontal) {
                        const overflowX = cs.overflowX;
                        const scrollableX = (overflowX === 'auto' || overflowX === 'scroll') && cur.scrollWidth > cur.clientWidth + 1;
                        if (scrollableX) {
                            const atLeft = cur.scrollLeft <= 0 && deltaX < 0;
                            const atRight = cur.scrollLeft + cur.clientWidth >= cur.scrollWidth - 1 && deltaX > 0;
                            if (!atLeft && !atRight) return true;
                            if (deltaX === 0) return true;
                        }
                    }
                    const overflowY = cs.overflowY;
                    const scrollable = (overflowY === 'auto' || overflowY === 'scroll') && cur.scrollHeight > cur.clientHeight + 1;
                    if (scrollable) {
                        const atTop = cur.scrollTop <= 0 && deltaY < 0;
                        const atBottom = cur.scrollTop + cur.clientHeight >= cur.scrollHeight - 1 && deltaY > 0;
                        if (!atTop && !atBottom) return true;
                        if (deltaY === 0) return true;
                    }
                } catch {}
            }
            if (cur === boundary) break;
            cur = cur.parentElement;
        }
        return false;
    }

    function onTouchStart(event) {
        touchStartX = event.touches?.[0]?.clientX ?? 0;
        touchStartY = event.touches?.[0]?.clientY ?? 0;
    }

    function onTouchMove(event) {
        if (!locked) return;
        const target = event.target;
        // Permite interação e rolagem dentro do SGC Keyboard (sugestões, gadgets, etc.)
        if (target?.closest?.('.sgc-kb-root')) return;
        if (isDraggingSheet()) {
            if (event.cancelable) event.preventDefault();
            return;
        }

        const list = openOverlays();
        const top = list.at(-1);
        if (!top) return;

        const currentX = event.touches?.[0]?.clientX ?? touchStartX;
        const currentY = event.touches?.[0]?.clientY ?? touchStartY;
        const deltaX = touchStartX - currentX;
        const deltaY = touchStartY - currentY;

        if (!top.contains(target) || !canScrollInside(target, top, deltaX, deltaY)) {
            if (event.cancelable) event.preventDefault();
        }
    }

    function lockScroll() {
        if (locked) return;
        locked = true;
        const scrollbarWidth = Math.max(0, window.innerWidth - document.documentElement.clientWidth);
        document.documentElement.style.setProperty('--sgc-scrollbar-comp', `${scrollbarWidth}px`);
        document.documentElement.classList.add('sgc-scroll-locked');
        document.body?.classList.add('sgc-scroll-locked');
        document.addEventListener('touchstart', onTouchStart, { passive: true, capture: true });
        document.addEventListener('touchmove', onTouchMove, { passive: false, capture: true });
    }

    function unlockScroll() {
        if (!locked) return;
        locked = false;
        document.documentElement.classList.remove('sgc-scroll-locked');
        document.body?.classList.remove('sgc-scroll-locked');
        document.documentElement.style.removeProperty('--sgc-scrollbar-comp');
        document.removeEventListener('touchstart', onTouchStart, true);
        document.removeEventListener('touchmove', onTouchMove, true);
    }

    function sync() {
        syncQueued = false;
        const hasOverlay = openOverlays().length > 0;
        if (hasOverlay) lockScroll();
        else unlockScroll();
    }

    function scheduleSync() {
        if (syncQueued) return;
        syncQueued = true;
        if (typeof queueMicrotask === 'function') queueMicrotask(sync);
        else requestAnimationFrame(sync);
    }

    function open(target) {
        const el = typeof target === 'string' ? document.getElementById(target) : target;
        if (!el) return false;
        const pendingTimer = closeTimers.get(el);
        if (pendingTimer) {
            window.clearTimeout(pendingTimer);
            closeTimers.delete(el);
        }
        if (el instanceof HTMLDialogElement) {
            if (!el.open && typeof el.showModal === 'function') el.showModal();
            else el.setAttribute('open', '');
        } else {
            el.classList.remove('is-closing');
            el.style.removeProperty('--campo-backdrop-alpha');
            el.hidden = false;
            void el.offsetWidth;
            el.classList.add('is-open');
            el.setAttribute('data-open', 'true');
            el.setAttribute('aria-hidden', 'false');
        }
        sync();
        return true;
    }

    function close(target, options = {}) {
        const el = typeof target === 'string' ? document.getElementById(target) : target;
        if (!el) return false;
        const pendingTimer = closeTimers.get(el);
        if (pendingTimer) {
            window.clearTimeout(pendingTimer);
            closeTimers.delete(el);
        }
        if (el instanceof HTMLDialogElement) {
            if (el.open) el.close();
            sync();
            return true;
        }

        const immediate = Boolean(options?.immediate)
            || window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

        el.classList.remove('is-open');
        el.removeAttribute('data-open');
        el.setAttribute('aria-hidden', 'true');

        if (immediate || !el.classList.contains('campo-overlay')) {
            el.classList.remove('is-closing');
            el.style.removeProperty('--campo-backdrop-alpha');
            el.hidden = true;
            sync();
            return true;
        }

        el.classList.add('is-closing');
        sync();
        const timer = window.setTimeout(() => {
            closeTimers.delete(el);
            if (!el.classList.contains('is-open')) {
                el.classList.remove('is-closing');
                el.style.removeProperty('--campo-backdrop-alpha');
                el.hidden = true;
                sync();
            }
        }, 235);
        closeTimers.set(el, timer);
        return true;
    }

    // Intercepta clique no backdrop enquanto o SGC Keyboard estiver aberto:
    // 1º toque fecha apenas o teclado e mantém o modal/sheet aberto.
    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!target || target.closest?.('.sgc-kb-root')) return;

        if (window.SgcKeyboard?.mobile?.visible) {
            const isBackdrop = typeof target.matches === 'function' && target.matches(BACKDROP_SELECTOR);
            if (isBackdrop) {
                event.preventDefault();
                event.stopImmediatePropagation?.();
                event.stopPropagation();
                window.SgcKeyboard.handleBack?.();
                return;
            }
        }

        const opener = target.closest?.('[data-campo-modal-open]');
        if (opener) {
            event.preventDefault();
            open(opener.getAttribute('data-campo-modal-open'));
            return;
        }

        const closer = target.closest?.('[data-campo-modal-close]');
        if (closer) {
            const overlay = closer.closest('.campo-overlay, [data-campo-modal], dialog[open]');
            if (overlay) {
                event.preventDefault();
                close(overlay);
            }
            return;
        }

        if (
            target.matches?.('.campo-overlay.is-open')
            && target.getAttribute('data-static-backdrop') !== 'true'
        ) {
            close(target);
        }
    }, true);

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        if (window.SgcKeyboard?.mobile?.visible) return;
        const modals = [...document.querySelectorAll('.campo-overlay.is-open')].filter(isVisibleOverlay);
        const top = modals.at(-1);
        if (top && top.getAttribute('data-static-backdrop') !== 'true') {
            event.preventDefault();
            close(top);
        }
    });

    const observer = new MutationObserver(scheduleSync);
    observer.observe(document.documentElement, {
        subtree: true,
        childList: true,
        attributes: true,
        attributeFilter: ['open', 'class', 'style', 'hidden', 'aria-hidden', 'aria-modal', 'data-open', 'inert'],
    });

    window.addEventListener('pageshow', scheduleSync);
    window.addEventListener('pagehide', unlockScroll);
    document.addEventListener('livewire:navigated', scheduleSync);

    window.SgcOverlayManager = Object.freeze({
        open,
        close,
        sync,
        isLocked: () => locked,
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', sync, { once: true });
    } else {
        sync();
    }
})();
