@once
<x-campo-product-images />
<style>
select[data-campo-select].campo-has-product {
    background-image:var(--campo-selected-icon);
    background-size:26px 26px;
    background-position:10px center;
    background-repeat:no-repeat;
    padding-inline-start:44px!important;
}
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const render = select => {
        const name = select.selectedOptions[0]?.dataset.productName;
        select.classList.toggle('campo-has-product', !!name);
        if (name) {
            const src = campoProductImage({name}, 26, true);
            select.style.setProperty('--campo-selected-icon', 'url("' + src + '")');
        }
    };
    document.querySelectorAll('select[data-campo-select]').forEach(render);
    document.addEventListener('change', event => {
        if (event.target.matches('select[data-campo-select]')) render(event.target);
    });
    document.addEventListener('reset', event => requestAnimationFrame(() => event.target.querySelectorAll('select[data-campo-select]').forEach(render)));
}, {once: true});
</script>
@endonce
