<?php

namespace App\Services\DotAssistant;

use App\Models\PriceTable;
use App\Models\Product;
use App\Services\PricingService;

final class CatalogActions
{
    public const ACTIONS = [
        'products.price' => ['prices', '/preco|quanto custa|valor d/', ['Preço da banana'], ['product', 'table'], ['day'], 'read', ['product-prices']],
        'products.search' => ['products', '/produto|buscar|pesquis|procur/', ['Buscar alface'], ['term'], [], 'read', ['product-prices', 'home']],
    ];

    public function execute(DotContext $ctx, string $id, array $input): array
    {
        $search = $id === 'products.search';
        $tenant = $ctx->tenant->id;
        $term = trim(preg_replace('/^.*?(?:buscar|procurar|pesquisar|produtos?|preco|quanto custa|valor)\s*(?:d[aeo] |a |o )?/', '', $input['productTerm'] ?? $input['text']));
        if (! isset($input['product']) && in_array($term, ['', 'produto', 'produtos'], true)) {
            return ActionRegistry::ask('term', 'Qual o nome ou apelido do produto?');
        }
        $products = Product::where('tenant_id', $tenant)->where('status', true)->with('globalProduct')
            ->when(isset($input['product']), fn ($q) => $q->whereKey($input['product']),
                fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%$term%")->orWhereHas('globalProduct', fn ($g) => $g->where('active', true)->search($term))))
            ->orderBy('name')->limit(15)->get();
        if (! $products->count()) {
            return ActionRegistry::ask('term', 'Qual o nome ou apelido do produto?');
        }
        if ($search) {
            return [
                'message' => 'Produtos da organização · '.$products->count().' exibidos',
                'items' => $products->map(fn ($p) => ['text' => $p->name.' · '.$p->unit."\n".($p->globalProduct?->name ?? 'Sem vínculo global'),
                    'icon' => $p->icon_url, 'url' => $ctx->url('product-prices.product.show', ['product' => $p->id])])->all(),
                'url' => $ctx->url('product-prices.index', ['q' => $term]),
            ];
        }
        if ($products->count() > 1) {
            return ActionRegistry::ask('product', 'Qual apresentação?', $products->map(fn ($p) => ['label' => $p->name.' · '.$p->unit, 'value' => $p->id, 'icon' => $p->icon_url]));
        }
        $product = $products->first();
        $tables = PriceTable::where('tenant_id', $tenant)->where('active', true)->orderBy('name')
            ->when(isset($input['table']), fn ($q) => $q->whereKey($input['table']))->get()->filter(fn ($table) => $ctx->request->user()->can('view', $table));
        if ($tables->isEmpty()) {
            return ['message' => 'Nenhuma tabela ativa disponível para consulta.'];
        }
        if ($tables->count() > 1) {
            return ActionRegistry::ask('table', 'Qual tabela para '.$product->name.'?', $tables->map(fn ($t) => ['label' => $t->name, 'value' => $t->id])) + ['remember' => ['product' => $product->id]];
        }
        $table = $tables->first();
        $price = app(PricingService::class)->resolveTablePrice($product, $table, $input['day'] ?? $ctx->today);

        return ['message' => $table->name, 'items' => [['icon' => $product->icon_url, 'text' => $product->name.' · '.$product->unit."\n".($price['source'] === 'unpriced' ? 'Sem preço vigente' : 'R$ '.number_format((float) $price['sale_price'], 4, ',', '.'))]],
            'url' => $ctx->url('product-prices.show',['table' => $table->id])];
    }
}
