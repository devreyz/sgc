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
        if (isset($actions['deliveries.summary']) && preg_match('/^(?:liste|listar|mostre|mostrar|buscar|pesquisar|ver|consultar) .*\b(?:entregas|distribuicoes)\b/', $text) && ! str_contains($text, 'minhas entregas')) {
            return 'deliveries.summary';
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
