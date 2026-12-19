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
export function mountLumePosition({ host, button, safeArea, key, onMove = () => {}, onDrag = () => {}, onActivate = () => {}, onPaint = () => {}, onDock }) {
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
    // The temporary offset never enters the saved position.
    let avoid=null, hoverTimer, restoreTimer, settleTimer;
    const controls='input,select,textarea,a,button,[contenteditable=true],[role=alert],[role=status],[role=button],[aria-invalid=true]';
    function settle() {
        if (!enabled || dragging || typeof document === 'undefined' || !document.elementsFromPoint) return;
        clearTimeout(settleTimer);
        settleTimer=setTimeout(()=>{
            if (!enabled || dragging || host.hasAttribute('data-chat') || document.hidden) return;
            const area=bounds(), preferredPoint=pointFromPosition(position,area);
            const width=host.offsetWidth, height=host.offsetHeight;
            const clear=({x,y})=>[[.5,.5],[.2,.3],[.8,.3],[.2,.7],[.8,.7]].every(([dx,dy])=>
                !document.elementsFromPoint(x+width*dx,y+height*dy).some(node=>
                    !host.contains(node) && node.closest(controls)));
            const options=[preferredPoint];
            for(const distance of [height+10,2*height+20]){
                for(const [dx,dy] of [[0,-1],[0,1],[-1,0],[1,0]]){
                    const x=preferredPoint.x+distance*dx, y=preferredPoint.y+distance*dy;
                    if(x>=area.left && x<=area.left+area.width && y>=area.top && y<=area.top+area.height)options.push({x,y});
                }
            }
            const free=options.find(clear);
            if(!free)return;
            clearTimeout(restoreTimer);
            avoid=free===preferredPoint ? null : normalizePosition(free,area);
            paint();
        },160);
    }
    listen(window,'scroll',settle,{passive:true,capture:true});
    function yieldSpace(event){
        clearTimeout(hoverTimer);
        if(!enabled || dragging || host.hasAttribute('data-chat') || host.contains(event.target))return;
        const target=event.target?.closest?.('input,select,textarea,a,button,[contenteditable=true],[tabindex]');
        const hover=event.type==='pointermove';
        if(hover && (event.pointerType!=='mouse'||!target))return;
        const move=()=>{
            if(dragging || !enabled || host.hasAttribute('data-chat') || !target?.isConnected)return;
            const rect=target.getBoundingClientRect(), box=host.getBoundingClientRect();
            if(rect.width>innerWidth*.95 && rect.height>120)return;
            if(rect.right<box.left-14||rect.left>box.right+14||rect.top>box.bottom+14||rect.bottom<box.top-14)return;
            const area=bounds();
            const candidates=[
                {x:box.left,y:rect.top-box.height-14},{x:box.left,y:rect.bottom+14},
                {x:rect.left-box.width-14,y:box.top},{x:rect.right+14,y:box.top}
            ].filter(p=>p.x>=area.left && p.y>=area.top && p.x<=area.left+area.width && p.y<=area.top+area.height);
            const distance=p=>Math.hypot(p.x-box.left,p.y-box.top);
            const next=candidates.sort((a,b)=>distance(a)-distance(b))[0];
            if(!next)return;
            avoid=normalizePosition(next,area);
            paint();
            clearTimeout(restoreTimer);
            const restore=()=>{
                if(dragging || host.hasAttribute('data-chat') || target===document.activeElement || target.matches(':hover')){
                    restoreTimer=setTimeout(restore,900);return;
                }
                avoid=null;paint();
            };
            restoreTimer=setTimeout(restore,2400);
        };
        if(hover)hoverTimer=setTimeout(move,220);else move();
    }
    listen(window,'focusin',yieldSpace);
    listen(window,'pointerdown',yieldSpace,{passive:true});
    listen(window,'pointermove',yieldSpace,{passive:true});
    function paint() {
        if (!enabled) return;
        const area = bounds();
        const { x, y } = pointFromPosition(avoid||position, area);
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
        avoid=null;clearTimeout(restoreTimer);
        position = normalizePosition({ x, y }, bounds());
        paint();
    }
    function finish(event, cancel = false) {
        if (!dragging || (event && dragging.id !== event.pointerId)) return;
        const { id, moved, original, shake } = dragging;
        dragging = null;
        if (button.hasPointerCapture?.(id)) button.releasePointerCapture(id);
        if (moved) {
            blocked = true;
            const dock = !cancel && onDock && shake?.strokes >= 4;
            if (cancel || dock) { position = original; if (!dock) paint(); } else save();
            onDrag(false);
            if (dock) onDock();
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
        // Count deliberate swings on one axis, ignoring jitter and slow corrections.
        if (onDock) {
            let shake = dragging.shake;
            if (!shake || event.timeStamp - shake.start > 850) {
                shake = dragging.shake = { start:event.timeStamp, x:shake ? dx : 0, y:shake ? dy : 0, strokes:0 };
            }
            const x = dx - shake.x, y = dy - shake.y;
            if (!shake.axis && Math.max(Math.abs(x), Math.abs(y)) >= 24)
                shake.axis = Math.abs(x) >= Math.abs(y) ? 'x' : 'y';
            if (shake.axis) {
                const delta = shake.axis === 'x' ? x : y;
                const direction = Math.sign(delta);
                if (direction === shake.direction || Math.abs(delta) >= 24) {
                    if (direction !== shake.direction) shake.strokes++;
                    shake.direction = direction;
                    shake[shake.axis] = shake.axis === 'x' ? dx : dy;
                }
            }
        }
        setPoint(dragging.left + dx, dragging.top + dy);
    }
    listen(window, 'pointermove', track, { passive: true });
    listen(window, 'pointerup', event => { track(event); finish(event); });
    listen(window, 'pointercancel', event => finish(event, true));
    listen(button, 'lostpointercapture', event => finish(event, true));
    listen(button, 'contextmenu', event => { if (enabled) event.preventDefault(); });
    listen(button, 'dragstart', event => event.preventDefault());
    listen(button, 'click', event => {
        if (!enabled) return;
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
    function resize() { finish(null, true); paint(); settle(); }
    listen(window, 'resize', resize);
    listen(window, 'blur', () => finish(null, true));
    listen(window.visualViewport, 'resize', resize);
    listen(window.visualViewport, 'scroll', resize);
    return {
        enable(value) {
            finish(null, true);
            enabled = !!value;
            blocked = false;
            if (enabled) { paint(); settle(); } else {
                clearTimeout(restoreTimer); avoid=null;
                host.style.removeProperty('left'); host.style.removeProperty('top');
            }
        },
        moveToCenter(x, y) { setPoint(x - host.offsetWidth / 2, y - host.offsetHeight / 2); save(); },
        reset() { avoid=null;position = { ...preferred }; paint(); save(); },
        destroy() { clearTimeout(settleTimer);clearTimeout(hoverTimer);clearTimeout(restoreTimer);finish(null, true); controller.abort(); }
    };
}
