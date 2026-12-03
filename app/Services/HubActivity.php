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
    public function agenda(User $user, Tenant $tenant): array
    {
        $start = CarbonImmutable::today('America/Sao_Paulo');
        $end = $start->addDays(6);
        $date = 'DATE(COALESCE(scheduled_at, scheduled_date))';
        $query = ServiceOrder::query()->where('tenant_id', $tenant->id)
            ->whereIn('service_provider_id', ServiceProvider::query()->select('id')
                ->where('tenant_id', $tenant->id)->where('user_id', $user->id)->where('status', true))
            ->where(fn ($query) => $query->whereNull('operational_status')->orWhere('operational_status', '!=', 'cancelled'));
        $counts = $query->whereRaw("$date BETWEEN ? AND ?", [$start->toDateString(), $end->toDateString()])
            ->selectRaw("$date AS day, COUNT(*) AS total")->groupByRaw($date)->pluck('total', 'day');
        $days = collect(range(0, 6))->map(function (int $offset) use ($start, $counts): array {
            $day = $start->addDays($offset);

            return ['label' => $day->format('d/m'), 'count' => (int) $counts->get($day->toDateString(), 0)];
        });

        $total = $days->sum('count');

        return [
            'title' => 'Minha agenda',
            'unit' => $total === 1 ? 'ordem agendada' : 'ordens agendadas',
            'url' => route('provider.dashboard', ['tenant' => $tenant->slug]),
            'days' => $days,
            'total' => $total,
            'max' => max(1, $days->max('count')),
            'period' => $start->format('d/m').' - '.$end->format('d/m'),
        ];
    }

    public function deliveries(User $user, Tenant $tenant, bool $personal, CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $start->addMonth();
        $today = CarbonImmutable::today('America/Sao_Paulo')->toDateString();
        $query = ProductionDelivery::query()->where('tenant_id', $tenant->id)->whereNull('parent_delivery_id');
        if ($personal) {
            $query->whereIn('associate_id', Associate::query()->select('id')
                ->where('tenant_id', $tenant->id)->where('user_id', $user->id));
        }
        $counts = $query->where('delivery_date', '>=', $start->toDateString())
            ->where('delivery_date', '<', $end->toDateString())
            ->selectRaw('DATE(delivery_date) AS day, COUNT(*) AS total')->groupByRaw('DATE(delivery_date)')->pluck('total', 'day');
        $days = collect(range(0, $start->daysInMonth - 1))->map(function (int $offset) use ($start, $counts, $today): array {
            $day = $start->addDays($offset);
            $date = $day->toDateString();

            return ['date' => $date, 'day' => $day->day, 'count' => (int) $counts->get($date, 0), 'today' => $date === $today];
        });
        $total = $days->sum('count');

        return [
            'month' => $start->format('Y-m'),
            'label' => ucfirst($start->locale('pt_BR')->translatedFormat('F \d\e Y')),
            'previous' => $start->format('Y-m') === '1000-01' ? null : $start->subMonth()->format('Y-m'),
            'next' => $start->format('Y-m') === '9998-12' ? null : $end->format('Y-m'),
            'days' => $days,
            'total' => $total,
            'max' => max(1, $days->max('count')),
            'title' => $personal ? 'Minhas entregas' : 'Entregas registradas',
            'url' => route($personal ? 'associate.deliveries' : 'delivery.projects-list', ['tenant' => $tenant->slug]),
        ];
    }
}
