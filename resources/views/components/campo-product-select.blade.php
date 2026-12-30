@once
<x-campo-product-images />
<style>
select[data-campo-select].campo-has-product {
    background-image: var(--campo-selected-icon);
    background-size: 26px 26px;
    background-position: 10px center;
    background-repeat: no-repeat;
    padding-inline-start: 44px !important;
}
</style>
@push('scripts')
<script>
(() => {
    const syncProductSelectIcon = select => {
        if (!select || !select.matches?.('select[data-campo-select]')) return;
        const option = select.selectedOptions?.[0];
        const iconUrl = option?.dataset?.iconUrl || '';
        const name = option?.dataset?.productName || '';
        const src = iconUrl || (name && window.campoProductImage ? window.campoProductImage({ name }, 26, true) : '');
        select.classList.toggle('campo-has-product', Boolean(src));
        if (src) {
            select.style.setProperty('--campo-selected-icon', 'url("' + src + '")');
        } else {
            select.style.removeProperty('--campo-selected-icon');
        }
    };
    const init = () => {
        document.querySelectorAll('select[data-campo-select]').forEach(syncProductSelectIcon);
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
    document.addEventListener('change', event => {
        if (event.target?.matches?.('select[data-campo-select]')) syncProductSelectIcon(event.target);
    });
    document.addEventListener('reset', event => {
        requestAnimationFrame(() => event.target?.querySelectorAll?.('select[data-campo-select]').forEach(syncProductSelectIcon));
    });
})();
</script>
@endpush
@endonce
