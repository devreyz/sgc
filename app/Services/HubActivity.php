<?php

namespace App\Services;

use App\Models\Associate;
use App\Models\ProductionDelivery;
use App\Models\ServiceOrder;
use App\Models\ServiceProvider;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;

final class HubActivity
{
    public function for(User $user, Tenant $tenant, array $portals): ?array
    {
        $today = CarbonImmutable::today('America/Sao_Paulo');
        $start = $today->subDays(6);
        $date = 'DATE(delivery_date)';
        if (in_array('provider', $portals, true)) {
            $start = $today;
            $date = 'DATE(COALESCE(scheduled_at, scheduled_date))';
            $title = 'Minha agenda';
            $units = ['ordem agendada', 'ordens agendadas'];
            $url = route('provider.dashboard', ['tenant' => $tenant->slug]);
            $query = ServiceOrder::query()->where('tenant_id', $tenant->id)
                ->whereIn('service_provider_id', ServiceProvider::query()->select('id')
                    ->where('tenant_id', $tenant->id)->where('user_id', $user->id)->where('status', true))
                ->where(fn ($query) => $query->whereNull('operational_status')->orWhere('operational_status', '!=', 'cancelled'));
        } elseif (in_array('member', $portals, true) || in_array('delivery', $portals, true)) {
            $personal = in_array('member', $portals, true);
            $title = $personal ? 'Minhas entregas' : 'Entregas registradas';
            $units = ['registro de entrega', 'registros de entrega'];
            $url = route($personal ? 'associate.deliveries' : 'delivery.projects-list', ['tenant' => $tenant->slug]);
            $query = ProductionDelivery::query()->where('tenant_id', $tenant->id)->whereNull('parent_delivery_id');
            if ($personal) {
                $query->whereIn('associate_id', Associate::query()->select('id')
                    ->where('tenant_id', $tenant->id)->where('user_id', $user->id));
            }
        } else {
            return null;
        }

        $end = $start->addDays(6);
        $counts = $query->whereRaw("$date BETWEEN ? AND ?", [$start->toDateString(), $end->toDateString()])
            ->selectRaw("$date AS day, COUNT(*) AS total")->groupByRaw($date)->pluck('total', 'day');
        $days = collect(range(0, 6))->map(function (int $offset) use ($start, $counts): array {
            $day = $start->addDays($offset);

            return ['label' => $day->format('d/m'), 'count' => (int) $counts->get($day->toDateString(), 0)];
        });

        $total = $days->sum('count');

        return [
            'title' => $title,
            'unit' => $total === 1 ? $units[0] : $units[1],
            'url' => $url,
            'days' => $days,
            'total' => $total,
            'max' => max(1, $days->max('count')),
            'period' => $start->format('d/m').' - '.$end->format('d/m'),
        ];
    }
}
