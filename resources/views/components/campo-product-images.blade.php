@once
<script>
window.campoProductImage = (() => {
    const names = {{ Illuminate\Support\Js::from(\App\Support\CampoProductIcons::names()) }};
    const base = {{ Illuminate\Support\Js::from(asset(\App\Support\CampoProductIcons::DIRECTORY.'/svg').'/') }};
    return (product, size = 30, urlOnly = false) => {
        const name = String(product?.product_name || product?.name || product?.product || '').trim().normalize('NFD').replace(/\p{Diacritic}/gu,'').toLowerCase();
        const src = String(product?.icon_url || '');
        const key = Object.prototype.hasOwnProperty.call(names,name) ? names[name] : 'produto';
        const url = src.startsWith(base) && /^[\w-]+\.svg$/.test(src.slice(base.length)) && !src.endsWith('/produto.svg') ? src : base + key + '.svg';
        if (urlOnly) return url;
        const img = new Image(size, size);
        img.alt = '';
        img.loading = 'lazy';
        img.decoding = 'async';
        img.style.cssText = 'display:inline-block;vertical-align:middle;object-fit:contain;flex:none;max-width:100%;max-height:100%';
        img.src = url;
        return img.outerHTML;
    };
})();
</script>
@endonce
