<?php

namespace App\Services\DotAssistant;

use App\Models\ServiceOrder;

final class ServiceActions
{
    public const ACTIONS = [
        'services.today' => ['orders', '/\b(ordem|ordens|agenda|servicos?|os (?=agendada|conclu|em andamento|cancelada))\b/', ['Quais são minhas ordens de hoje?', 'Próxima ordem'], [], ['range', 'status'], 'read', ['provider', 'home', 'services']],
    ];

    public function execute(DotContext $ctx, string $id, array $input): array
    {
        $text = $input['text'];
        $next = str_contains($text, 'proxima');
        $mine = preg_match('/\bminha/', $text) || ! $ctx->request->user()->checkPermissionTo('operate_all_service_orders_portal');
        if ($mine && ! $ctx->provider) {
            return ['message' => 'Não encontrei prestador ativo no seu perfil.'];
        }
        [$start,$end] = $input['range'] ?? [$ctx->today, $ctx->today];
        $q = ServiceOrder::where('tenant_id', $ctx->tenant->id)->with('service')
            ->when($mine, fn ($q) => $q->where('service_provider_id', $ctx->provider->id));
        $date = 'COALESCE(scheduled_at, scheduled_date)';
        if ($next) {
            $q->whereRaw("$date >= ?", [now()->toDateTimeString()])->where('operational_status', 'scheduled');
        } else {
            $q->whereRaw("DATE($date) BETWEEN ? AND ?", [$start, $end]);
            foreach (['agendada' => 'scheduled', 'andamento' => 'in_progress', 'conclu' => 'completed', 'cancelada' => 'cancelled', 'enviada' => 'submitted'] as $term => $status) {
                if (str_contains($text, $term)) {
                    $q->where('operational_status', $status);
                }
            }
        }
        $rows = $q->orderByRaw($date)->limit($next ? 1 : 20)->get();

        return [
            'message' => ($next ? 'Próxima ordem' : "Agenda · $start a $end").($rows->isEmpty() ? ' · Nenhuma ordem encontrada.' : ''),
            'items' => $rows->map(fn ($row) => [
                'text' => $row->number.' · '.$row->service?->name."\n".($row->scheduled_at ?? $row->scheduled_date)?->format('d/m/Y H:i'),
                'url' => $ctx->url('provider.orders.show', ['order' => $row->id]),
            ])->all(),
            'url' => $ctx->url('provider.orders'),
        ];
    }
}
