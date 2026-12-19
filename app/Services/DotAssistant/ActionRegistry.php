<?php

namespace App\Services\DotAssistant;

final class ActionRegistry
{
    public function __construct(private array $modules = [CatalogActions::class, ServiceActions::class, DeliveryActions::class]) {}

    public function available(DotContext $context): array
    {
        $actions = [];
        foreach ($this->modules as $class) {
            foreach ($class::ACTIONS as $id => [$permission,$pattern,$examples,$required,$optional,$risk,$pages]) {
                if (! isset($context->permissions[$permission])) {
                    continue;
                }
                $response = $risk === 'write' ? 'preview' : 'result';
                $actions[$id] = compact('id', 'permission', 'pattern', 'examples', 'required', 'optional', 'risk', 'pages', 'response', 'class');
            }
        }

        return $actions;
    }

    public function resolve(array $actions, string $text): ?string
    {
        $intent = $this->classify($text);
        if ($intent !== null) {
            return isset($actions[$intent]) ? $intent : null;
        }
        foreach ($actions as $id => $action) {
            if (preg_match($action['pattern'], $text)) {
                return $id;
            }
        }
        if (app()->bound(IntentSuggestion::class)) {
            $suggestion = app(IntentSuggestion::class)->suggest($text, array_keys($actions));
            if (isset($actions[$suggestion]) && $actions[$suggestion]['risk'] === 'read') {
                return $suggestion;
            }
        }

        return null;
    }

    // A known but unavailable intent must never fall through to a different module.
    private function classify(string $text): ?string
    {
        $has = static fn (string $words): bool => (bool) preg_match('/\b(?:'.$words.')\b/', $text);
        $delivery = $has('entregas?|entregou|entreguei|entregaram|trouxe|recebi');
        $distribution = $has('distribuicao|distribuicoes|distribuid[ao]s?');
        $query = $has('quant[ao]s?|quais|qual|quem|saldo|resumo|total|listar?|liste|mostr[ae]|mostrar|ver|consult[ae]|consultar|confira|conferir|veja|exib[ai]|exibir|buscar|busque|pesquisar|pendentes?|aprovadas?');
        if ($has('nao|nunca|sem querer|desista|cancele|cancelar|evite')) {
            return '';
        }
        if ($has('agenda|ordens|ordem|servicos?|compromissos?|o s') && ! $delivery && ! $distribution) {
            return 'services.today';
        }
        if ($delivery || $distribution || $has('destino')) {
            $operations = [
                'excluir|exclua|apagar|apague|remover|remova' => $distribution ? 'distributions.delete' : 'deliveries.delete',
                'restaurar|restaure|recuperar|recupere' => $distribution ? 'distributions.restore' : '',
                'aprovar|aprove|aprova' => $delivery ? 'deliveries.approve' : '',
                'rejeitar|rejeite|devolver|devolva' => $delivery ? 'deliveries.adjust' : '',
                'alterar|altere|mudar|mude|trocar|troque|editar|edite|corrigir|corrija|corrige' =>
                    $has('destino') ? 'distributions.move' : ($distribution ? 'distributions.edit' : 'deliveries.edit'),
                'registre|registrar|lance|lancar|adicionar|adicione' => $distribution ? 'distributions.allocate' : 'deliveries.register',
            ];
            $matches = array_filter($operations, $has, ARRAY_FILTER_USE_KEY);
            if ($matches) {
                if (count($matches) !== 1 || ($delivery && $distribution) || $has('como|exemplo|posso|porque|por que|se|ou|antes de|depois de')) {
                    return '';
                }
                return reset($matches);
            }
            if ($has('minhas|meus|entreguei')) {
                return 'member.summary';
            }
            if ($query && ! $has('distribua|distribuir|prepare a distribuicao')) {
                return 'deliveries.summary';
            }
            if ($has('entregou|recebi|trouxe|nova entrega')) {
                return 'deliveries.register';
            }
            if (! $has('distribuir|distribua|distribui|prepare|para')) {
                return 'deliveries.summary';
            }
        }
        if ($has('distribua|distribuir|prepare a distribuicao')) {
            return $has('como|posso|exemplo|antes de|depois de') ? '' : 'distributions.allocate';
        }
        if ($has('precos?|custam?|custando|valor|vale') && ! $has('entregou|registrar|registre')) {
            return 'products.price';
        }
        if ($has('aprovadas?|pendentes?|resumo|saldo') && ! $has('para')) {
            return 'deliveries.summary';
        }
        if ($has('projetos?|paa|pnae') && ! $has('registrar|registre|distribua|distribuir|recebi|lancar|lance|saldo|restante|kg')) {
            return 'deliveries.project';
        }
        if ($has('produtos?|busque|pesquise|procure|encontre') && ! $delivery && ! $distribution) {
            return 'products.search';
        }

        return null;
    }

    public function execute(DotContext $context, string $id, array $input): array
    {
        $action = $this->available($context)[$id] ?? null;
        abort_unless($action, 403);

        return app($action['class'])->execute($context, $id, $input);
    }

    public static function ask(string $key, string $message, iterable $options = []): array
    {
        return ['type' => 'question', 'field' => $key, 'message' => $message, 'choices' => collect($options)->values()->all()];
    }
}
