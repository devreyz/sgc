const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const test = require('node:test');
const vm = require('node:vm');
const { join } = require('node:path');

const overlayBackScript = fs.readFileSync(join(__dirname, '../../public/assets/overlay-back.js'), 'utf8');
const controlsScript = fs.readFileSync(join(__dirname, '../../resources/js/campo-ui-controls.js'), 'utf8');

function createClassList(el) {
    const set = new Set();
    return {
        add: (...names) => names.forEach((n) => n && set.add(n)),
        remove: (...names) => names.forEach((n) => set.delete(n)),
        toggle(name, force) {
            const on = force === undefined ? !set.has(name) : Boolean(force);
            if (on) set.add(name);
            else set.delete(name);
            return on;
        },
        contains: (name) => set.has(name),
        toString: () => [...set].join(' '),
    };
}

function createFakeDOM({ mobile = true } = {}) {
    const docListeners = new Map();
    const winListeners = new Map();

    const addListener = (map, type, fn) => {
        if (!map.has(type)) map.set(type, []);
        map.get(type).push(fn);
    };
    const removeListener = (map, type, fn) => {
        const list = map.get(type);
        if (!list) return;
        const idx = list.indexOf(fn);
        if (idx >= 0) list.splice(idx, 1);
    };
    const emit = (map, type, event) => {
        for (const fn of [...(map.get(type) || [])]) {
            fn(event);
        }
    };

    class FakeEvent {
        constructor(type, opts = {}) {
            this.type = type;
            this.bubbles = Boolean(opts.bubbles);
            this.cancelable = Boolean(opts.cancelable);
            this.defaultPrevented = false;
            this.state = opts.state ?? null;
            this.key = opts.key;
            this.target = opts.target ?? null;
            this.clientY = opts.clientY ?? 0;
            this.pointerId = opts.pointerId ?? 1;
        }
        preventDefault() { this.defaultPrevented = true; }
        stopPropagation() {}
    }

    function matchesSimple(el, selector) {
        if (!el || !el.tagName) return false;
        return selector.split(',').some((raw) => {
            const part = raw.trim();
            if (!part) return false;
            if (part === 'button') return el.tagName === 'BUTTON';
            if (part === 'dialog[open]') return el.tagName === 'DIALOG' && el.hasAttribute('open');
            if (part === 'input[type="date"]') return el.tagName === 'INPUT' && el.type === 'date';
            if (part === 'input[type="datetime-local"]') return el.tagName === 'INPUT' && el.type === 'datetime-local';
            if (part === 'input[type="month"]') return el.tagName === 'INPUT' && el.type === 'month';
            if (part === 'select') return el.tagName === 'SELECT';
            if (part.startsWith('.')) return el.classList.contains(part.slice(1));
            if (part.includes(':not([data-sgc-ui-popover])')) {
                if (el.hasAttribute('data-sgc-ui-popover')) return false;
                return matchesSimple(el, part.replace(':not([data-sgc-ui-popover])', ''));
            }
            if (part === '[role="dialog"][aria-modal="true"]') {
                return el.getAttribute('role') === 'dialog' && el.getAttribute('aria-modal') === 'true';
            }
            if (part === '[role="alertdialog"][aria-modal="true"]') {
                return el.getAttribute('role') === 'alertdialog' && el.getAttribute('aria-modal') === 'true';
            }
            if (part === '[data-back-close]') return el.hasAttribute('data-back-close');
            if (part === '[data-sgc-ui-popover]') return el.hasAttribute('data-sgc-ui-popover');
            const attrMatch = /^(\.[a-z0-9-]+)(?:\[data-iso="([^"]+)"\])?$/i.exec(part);
            if (attrMatch) {
                return el.classList.contains(attrMatch[1].slice(1))
                    && (!attrMatch[2] || el.dataset.iso === attrMatch[2]);
            }
            if (part === '.sgc-cal-day.is-selected') return el.classList.contains('sgc-cal-day') && el.classList.contains('is-selected');
            if (part === '.sgc-cal-day.is-today') return el.classList.contains('sgc-cal-day') && el.classList.contains('is-today');
            if (part === '.sgc-cal-month-btn.is-selected') return el.classList.contains('sgc-cal-month-btn') && el.classList.contains('is-selected');
            if (part === '.sgc-cal-month-btn:not(:disabled)') return el.classList.contains('sgc-cal-month-btn') && !el.disabled;
            if (part === '.sgc-cal-day:not(.is-outside):not(:disabled)') return el.classList.contains('sgc-cal-day') && !el.classList.contains('is-outside') && !el.disabled;
            if (part === '.sgc-select-option.is-selected') return el.classList.contains('sgc-select-option') && el.classList.contains('is-selected');
            return false;
        });
    }

    class FakeElement {
        constructor(tagName) {
            this.tagName = String(tagName).toUpperCase();
            this.attrs = new Map();
            this.children = [];
            this.parentElement = null;
            this.classList = createClassList(this);
            this.dataset = {};
            this.style = {
                setProperty(k, v) { this[k] = v; },
                removeProperty(k) { delete this[k]; },
            };
            this.listeners = new Map();
            this.hidden = false;
            this.disabled = false;
            this.readOnly = false;
            this.required = false;
            this.tabIndex = 0;
            this._text = '';
            this._innerHTML = '';
            this._value = '';
            this.focused = false;
            this.form = null;
            this.id = '';
            this.type = '';
            this.min = '';
            this.max = '';
            this.size = 0;
            this.multiple = false;
            this.placeholder = '';
            this.label = '';
        }
        get isConnected() {
            let cur = this;
            while (cur) {
                if (cur === document.documentElement || cur === document.body) return true;
                cur = cur.parentElement;
            }
            return false;
        }
        get className() { return this.classList.toString(); }
        set className(val) {
            this.classList = createClassList(this);
            String(val || '').split(/\s+/).filter(Boolean).forEach((c) => this.classList.add(c));
        }
        get textContent() {
            if (this.children.length) return this.children.map((c) => c.textContent).join('');
            return this._text;
        }
        set textContent(val) {
            this.children = [];
            this._text = String(val ?? '');
        }
        get innerHTML() { return this._innerHTML; }
        set innerHTML(val) {
            this._innerHTML = String(val ?? '');
            this._text = this._innerHTML.replace(/<[^>]+>/g, '');
        }
        get value() { return this._value; }
        set value(val) { this._value = String(val ?? ''); }
        setAttribute(k, v) {
            this.attrs.set(k, String(v));
            if (k === 'id') this.id = String(v);
            if (k === 'type') this.type = String(v);
            if (k === 'hidden') this.hidden = true;
        }
        getAttribute(k) { return this.attrs.has(k) ? this.attrs.get(k) : null; }
        hasAttribute(k) { return this.attrs.has(k); }
        removeAttribute(k) {
            this.attrs.delete(k);
            if (k === 'hidden') this.hidden = false;
        }
        append(...nodes) {
            for (const node of nodes) {
                if (!node) continue;
                if (node.isFragment) {
                    this.append(...node.children);
                    continue;
                }
                if (node.parentElement) node.remove();
                node.parentElement = this;
                this.children.push(node);
            }
        }
        before(node) {
            if (!this.parentElement) return;
            const idx = this.parentElement.children.indexOf(this);
            if (idx >= 0) {
                node.parentElement = this.parentElement;
                this.parentElement.children.splice(idx, 0, node);
            }
        }
        replaceChildren(...nodes) {
            for (const child of this.children) child.parentElement = null;
            this.children = [];
            this.append(...nodes);
        }
        remove() {
            if (!this.parentElement) return;
            const idx = this.parentElement.children.indexOf(this);
            if (idx >= 0) this.parentElement.children.splice(idx, 1);
            this.parentElement = null;
        }
        contains(target) {
            let cur = target;
            while (cur) {
                if (cur === this) return true;
                cur = cur.parentElement;
            }
            return false;
        }
        closest(selector) {
            let cur = this;
            while (cur) {
                if (matchesSimple(cur, selector)) return cur;
                cur = cur.parentElement;
            }
            return null;
        }
        matches(selector) { return matchesSimple(this, selector); }
        querySelectorAll(selector) {
            const out = [];
            const walk = (node) => {
                for (const child of node.children) {
                    if (matchesSimple(child, selector)) out.push(child);
                    walk(child);
                }
            };
            walk(this);
            return out;
        }
        querySelector(selector) { return this.querySelectorAll(selector)[0] || null; }
        addEventListener(type, fn) { addListener(this.listeners, type, fn); }
        removeEventListener(type, fn) { removeListener(this.listeners, type, fn); }
        dispatchEvent(ev) {
            ev.target = ev.target || this;
            emit(this.listeners, ev.type, ev);
            return !ev.defaultPrevented;
        }
        click() {
            this.dispatchEvent(new FakeEvent('click', { bubbles: true, cancelable: true }));
        }
        focus() {
            document.activeElement = this;
            this.focused = true;
        }
        scrollIntoView() {}
        getBoundingClientRect() { return { top: 100, bottom: 144, left: 20, right: 260, width: 240, height: 44 }; }
        getClientRects() { return this.hidden ? [] : [this.getBoundingClientRect()]; }
        cloneNode() {
            const copy = new FakeElement(this.tagName);
            copy._text = this._text;
            copy.children = this.children.map((c) => c.cloneNode());
            return copy;
        }
        setPointerCapture() {}
        releasePointerCapture() {}
    }

    class FakeDialog extends FakeElement {
        constructor() {
            super('dialog');
            this.closeCalls = 0;
        }
        close() {
            this.closeCalls += 1;
            this.removeAttribute('open');
        }
    }

    class FakeSelect extends FakeElement {
        constructor() {
            super('select');
        }
        get options() {
            return this.children.filter((c) => c.tagName === 'OPTION');
        }
        get selectedIndex() {
            return this.options.findIndex((o) => o.selected);
        }
        get value() {
            const opt = this.options.find((o) => o.selected) || this.options[0];
            return opt ? opt.value : this._value;
        }
        set value(val) {
            this._value = String(val ?? '');
            this.options.forEach((o) => { o.selected = o.value === this._value; });
        }
    }

    class FakeInput extends FakeElement {
        constructor(type = 'text') {
            super('input');
            this.type = type;
        }
    }

    const html = new FakeElement('html');
    const body = new FakeElement('body');
    html.append(body);

    const document = {
        documentElement: html,
        body,
        readyState: 'complete',
        activeElement: null,
        createElement(tag) {
            const t = String(tag).toLowerCase();
            if (t === 'dialog') return new FakeDialog();
            if (t === 'select') return new FakeSelect();
            if (t === 'input') return new FakeInput();
            return new FakeElement(t);
        },
        createDocumentFragment() {
            return {
                isFragment: true,
                children: [],
                append(...nodes) { this.children.push(...nodes); },
            };
        },
        getElementById(id) {
            const walk = (node) => {
                if (node.id === id) return node;
                for (const c of node.children) {
                    const hit = walk(c);
                    if (hit) return hit;
                }
                return null;
            };
            return walk(html);
        },
        querySelector: (sel) => html.querySelector(sel),
        querySelectorAll: (sel) => html.querySelectorAll(sel),
        addEventListener: (type, fn) => addListener(docListeners, type, fn),
        removeEventListener: (type, fn) => removeListener(docListeners, type, fn),
        dispatchEvent: (ev) => emit(docListeners, ev.type, ev),
    };

    const historyStack = [{ state: { initial: true } }];
    let historyIndex = 0;
    const calls = { pushState: 0, back: 0 };

    const history = {
        get state() { return historyStack[historyIndex].state; },
        pushState(state) {
            calls.pushState += 1;
            historyStack.splice(historyIndex + 1, historyStack.length, { state });
            historyIndex += 1;
        },
        replaceState(state) {
            historyStack[historyIndex].state = state;
        },
        back() {
            calls.back += 1;
            if (historyIndex > 0) {
                historyIndex -= 1;
                emit(winListeners, 'popstate', new FakeEvent('popstate', { state: historyStack[historyIndex].state }));
            }
        },
    };

    const observers = [];
    class FakeMutationObserver {
        constructor(cb) { this.cb = cb; observers.push(this); }
        observe() {}
        disconnect() {}
    }

    const window = {
        document,
        history,
        location: { href: 'https://sgc.test/tenant-a/provider/orders' },
        innerWidth: mobile ? 390 : 1280,
        innerHeight: mobile ? 844 : 800,
        crypto,
        matchMedia: () => ({ matches: mobile, addEventListener() {}, removeEventListener() {} }),
        requestAnimationFrame: (cb) => { cb(); return 1; },
        addEventListener: (type, fn) => addListener(winListeners, type, fn),
        removeEventListener: (type, fn) => removeListener(winListeners, type, fn),
        dispatchEvent: (ev) => emit(winListeners, ev.type, ev),
        getComputedStyle: () => ({ visibility: 'visible' }),
    };

    const context = {
        window,
        document,
        history,
        location: window.location,
        crypto,
        HTMLElement: FakeElement,
        HTMLDialogElement: FakeDialog,
        HTMLSelectElement: FakeSelect,
        HTMLInputElement: FakeInput,
        MutationObserver: FakeMutationObserver,
        Event: FakeEvent,
        CSS: { escape: (s) => s },
        queueMicrotask: (fn) => fn(),
        setTimeout: (fn) => { fn(); return 1; },
        clearTimeout() {},
        getComputedStyle: window.getComputedStyle,
    };

    return { window, document, history, calls, observers, FakeEvent, FakeDialog, FakeSelect, FakeInput, context };
}

