(() => {
    const legacyIntentKey = 'sgc.route.navigation.intent';
    const pathOf = url => url.pathname.replace(/\/+$/, '') || '/';
    const toUrl = value => new URL(value, window.location.href);
    const relative = url => url.pathname + url.search + url.hash;

    try {
        sessionStorage.removeItem(legacyIntentKey);
    } catch {}

    function navigate(value) {
        let url;
        try {
            url = toUrl(value);
        } catch {
            return false;
        }
        const currentUrl = toUrl(location.href);
        if (url.origin !== currentUrl.origin) return false;

        // Mesma URL exata: evita recarregamento redundante e entradas duplicadas no histórico.
        if (relative(url) === relative(currentUrl)) return true;

        const samePath = pathOf(url) === pathOf(currentUrl);
        if (!samePath) {
            // Navegação padrão do navegador entre páginas (sem reescrita de histórico por path).
            return false;
        }

        // Âncora dentro da mesma página.
        if (url.search === currentUrl.search && url.hash) {
            const destination = document.getElementById(url.hash.slice(1));
            if (!destination) return false;
            history.replaceState(history.state, '', url.href);
            if (url.hash !== currentUrl.hash) {
                window.dispatchEvent(new HashChangeEvent('hashchange', {oldURL: currentUrl.href, newURL: url.href}));
            }
            destination.scrollIntoView();
            return true;
        }

        // Mesma rota com filtros (?query) diferentes: substitui a entrada atual para evitar loop no botão Voltar.
        location.replace(url.href);
        return true;
    }

    function back() {
        if (window.SgcKeyboard?.handleBack?.()) return true;
        if (window.sgcOverlayBack?.()) return true;

        const currentUrl = toUrl(location.href);
        const path = pathOf(currentUrl);
        const cardPortal = document.body?.hasAttribute('data-sgc-card-session')
            && /^\/[^/]+\/associate(?:\/dashboard)?$/.test(path);
        if (cardPortal) return false;

        // Delega ao histórico nativo do navegador / WebView.
        return null;
    }

    window.sgcRouteNavigation = {navigate, back};

    const backButton = document.querySelector('[data-sgc-route-back]');
    if (backButton && pathOf(toUrl(location.href)) !== '/') {
        backButton.hidden = false;
        backButton.addEventListener('click', () => {
            const handled = back();
            if (handled === null) history.back();
        });
    }

    document.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.altKey || event.metaKey || event.shiftKey) return;
        const link = event.target.closest?.('a[href]');
        if (!link || link.target || link.hasAttribute('download') || link.closest('[data-sgc-pdf], [data-sgc-nav-ignore], dialog[open], [role="dialog"][aria-modal="true"]')) return;
        if (navigate(link.href)) event.preventDefault();
    });

    document.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || form.closest('[data-sgc-nav-ignore], dialog[open]')) return;
        const submitter = event.submitter;
        const method = String(submitter?.hasAttribute('formmethod') ? submitter.formMethod : form.method).toLowerCase();
        const target = submitter?.hasAttribute('formtarget') ? submitter.formTarget : form.target;
        if (method !== 'get' || (target && target !== '_self')) return;
        const url = toUrl(submitter?.hasAttribute('formaction') ? submitter.formAction : form.action);
        if (url.origin !== location.origin || pathOf(url) !== pathOf(toUrl(location.href))) return;
        url.search = new URLSearchParams(Array.from(new FormData(form, submitter), ([name, value]) => [
            name, typeof value === 'string' ? value : value.name,
        ])).toString();
        if (navigate(url.href)) event.preventDefault();
    });
})();
