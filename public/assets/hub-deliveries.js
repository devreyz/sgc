(() => {
    const chart = document.querySelector('[data-hub-delivery-chart]');
    if (!chart) return;

    const viewport = chart.querySelector('[data-delivery-scroll]');
    const status = chart.querySelector('[data-delivery-status]');
    const previousButton = chart.querySelector('[data-delivery-back]');
    const nextButton = chart.querySelector('[data-delivery-forward]');
    const edgeDistance = 80;
    let lastScrollLeft = viewport.scrollLeft;
    let loading = false;
    let touchStart = null;

    const distanceFromEnd = () => viewport.scrollWidth - viewport.clientWidth - viewport.scrollLeft;
    const moveTo = left => {
        viewport.scrollLeft = left;
        lastScrollLeft = viewport.scrollLeft;
    };
    const goToMonth = month => {
        const offset = month.getBoundingClientRect().left - viewport.getBoundingClientRect().left;
        moveTo(viewport.scrollLeft + offset);
    };

    function updateScale() {
        const bars = [...viewport.querySelectorAll('[data-delivery-count]')];
        const max = bars.reduce((highest, day) => Math.max(highest, Number(day.dataset.deliveryCount)), 1);
        bars.forEach(day => {
            day.querySelector('.home-activity-track > span').style.setProperty('--bar-level', `${100 * Number(day.dataset.deliveryCount) / max}%`);
        });
    }

    async function loadMonth(direction, jump = false) {
        if (loading) return;

        const edge = direction < 0 ? viewport.firstElementChild : viewport.lastElementChild;
        const month = direction < 0 ? edge.dataset.previous : edge.dataset.next;
        if (!month) return;

        loading = true;
        viewport.setAttribute('aria-busy', 'true');
        const placeholderDelay = window.setTimeout(() => viewport.setAttribute('data-chart-loading', ''), 160);
        previousButton.disabled = nextButton.disabled = true;
        status.textContent = '';

        try {
            const url = new URL(chart.dataset.hubDeliveryChart, window.location.href);
            url.searchParams.set('month', month);
            const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok || response.redirected) throw new Error('Month unavailable');

            const fragment = document.createElement('template');
            fragment.innerHTML = (await response.text()).trim();
            const loaded = fragment.content.firstElementChild;
            if (loaded?.dataset.deliveryMonth !== month) throw new Error('Unexpected month');

            if (direction < 0) {
                const scrollLeft = viewport.scrollLeft;
                const width = viewport.scrollWidth;
                viewport.prepend(loaded);
                moveTo(scrollLeft + viewport.scrollWidth - width);
            } else {
                viewport.append(loaded);
            }
            updateScale();
            if (jump) goToMonth(loaded);
            status.textContent = '';
        } catch {
            status.textContent = 'Não foi possível carregar o mês. Use as setas para tentar novamente.';
        } finally {
            window.clearTimeout(placeholderDelay);
            viewport.removeAttribute('data-chart-loading');
            loading = false;
            previousButton.disabled = nextButton.disabled = false;
            viewport.setAttribute('aria-busy', 'false');
        }
    }

    function stepMonth(direction) {
        const center = viewport.getBoundingClientRect().left + viewport.clientWidth / 2;
        const visible = [...viewport.children].find(month => month.getBoundingClientRect().right > center) ?? viewport.lastElementChild;
        const target = direction < 0 ? visible.previousElementSibling : visible.nextElementSibling;
        if (target) goToMonth(target);
        else loadMonth(direction, true);
    }

    const today = viewport.querySelector('[data-delivery-today]');
    if (today) {
        const offset = today.getBoundingClientRect().left - viewport.getBoundingClientRect().left;
        moveTo(Math.max(0, offset - viewport.clientWidth / 3));
    }

    previousButton.addEventListener('click', () => stepMonth(-1));
    nextButton.addEventListener('click', () => stepMonth(1));
    viewport.addEventListener('scroll', () => {
        const left = viewport.scrollLeft;
        if (left < lastScrollLeft && left < edgeDistance) loadMonth(-1);
        else if (left > lastScrollLeft && distanceFromEnd() < edgeDistance) loadMonth(1);
        lastScrollLeft = left;
    }, { passive: true });

    // An outward gesture at an already reached edge does not emit a scroll event.
    viewport.addEventListener('wheel', event => {
        const delta = event.deltaX || (event.shiftKey ? event.deltaY : 0);
        if (delta < 0 && viewport.scrollLeft < 1) loadMonth(-1);
        else if (delta > 0 && distanceFromEnd() < 1) loadMonth(1);
    }, { passive: true });
    viewport.addEventListener('touchstart', event => {
        const touch = event.touches[0];
        touchStart = { x: touch.clientX, y: touch.clientY, left: viewport.scrollLeft < 1, right: distanceFromEnd() < 1 };
    }, { passive: true });
    viewport.addEventListener('touchend', event => {
        if (!touchStart) return;
        const touch = event.changedTouches[0];
        const offset = touch.clientX - touchStart.x;
        if (Math.abs(offset) > Math.max(40, Math.abs(touch.clientY - touchStart.y))) {
            if (offset > 0 && touchStart.left && viewport.scrollLeft < 1) loadMonth(-1);
            else if (offset < 0 && touchStart.right && distanceFromEnd() < 1) loadMonth(1);
        }
        touchStart = null;
    }, { passive: true });
    viewport.addEventListener('keydown', event => {
        if (event.key === 'ArrowLeft' && viewport.scrollLeft < 1) loadMonth(-1);
        else if (event.key === 'ArrowRight' && distanceFromEnd() < 1) loadMonth(1);
    });
})();
