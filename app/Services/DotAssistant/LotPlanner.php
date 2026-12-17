<?php

namespace App\Services\DotAssistant;

final class LotPlanner
{
    /** Quantities stay in ten-thousandths. Bound subset search for large projects. */
    public static function plan(array $balances, array $destinations): array
    {
        $stock = array_map(fn ($value) => (int) bcmul((string) $value, '10000', 0), $balances);
        arsort($stock);
        $out = [];
        foreach ($destinations as $i => $destination) {
            $need = isset($destination['quantity']) ? (int) bcmul((string) $destination['quantity'], '10000', 0) : array_sum($stock);
            abort_if($need < 10 || $need > array_sum($stock), 422, 'Quantidade inválida ou saldo insuficiente.');
            $sets = [0 => []];
            foreach ($stock as $id => $qty) {
                if (! $qty || $qty > $need) {
                    continue;
                }
                foreach ($sets as $sum => $ids) {
                    $total = $sum + $qty;
                    if ($total > $need || (isset($sets[$total]) && count($sets[$total]) <= count($ids) + 1)) {
                        continue;
                    }
                    $sets[$total] = [...$ids, $id];
                    if ($total === $need) {
                        break 2;
                    }
                    if (count($sets) > 1500) {
                        break 2;
                    }
                }
            }
            foreach ($sets[$need] ?? array_keys($stock) as $id) {
                $take = min($need, $stock[$id]);
                if (! $take) {
                    continue;
                }
                abort_if($take < 10, 422, 'Fração insuficiente. Revise os lotes manualmente.');
                $stock[$id] -= $take;
                $need -= $take;
                $out[$id][] = ['customer_id' => $destination['customer_id'], 'quantity' => bcdiv((string) $take, '10000', 4)];
                if (! $need) {
                    break;
                }
            }
        }

        return $out;
    }
}
