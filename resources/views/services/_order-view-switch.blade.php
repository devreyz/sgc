<div class="order-view-switch" role="group" aria-label="Formato da listagem" hidden>
    <button type="button" data-view="table" aria-pressed="false"><i class="ph ph-table" aria-hidden="true"></i> Tabela</button>
    <button type="button" data-view="cards" aria-pressed="false"><i class="ph ph-squares-four" aria-hidden="true"></i> Cards</button>
</div>
<script>
(() => {
    const list = document.currentScript.closest('[data-order-list]');
    const control = list.querySelector('.order-view-switch');
    const buttons = control.querySelectorAll('[data-view]');
    const breakpoint = matchMedia(list.dataset.compactQuery);
    const key = 'sgc.orders.view.' + list.dataset.orderList;
    let preference;
    try { preference = localStorage.getItem(key); } catch {}

    function update() {
        const view = preference === 'table' || preference === 'cards'
            ? preference : (list.dataset.defaultView || (breakpoint.matches ? 'cards' : 'table'));
        list.dataset.orderView = view;
        buttons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.view === view)));
    }

    control.addEventListener('click', event => {
        const button = event.target.closest('[data-view]');
        if (!button) return;
        preference = button.dataset.view;
        try { localStorage.setItem(key, preference); } catch {}
        update();
    });
    breakpoint.addEventListener('change', update);
    update();
    control.hidden = false;
})();
</script>