test('overlay-back closes keyboard, then custom controls, then dialog, and ignores data-sgc-ui-popover', () => {
    const env = createFakeDOM({ mobile: true });
    let kbOpen = true;
    let controlsOpen = true;

    env.window.SgcKeyboard = {
        handleBack: () => {
            if (!kbOpen) return false;
            kbOpen = false;
            return true;
        },
    };
    env.window.SgcCustomControls = {
        handleBack: () => {
            if (!controlsOpen) return false;
            controlsOpen = false;
            return true;
        },
    };

    const popover = env.document.createElement('div');
    popover.setAttribute('role', 'dialog');
    popover.setAttribute('aria-modal', 'true');
    popover.setAttribute('data-sgc-ui-popover', '1');
    env.document.body.append(popover);

    const dialog = env.document.createElement('dialog');
    dialog.setAttribute('open', '');
    env.document.body.append(dialog);

    vm.runInNewContext(overlayBackScript, env.context);

    // Popover with data-sgc-ui-popover does NOT add a duplicate history entry; only the dialog does.
    assert.equal(env.calls.pushState, 1);

    // 1st Back -> closes keyboard
    assert.equal(env.window.sgcOverlayBack(), true);
    assert.equal(kbOpen, false);
    assert.equal(controlsOpen, true);
    assert.equal(dialog.closeCalls, 0);

    // 2nd Back -> closes custom select/calendar
    assert.equal(env.window.sgcOverlayBack(), true);
    assert.equal(controlsOpen, false);
    assert.equal(dialog.closeCalls, 0);

    // 3rd Back -> closes dialog
    assert.equal(env.window.sgcOverlayBack(), true);
    assert.equal(dialog.closeCalls, 1);

    // Simulate MutationObserver syncing after dialog closes
    dialog.remove();
    env.observers.forEach((o) => o.cb([{ addedNodes: [] }]));

    // 4th Back -> nothing left to close
    assert.equal(env.window.sgcOverlayBack(), false);
});

