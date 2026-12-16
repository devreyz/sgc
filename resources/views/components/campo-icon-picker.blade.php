@props(['value' => null, 'inherited' => null, 'emptyLabel' => 'Usar ícone genérico', 'suggestion' => null])
<div class="grid gap-2 sm:col-span-2" data-campo-icon-picker data-base="{{ asset(\App\Support\CampoProductIcons::DIRECTORY) }}" data-inherited="{{ $inherited }}">
    <input type="hidden" name="icon_key" value="{{ $value }}">
    <div class="flex items-center flex-wrap gap-2">
        <img data-icon-preview width="44" height="44" class="rounded-xl" alt="" src="{{ \App\Support\CampoProductIcons::url($value, $inherited) }}">
        <button type="button" class="ui-btn ui-btn--soft" data-icon-open aria-expanded="false">Escolher ícone</button>
        <button type="button" class="ui-btn ui-btn--ghost" data-icon-reset>{{ $emptyLabel }}</button>
    </div>
    <div data-icon-panel hidden class="grid gap-2">
        <input class="ui-input w-full" data-icon-search value="{{ $suggestion }}" placeholder="Buscar produto ou nome regional" aria-label="Buscar ícone">
        <select class="ui-input w-full" data-icon-category aria-label="Categoria"><option value="">Todas as categorias</option></select>
        <div class="grid grid-cols-3 sm:grid-cols-4 gap-2" data-icon-results></div>
        <p class="text-sm" data-icon-status role="status"></p>
        <button type="button" data-icon-more class="ui-btn ui-btn--ghost">Mostrar mais</button>
    </div>
</div>
@once
    <style>[data-campo-icon-picker] [hidden]{display:none!important}</style>
    <script src="{{ asset('assets/campo-icons/picker.js') }}" defer></script>
@endonce
