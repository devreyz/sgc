@php
    $editor = $product ? 'edit-product-'.$product->id : 'new-product';
    $value = fn ($key, $default) => old('price_editor') === $editor ? old($key, $default) : $default;
@endphp
<form method="post" action="{{ route('product-prices.product', $product ? [$tenant, $product] : [$tenant]) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
    @csrf
    <input type="hidden" name="price_editor" value="{{ $editor }}">
    @if(old('price_editor') === $editor && $errors->any())
        <ul role="alert" class="text-sm sm:col-span-2">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    <label class="grid gap-1 text-sm">Nome<input class="ui-input" name="name" maxlength="255" value="{{ $value('name', $product?->name) }}" required></label>
    <label class="grid gap-1 text-sm">Unidade<input class="ui-input" name="unit" maxlength="10" value="{{ $value('unit', $product?->unit ?? 'kg') }}" required></label>
    <label class="grid gap-1 text-sm">Código interno<input class="ui-input" name="sku" maxlength="100" value="{{ $value('sku', $product?->sku) }}"></label>
    <label class="grid gap-1 text-sm">Tipo
        <select class="ui-input" name="type">
            @foreach(\App\Enums\ProductType::cases() as $type)
                <option value="{{ $type->value }}" @selected($value('type', $product?->type?->value ?? 'producao') === $type->value)>{{ $type->label() }}</option>
            @endforeach
        </select>
    </label>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="status" value="0"><input type="checkbox" name="status" value="1" @checked($value('status', $product?->status ?? true))> Ativo</label>
    <button class="ui-btn ui-btn--primary justify-self-start">Salvar produto</button>
</form>