test('Capacitor native: custom select closes via handleBack without pushing history', () => {
    const env = createFakeDOM({ mobile: true });
    env.window.Capacitor = { isNativePlatform: () => true };

    const select = env.document.createElement('select');
    const opt1 = env.document.createElement('option');
    opt1.value = 'a';
    opt1.textContent = 'Opção A';
    opt1.selected = true;
    const opt2 = env.document.createElement('option');
    opt2.value = 'b';
    opt2.textContent = 'Opção B';
    select.append(opt1, opt2);
    env.document.body.append(select);

    vm.runInNewContext(overlayBackScript, env.context);
    vm.runInNewContext(controlsScript, env.context);

    const trigger = env.document.querySelector('.sgc-select-trigger');
    assert.ok(trigger);
    trigger.click();

    assert.equal(env.window.SgcCustomControls.isOpen(), true);
    assert.equal(env.calls.pushState, 0);

    // Back closes select and returns true
    assert.equal(env.window.sgcOverlayBack(), true);
    assert.equal(env.window.SgcCustomControls.isOpen(), false);
    assert.equal(env.calls.back, 0);

    // Second Back returns false (no overlay remaining)
    assert.equal(env.window.sgcOverlayBack(), false);
});

test('Web/PWA: select pushes preserved history state, popstate closes it, and form.submit skips history.back', () => {
    const env = createFakeDOM({ mobile: true });

    const form = env.document.createElement('form');
    let submitted = 0;
    form.submit = () => { submitted += 1; };

    const select = env.document.createElement('select');
    select.form = form;
    const opt1 = env.document.createElement('option');
    opt1.value = 'open';
    opt1.textContent = 'Aberto';
    opt1.selected = true;
    const opt2 = env.document.createElement('option');
    opt2.value = 'done';
    opt2.textContent = 'Concluído';
    select.append(opt1, opt2);
    select.addEventListener('change', () => form.submit());
    form.append(select);
    env.document.body.append(form);

    vm.runInNewContext(controlsScript, env.context);

    const trigger = env.document.querySelector('.sgc-select-trigger');
    trigger.click();

    assert.equal(env.calls.pushState, 1);
    assert.equal(env.history.state.initial, true);
    assert.ok(env.history.state.sgcUiPopover);
    assert.equal(env.window.SgcCustomControls.isOpen(), true);

    // Browser Back (popstate) closes popover cleanly
    env.history.back();
    assert.equal(env.window.SgcCustomControls.isOpen(), false);
    const backsAfterPopstate = env.calls.back;

    // Reopen and close via sheet × button -> releases guard with history.back()
    trigger.click();
    assert.equal(env.window.SgcCustomControls.isOpen(), true);
    const closeBtn = env.document.querySelector('.sgc-sheet-close');
    assert.ok(closeBtn);
    assert.equal(closeBtn.hasAttribute('data-back-close'), true);
    closeBtn.click();
    assert.equal(env.window.SgcCustomControls.isOpen(), false);
    assert.equal(env.calls.back, backsAfterPopstate + 1);

    // Reopen and pick option whose change calls form.submit() -> MUST NOT call history.back()
    const backsBeforeSubmit = env.calls.back;
    trigger.click();
    const options = env.document.querySelectorAll('.sgc-select-option');
    assert.equal(options.length, 2);
    options[1].click();
    assert.equal(submitted, 1);
    assert.equal(select.value, 'done');
    assert.equal(env.window.SgcCustomControls.isOpen(), false);
    assert.equal(env.calls.back, backsBeforeSubmit);
});

