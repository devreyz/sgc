(() => {
    const stateKey = 'sgcRouteNavigation';
    const intentKey = 'sgc.route.navigation.intent';
    const known = new Set([
        'accounting', 'associate', 'buyer', 'delivery', 'delivery-viewer', 'drive',
        'finance', 'notifications', 'pdv', 'pre-distributions', 'provider', 'secretary', 'services-management',
        'profile', 'wallet',
    ]);
    const files = /(?:^|\/)(?:data|download|export|open|pdf|preview|print|receipt|reprint|stream|beneficiary-copy)(?:\/|$)|-(?:data|json)(?:\/|$)|\.[a-z\d]{2,5}$/i;
    const projectSections = new Set(['associates', 'deliveries', 'planning', 'producers', 'product-limits', 'register']);
    const pathOf = url => url.pathname.replace(/\/+$/, '') || '/';
    const toUrl = value => new URL(value, window.location.href);
    const relative = url => url.pathname + url.search + url.hash;

    function describe(url) {
        if (url.origin !== location.origin) return null;
        const path = pathOf(url);
        if (path === '/' && !url.searchParams.has('apresentacao')) return {path, parent: null, portal: '/', tab: true};
        if (files.test(path)) return null;
        const [tenant, portal, ...parts] = path.slice(1).split('/');
        if (!tenant || !known.has(portal)) return null;
        const base = '/' + tenant + '/' + portal;
        if (portal === 'delivery' && parts[0] === 'projects' && projectSections.has(parts[2])) {
            const parent = parts[2] === 'planning' && parts.length > 3
                ? `${base}/projects/${parts[1]}/planning`
                : parts.length > 3 ? path.slice(0, path.lastIndexOf('/')) : base + '/projects';
            return {path, portal: base, parent, tab: false};
        }
        if (portal === 'delivery-viewer' && parts[0] === 'projects' && parts[1]) {
            const parent = parts.length > 2 ? `${base}/projects/${parts[1]}` : base;
            return {path, portal: base, parent, tab: false};
        }
        if (portal === 'secretary' && parts.length >= 2) {
            const parent = parts[0] === 'system-pdfs'
                ? base + '/system-pdfs'
                : base + (['layouts', 'templates'].includes(parts[0]) ? '?section=' + parts[0] : '');
            return {path, portal: base, parent, tab: false};
        }
        if ((portal === 'services-management' && parts[0] === 'orders' && parts.length === 2)
            || (portal === 'pre-distributions' && parts.length === 1 && /^\d+$/.test(parts[0]))) {
            return {path, portal: base, parent: base, tab: false};
        }
        if (parts.length >= 2 && ['associate', 'provider', 'finance', 'secretary', 'services-management', 'pre-distributions', 'delivery', 'buyer', 'accounting'].includes(portal)) {
            return {path, portal: base, parent: path.slice(0, path.lastIndexOf('/')), tab: false};
        }
        return {path, portal: base, parent: '/', tab: true};
    }

    function pending(value) {
        try {
            if (value === undefined) return JSON.parse(sessionStorage.getItem(intentKey));
            if (value === null) sessionStorage.removeItem(intentKey);
            else sessionStorage.setItem(intentKey, JSON.stringify({...value, expires: Date.now() + 30000}));
        } catch {}
        return null;
    }

    function stamp(past) {
        history.replaceState({
            ...history.state,
            [stateKey]: {id: crypto.randomUUID?.() ?? String(Date.now()), past},
        }, '');
    }

    function entry() {
        return history.state?.[stateKey];
    }

    function load(target, past, replace) {
        pending({target: pathOf(target), past});
        if (replace) location.replace(target.href);
        else location.assign(target.href);
    }

    function restore() {
        const intent = pending();
        const current = describe(toUrl(location.href));
        if (!current) return;
        if (intent?.expires < Date.now()) pending(null);
        else if (intent?.at && intent.at === entry()?.id) {
            pending(null);
            load(toUrl(intent.next), entry().past, true);
            return;
        } else if (intent?.target) {
            pending(null);
            if (intent.target === current.path) {
                stamp(intent.past);
                return;
            }
        }
        if (!entry()) stamp([]);
    }

    function navigate(value, tabShortcut = false) {
        const url = toUrl(value);
        const currentUrl = toUrl(location.href);
        const current = describe(currentUrl);
        const target = describe(url);
        if (!current || !target) return false;
        if (current.path === target.path && url.hash && url.search === currentUrl.search) {
            const destination = document.getElementById(url.hash.slice(1));
            if (!destination) return false;
            history.replaceState(history.state, '', url.href);
            if (url.hash !== currentUrl.hash) {
                window.dispatchEvent(new HashChangeEvent('hashchange', {oldURL: currentUrl.href, newURL: url.href}));
            }
            destination.scrollIntoView();
            return true;
        }
        if (relative(url) === relative(currentUrl)) return true;

        const state = entry();
        const past = state?.past ?? [];
        const ancestor = past.findLastIndex(item => pathOf(toUrl(item.url)) === target.path);
        if (ancestor >= 0) {
            history.go(ancestor - past.length);
            return true;
        }

        const samePortal = current.portal === target.portal;
        if (samePortal && target.tab && !current.tab && tabShortcut) {
            const portalIndex = past.findLastIndex(item => {
                const parent = describe(toUrl(item.url));
                return parent?.portal === current.portal && parent.tab;
            });
            if (portalIndex >= 0) {
                pending({at: past[portalIndex].id, next: url.href});
                history.go(portalIndex - past.length);
                return true;
            }
        }

        const replace = current.path === target.path || target.path === '/'
            || (samePortal && (current.parent === target.parent || (current.parent && target.path === pathOf(toUrl(current.parent))) || (target.tab && tabShortcut)));
        load(url, replace ? past : [...past.slice(-39), {id: state?.id, url: relative(currentUrl)}], replace);
        return true;
    }

    function back() {
        if (window.sgcOverlayBack?.()) return true;
        const current = describe(toUrl(location.href));
        if (!current) return null;
        const cardPortal = document.body?.hasAttribute('data-sgc-card-session') && current.portal.endsWith('/associate');
        if (cardPortal && [current.portal, current.portal + '/dashboard'].includes(current.path)) return false;
        if (entry()?.past.length) {
            history.back();
            return true;
        }
        const parent = cardPortal && current.parent === '/' ? current.portal : current.parent;
        return parent ? navigate(parent, true) : false;
    }

    restore();
    window.addEventListener('pageshow', restore);
    window.addEventListener('popstate', restore);
    window.sgcRouteNavigation = {navigate, back};
    const backButton = document.querySelector('[data-sgc-route-back]');
    const current = describe(toUrl(location.href));
    if (backButton && current && !current.tab) {
        backButton.hidden = false;
        backButton.addEventListener('click', back);
    }

    document.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.altKey || event.metaKey || event.shiftKey) return;
        const link = event.target.closest?.('a[href]');
        if (!link || link.target || link.hasAttribute('download') || link.closest('[data-sgc-pdf], [data-sgc-nav-ignore], dialog[open], [role="dialog"][aria-modal="true"]')) return;
        if (navigate(link.href, link.hasAttribute('data-nav-key'))) event.preventDefault();
    });

    document.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || form.closest('[data-sgc-nav-ignore], dialog[open]')) return;
        const submitter = event.submitter;
        const method = submitter?.hasAttribute('formmethod') ? submitter.formMethod : form.method;
        const target = submitter?.hasAttribute('formtarget') ? submitter.formTarget : form.target;
        if (method !== 'get' || (target && target !== '_self')) return;
        const url = toUrl(submitter?.hasAttribute('formaction') ? submitter.formAction : form.action);
        if (pathOf(url) !== pathOf(toUrl(location.href))) return;
        url.search = new URLSearchParams(Array.from(new FormData(form, submitter), ([name, value]) => [
            name, typeof value === 'string' ? value : value.name,
        ])).toString();
        if (navigate(url.href)) event.preventDefault();
    });
})();
