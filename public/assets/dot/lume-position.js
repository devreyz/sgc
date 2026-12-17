const clamp = (value, max = 1) => Math.max(0, Math.min(max, value));
export function normalizePosition(point, bounds) {
    return {
        x: bounds.width > 0 ? clamp((point.x - bounds.left) / bounds.width) : 0.5,
        y: bounds.height > 0 ? clamp((point.y - bounds.top) / bounds.height) : 0.5
    };
}
export function pointFromPosition(position, bounds) {
    return {
        x: bounds.left + clamp(position.x) * bounds.width,
        y: bounds.top + clamp(position.y) * bounds.height
    };
}

/**
 * Controls ONE floating button. Floating mode sets the containing element's
 * position to fixed. The hidden safe-area element has position:fixed and inset
 * based on env(safe-area-inset-*). Put the host directly under body.
 * Supply a storage key scoped by the real authenticated user/device.
 */
export function mountLumePosition({ host, button, safeArea, key, onMove = () => {}, onDrag = () => {}, onActivate = () => {}, onPaint = () => {} }) {
    const preferred = { x: 0.94, y: 0.82 };
    let position = { ...preferred };
    try {
        const saved = JSON.parse(localStorage.getItem(key));
        if (saved && Number.isFinite(saved.x) && Number.isFinite(saved.y)) {
            position = { x: clamp(saved.x), y: clamp(saved.y) };
        }
    } catch {}
    let dragging = null, blocked = false, enabled = false;
    const controller = new AbortController();
    const { signal } = controller;
    const listen = (target, name, fn, options = {}) => target?.addEventListener(name, fn, { ...options, signal });
    function bounds() {
        const rect = safeArea.getBoundingClientRect();
        const vv = window.visualViewport;
        const left = vv ? vv.offsetLeft : 0;
        const top = vv ? vv.offsetTop : 0;
        const width = vv ? vv.width : window.innerWidth;
        const height = vv ? vv.height : window.innerHeight;
        const x = left + Math.max(0, rect.left), y = top + Math.max(0, rect.top);
        const right = left + width - Math.max(0, innerWidth - rect.right);
        const bottom = top + height - Math.max(0, innerHeight - rect.bottom);
        return { left: x, top: y, width: Math.max(0, right - x - host.offsetWidth), height: Math.max(0, bottom - y - host.offsetHeight) };
    }
    function paint() {
        if (!enabled) return;
        const area = bounds();
        const { x, y } = pointFromPosition(position, area);
        host.style.left = x + 'px';
        host.style.top = y + 'px';
        const left = x - area.left;
        const right = area.width - left;
        host.toggleAttribute('data-left', right > left);
        host.style.setProperty('--lume-room', Math.max(0, Math.max(left, right) - 10) + 'px');
        onPaint({x, y, area, width:host.offsetWidth, height:host.offsetHeight});
    }
    function save() {
        try { localStorage.setItem(key, JSON.stringify(position)); } catch {}
        onMove({ ...position });
    }
    function setPoint(x, y) {
        position = normalizePosition({ x, y }, bounds());
        paint();
    }
    function finish(event, cancel = false) {
        if (!dragging || (event && dragging.id !== event.pointerId)) return;
        const { id, moved, original } = dragging;
        dragging = null;
        if (button.hasPointerCapture?.(id)) button.releasePointerCapture(id);
        if (moved) {
            blocked = true;
            if (cancel) { position = original; paint(); } else save();
            onDrag(false);
        }
    }
    listen(button, 'pointerdown', event => {
        if (!enabled || event.button !== 0 || !event.isPrimary || dragging) return;
        blocked = false;
        const current = host.getBoundingClientRect();
        dragging = { id: event.pointerId, x: event.clientX, y: event.clientY, left: current.left, top: current.top, moved: false, original: { ...position } };
        try { button.setPointerCapture(event.pointerId); } catch {}
    });
    function track(event) {
        if (!dragging || dragging.id !== event.pointerId) return;
        const dx = event.clientX - dragging.x, dy = event.clientY - dragging.y;
        if (!dragging.moved && Math.hypot(dx, dy) < 6) return;
        if (!dragging.moved) { dragging.moved = true; blocked = true; onDrag(true, dx); }
        setPoint(dragging.left + dx, dragging.top + dy);
    }
    listen(window, 'pointermove', track, { passive: true });
    listen(window, 'pointerup', event => { track(event); finish(event); });
    listen(window, 'pointercancel', event => finish(event, true));
    listen(button, 'lostpointercapture', event => finish(event, true));
    listen(button, 'contextmenu', event => { if (enabled) event.preventDefault(); });
    listen(button, 'dragstart', event => event.preventDefault());
    listen(button, 'click', event => {
        if (blocked && event.detail !== 0) { blocked = false; event.preventDefault(); return; }
        onActivate(event);
    });
    listen(button, 'keydown', event => {
        if (!enabled || event.ctrlKey || event.altKey || event.metaKey) return;
        const directions = { ArrowUp: [0, -1], ArrowDown: [0, 1], ArrowLeft: [-1, 0], ArrowRight: [1, 0] };
        if (event.key === 'Home') {
            event.preventDefault(); position = { ...preferred }; paint(); save(); return;
        }
        const direction = directions[event.key];
        if (!direction) return;
        event.preventDefault();
        const p = pointFromPosition(position, bounds());
        const step = event.shiftKey ? 36 : 12;
        setPoint(p.x + step * direction[0], p.y + step * direction[1]); save();
    });
    function resize() { finish(null, true); paint(); }
    listen(window, 'resize', resize);
    listen(window, 'blur', () => finish(null, true));
    listen(window.visualViewport, 'resize', resize);
    listen(window.visualViewport, 'scroll', resize);
    return {
        enable(value) {
            finish(null, true);
            enabled = !!value;
            blocked = false;
            if (enabled) paint(); else { host.style.removeProperty('left'); host.style.removeProperty('top'); }
        },
        moveToCenter(x, y) { setPoint(x - host.offsetWidth / 2, y - host.offsetHeight / 2); save(); },
        reset() { position = { ...preferred }; paint(); save(); },
        destroy() { finish(null, true); controller.abort(); }
    };
}