test('custom calendar always renders 42 cells, supports days -> months -> years -> months -> days, and closes on Back', () => {
    const env = createFakeDOM({ mobile: true });
    const input = env.document.createElement('input');
    input.type = 'date';
    input.value = '2026-12-28';
    env.document.body.append(input);

    vm.runInNewContext(controlsScript, env.context);

    const trigger = env.document.querySelector('.sgc-date-trigger');
    assert.ok(trigger);
    trigger.click();

    assert.equal(env.window.SgcCustomControls.isOpen(), true);
    assert.equal(env.document.querySelectorAll('.sgc-cal-day').length, 42);

    const titleBtn = env.document.querySelector('.sgc-cal-title');
    assert.ok(titleBtn);

    // days -> months
    titleBtn.click();
    assert.equal(env.document.querySelectorAll('.sgc-cal-month-btn').length, 12);

    // months -> years
    titleBtn.click();
    const yearBtns = env.document.querySelectorAll('.sgc-cal-year-btn');
    assert.equal(yearBtns.length, 12);

    // years -> months -> days
    yearBtns[0].click();
    const monthBtns = env.document.querySelectorAll('.sgc-cal-month-btn');
    monthBtns[0].click();
    assert.equal(env.document.querySelectorAll('.sgc-cal-day').length, 42);

    // Back closes calendar
    assert.equal(env.window.SgcCustomControls.handleBack(), true);
    assert.equal(env.window.SgcCustomControls.isOpen(), false);
});

