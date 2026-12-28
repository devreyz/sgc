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

    function portalHomePath(base, portal) {
        if (portal === 'delivery') return base + '/projects';
        return base;
    }

    function isPortalHome(path, base, portal) {
        if (portal === 'delivery') return path === base || path === base + '/projects';
        if (portal === 'associate') return path === base || path === base + '/dashboard';
        return path === base;
    }

    function describe(url) {
        if (url.origin !== location.origin) return null;
        const path = pathOf(url);
        if (path === '/' && !url.searchParams.has('apresentacao')) {
            return {path, portal: '/', homePath: '/', parent: null, tab: true, home: true};
        }
        if (files.test(path)) return null;
        const [tenant, portal, ...parts] = path.slice(1).split('/');
        if (!tenant || !known.has(portal)) return null;
        const base = '/' + tenant + '/' + portal;
        const homePath = portalHomePath(base, portal);

        if (isPortalHome(path, base, portal)) {
            return {path, portal: base, homePath, parent: '/', tab: true, home: true};
        }

        if (portal === 'accounting') {
            if (parts[0] === 'reports') {
                return {path, portal: base, homePath, parent: homePath, tab: true, home: false};
            }
            if (parts[0] === 'billings') {
                return {path, portal: base, homePath, parent: base + '/processes', tab: false, home: false};
            }
            if (parts[0] === 'processes' && parts.length >= 2) {
                return {path, portal: base, homePath, parent: base + '/processes', tab: false, home: false};
            }
            if (parts[0] === 'fiscal' && parts.length >= 2) {
                return {path, portal: base, homePath, parent: base + '/fiscal', tab: false, home: false};
            }
            if (parts[0] === 'program-documents' && parts.length >= 2) {
                return {path, portal: base, homePath, parent: base + '/program-documents', tab: false, home: false};
            }
            if (parts[0] === 'document-verification') {
                return {path, portal: base, homePath, parent: homePath, tab: false, home: false};
            }
            return {path, portal: base, homePath, parent: homePath, tab: true, home: false};
        }

        if (portal === 'services-management') {
            if (parts[0] === 'orders') {
                return {path, portal: base, homePath, parent: homePath, tab: false, home: false};
            }
            if (parts.length >= 2) {
                return {path, portal: base, homePath, parent: base + '/' + parts[0], tab: false, home: false};
            }
            return {path, portal: base, homePath, parent: homePath, tab: true, home: false};
        }

        if (portal === 'provider') {
            if (parts.length >= 2) {
                return {path, portal: base, homePath, parent: base + '/' + parts[0], tab: false, home: false};
            }
            return {path, portal: base, homePath, parent: homePath, tab: true, home: false};
        }

        if (portal === 'delivery') {
            if (parts[0] === 'projects' && projectSections.has(parts[2])) {
                const parent = parts[2] === 'planning' && parts.length > 3
                    ? `${base}/projects/${parts[1]}/planning`
                    : parts.length > 3 ? path.slice(0, path.lastIndexOf('/')) : base + '/projects';
                return {path, portal: base, homePath, parent, tab: false, home: false};
            }
            if (parts.length >= 2) {
                return {path, portal: base, homePath, parent: path.slice(0, path.lastIndexOf('/')), tab: false, home: false};
            }
            return {path, portal: base, homePath, parent: homePath, tab: true, home: false};
        }

        if (portal === 'delivery-viewer') {
            if (parts[0] === 'projects' && parts[1]) {
                const parent = parts.length > 2 ? `${base}/projects/${parts[1]}` : base;
                return {path, portal: base, homePath, parent, tab: false, home: false};
            }
            return {path, portal: base, homePath, parent: homePath, tab: true, home: false};
        }

        if (portal === 'secretary') {
            if (parts.length >= 2) {
                const parent = parts[0] === 'system-pdfs'
                    ? base + '/system-pdfs'
                    : base + (['layouts', 'templates'].includes(parts[0]) ? '?section=' + parts[0] : '');
                return {path, portal: base, homePath, parent, tab: false, home: false};
            }
            return {path, portal: base, homePath, parent: homePath, tab: true, home: false};
        }

        if (portal === 'pre-distributions') {
            if (parts.length === 1 && /^\d+$/.test(parts[0])) {
                return {path, portal: base, homePath, parent: homePath, tab: false, home: false};
            }
            if (parts.length >= 2) {
                return {path, portal: base, homePath, parent: path.slice(0, path.lastIndexOf('/')), tab: false, home: false};
            }
            return {path, portal: base, homePath, parent: homePath, tab: true, home: false};
        }

        if (portal === 'finance') {
            if (parts[0] === 'management') {
                return {path, portal: base, homePath, parent: homePath, tab: parts.length === 1, home: false};
            }
            if (parts.length >= 2) {
                return {path, portal: base, homePath, parent: base + '/' + parts[0], tab: false, home: false};
            }
            return {path, portal: base, homePath, parent: homePath, tab: true, home: false};
        }

        if (parts.length >= 2 && ['associate', 'buyer', 'pdv'].includes(portal)) {
            return {path, portal: base, homePath, parent: base + '/' + parts[0], tab: false, home: false};
        }

        return {path, portal: base, homePath, parent: homePath, tab: true, home: false};
    }

    function pending(value) {
        try {
            if (value === undefined) return JSON.parse(sessionStorage.getItem(intentKey));
            if (value === null) sessionStorage.removeItem(intentKey);
            else sessionStorage.setItem(intentKey, JSON.stringify({...value, expires: Date.now() + 8000}));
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
        const samePortal = current.portal === target.portal;

        // Voltando para um ancestral SOMENTE dentro do mesmo portal ou para a Home (/) imediatamente anterior
        if (samePortal || target.path === '/') {
            const ancestor = past.findLastIndex(item => pathOf(toUrl(item.url)) === target.path);
            if (ancestor >= 0) {
                const offset = ancestor - past.length;
                if (offset < 0 && Math.abs(offset) <= past.length) {
                    pending(null);
                    history.go(offset);
                    return true;
                }
            }
        }

        // Troca entre portais diferentes: limpa qualquer intenção pendente e empilha normalmente
        if (!samePortal && target.path !== '/') {
            pending(null);
            load(url, [...past.slice(-39), {id: state?.id, url: relative(currentUrl)}], false);
            return true;
        }

        // Voltando para a home do portal quando ela ainda não está no histórico: empilha ou substitui subpágina mantendo '/' se existir
        if (samePortal && target.home) {
            if (current.home) {
                load(url, past, true);
                return true;
            }
            load(url, past, !current.tab);
            return true;
        }

        // Indo da home do portal para uma aba secundária ou subpágina: NUNCA substituir, preservar a home do portal!
        if (samePortal && current.home && !target.home) {
            load(url, [...past.slice(-39), {id: state?.id, url: relative(currentUrl)}], false);
            return true;
        }

        // Alternância por atalho de bottom nav para outra aba não-home do mesmo portal
        if (samePortal && !current.home && target.tab && !target.home && tabShortcut) {
            if (!current.tab) {
                const portalHomeIndex = past.findLastIndex(item => {
                    const parent = describe(toUrl(item.url));
                    return parent?.portal === current.portal && parent.home;
                });
                const branchStartIndex = portalHomeIndex >= 0 && portalHomeIndex + 1 < past.length
                    ? portalHomeIndex + 1
                    : past.findLastIndex(item => {
                        const parent = describe(toUrl(item.url));
                        return parent?.portal === current.portal && parent.tab && !parent.home;
                    });
                if (branchStartIndex >= 0) {
                    pending({at: past[branchStartIndex].id, next: url.href});
                    history.go(branchStartIndex - past.length);
                    return true;
                }
            }
            load(url, past, true);
            return true;
        }

        const replace = current.path === target.path
            || (samePortal && !current.home && !target.home && current.parent && current.parent === target.parent)
            || (samePortal && !target.home && current.parent && target.path === pathOf(toUrl(current.parent)));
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
    if (backButton && current && !current.home) {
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
