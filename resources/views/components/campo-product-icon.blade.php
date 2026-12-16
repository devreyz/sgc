@props(['product' => null, 'icon' => null, 'size' => 40])
<img src="{{ $product?->icon_url ?? \App\Support\CampoProductIcons::url($icon) }}" width="{{ $size }}" height="{{ $size }}" loading="lazy" decoding="async" alt="" class="shrink-0 rounded-xl object-contain">