test('overlay-back lets SgcKeyboard absorb popstate without closing the underlying open dialog', () => {
    const env = createFakeDOM({ mobile: true });
    const dialog = env.document.createElement('dialog');
    dialog.setAttribute('open', '');
    env.document.body.append(dialog);

    let kbOpen = true;
    let kbBackCalls = 0;
    env.window.SgcKeyboard = {
        handleBack: () => {
            kbBackCalls += 1;
            if (!kbOpen) return false;
            kbOpen = false;
            return true;
        },
    };

    vm.runInNewContext(overlayBackScript, env.context);
    assert.equal(env.history.state && Boolean(env.history.state.sgcOverlayBack), true);

    // Popstate fired while keyboard is open -> keyboard closes, dialog stays open
    env.window.dispatchEvent(new env.FakeEvent('popstate', { state: {} }));
    assert.equal(kbBackCalls, 1);
    assert.equal(kbOpen, false);
    assert.equal(dialog.hasAttribute('open'), true);
});

test('custom select ignores pointerdown inside SGC Keyboard and backdrop closes only keyboard first', () => {
    const env = createFakeDOM({ mobile: true });
    let kbVisible = true;
    let kbClosedCount = 0;

    env.window.SgcKeyboard = {
        mobile: { get visible() { return kbVisible; } },
        handleBack: () => {
            if (!kbVisible) return false;
            kbVisible = false;
            kbClosedCount += 1;
            return true;
        },
    };

    const select = env.document.createElement('select');
    const opt1 = env.document.createElement('option');
    opt1.value = 'a';
    opt1.textContent = 'Opção A';
    select.append(opt1);
    env.document.body.append(select);

    const kbRoot = env.document.createElement('section');
    kbRoot.className = 'sgc-kb-root sgc-kb-mobile';
    const kbKey = env.document.createElement('button');
    kbRoot.append(kbKey);
    env.document.body.append(kbRoot);

    vm.runInNewContext(controlsScript, env.context);

    const trigger = env.document.querySelector('.sgc-select-trigger');
    assert.ok(trigger);
    trigger.click();
    assert.equal(env.window.SgcCustomControls.isOpen(), true);

    // Tapping a key inside .sgc-kb-root must NOT close the custom select
    env.document.dispatchEvent(new env.FakeEvent('pointerdown', { target: kbKey, bubbles: true }));
    assert.equal(env.window.SgcCustomControls.isOpen(), true);

    // Tapping the backdrop while keyboard is open closes ONLY the keyboard
    const backdrop = env.document.getElementById('sgc-ui-backdrop');
    assert.ok(backdrop);
    backdrop.click();
    assert.equal(kbClosedCount, 1);
    assert.equal(kbVisible, false);
    assert.equal(env.window.SgcCustomControls.isOpen(), true);

    // Tapping the backdrop again (with keyboard closed) closes the select
    backdrop.click();
    assert.equal(env.window.SgcCustomControls.isOpen(), false);
});
