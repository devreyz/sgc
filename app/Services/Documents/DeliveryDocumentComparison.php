<?php

namespace App\Services\Documents;

use Illuminate\Support\Str;

final class DeliveryDocumentComparison
{
    public function compare(array $report, array $externalRows, bool $bySupplier): array
    {
        $internal = [];
        $products = [];
        foreach ($report['members'] as $member) {
            foreach ($member['rows'] as $row) {
                $internal[] = $row + ['cpf' => $member['cpf'], 'name' => $bySupplier ? $member['name'] : ''];
                $products[$this->normalize($row['product'])][$row['product_id']] = $row['product_id'];
            }
        }

        foreach ($externalRows as &$row) {
            $candidates = $products[$this->normalize($row['product'])] ?? [];
            $row['product_id'] ??= count($candidates) === 1 ? reset($candidates) : null;
            $row['ambiguous_product'] = $row['product_id'] === null && count($candidates) > 1;
        }
        unset($row);

        $local = $this->group($internal, $bySupplier);
        $outside = $this->group($externalRows, $bySupplier);
        $results = [];
        foreach (array_unique([...array_keys($local), ...array_keys($outside)]) as $key) {
            $expected = $local[$key] ?? null;
            $actual = $outside[$key] ?? null;
            $line = $expected ?? $actual;
            $fields = [];
            foreach (['quantity' => 10, 'gross' => 2] as $field => $scale) {
                if ($expected && $actual && bccomp($expected[$field], $actual[$field], $scale) !== 0) {
                    $fields[] = $field;
                }
            }
            $status = match (true) {
                $bySupplier && ! ProgramDeliveryReport::validCpf($line['cpf']) => 'identity_mismatch',
                $actual['ambiguous_product'] ?? false => 'ambiguous',
                $expected === null => 'missing_internal',
                $actual === null => 'missing_external',
                $fields !== [] => 'divergent',
                default => 'matched',
            };
            $results[] = [
                'label' => ($bySupplier ? $line['name'].' · ' : '').$line['product'].' · '.$line['unit'].' · R$ '.ProgramDeliveryReport::decimal($line['price'], max(4, strlen(rtrim(explode('.', $line['price'], 2)[1] ?? '', '0')))),
                'status' => $status, 'expected' => $expected, 'actual' => $actual, 'fields' => $fields,
            ];
        }

        return $results;
    }

    private function group(array $rows, bool $bySupplier): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $productKey = isset($row['product_id']) ? 'id:'.$row['product_id'] : 'name:'.$this->normalize($row['product']);
            $key = implode('|', [$bySupplier ? $row['cpf'] : '', $productKey, $this->normalize($row['unit']), bcadd($row['price'], '0', 10)]);
            $group = $groups[$key] ?? array_replace($row, ['quantity' => '0.0000000000', 'gross' => '0.00', 'distribution_ids' => [], 'sources' => []]);
            $group['quantity'] = bcadd($group['quantity'], $row['quantity'], 10);
            $group['gross'] = bcadd($group['gross'], $row['gross'], 2);
            $group['distribution_ids'] = array_merge($group['distribution_ids'], $row['distribution_ids'] ?? []);
            if (isset($row['source'])) {
                $group['sources'][] = $bySupplier ? $row['source']['beneficiary'].'.'.$row['source']['line'] : $row['source'];
            }
            $groups[$key] = $group;
        }

        return $groups;
    }

    private function normalize(string $value): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($value))));
    }
}
