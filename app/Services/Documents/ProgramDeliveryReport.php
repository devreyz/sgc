<?php

namespace App\Services\Documents;

use App\Models\SalesProject;
use App\Services\Accounting\AnalyticalDeliveryReport;
use App\Services\ProjectFinancialPolicyResolver;
use App\Support\Decimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

final class ProgramDeliveryReport
{
    public const KEY = 'paa_pre_transmission';
    public const VIEW = 'pdf.program-delivery-report';
    public const PNAE_KEY = 'pnae_supplier_delivery_report';
    public const PNAE_VIEW = 'pdf.pnae-supplier-delivery-report';

    public function __construct(
        private readonly AnalyticalDeliveryReport $deliveries,
        private readonly ProjectFinancialPolicyResolver $policies,
    ) {}

    public static function isPaa(SalesProject $project): bool
    {
        return strtolower((string) $project->type) === 'paa'
            || app(ProjectFinancialPolicyResolver::class)->typeStatus((int) $project->tenant_id, (string) $project->type)['profiles'] !== [];
    }

    public function build(SalesProject $project, array $filters): array
    {
        $policy = $this->policies->resolve($project, (int) $project->tenant_id, 'program_delivery');
        $source = $this->deliveries->distributions($project->tenant_id, [$project->id])
            ->whereBetween('distribution.delivery_date', [$filters['date_from'], $filters['date_to']])
            ->orderBy('distribution.id')->limit(10001)->select([
                'distribution.id', 'distribution.associate_id', 'distribution.customer_id', 'distribution.product_id',
                'distribution.quantity', 'distribution.unit_price', 'associate.cpf_cnpj as cpf', 'associate.nickname',
                'membership.tenant_name as member_name', 'product.name as product', 'product.unit',
            ])->get();

        if ($source->isEmpty() || $source->count() > 10000) {
            throw ValidationException::withMessages(['date_from' => $source->isEmpty()
                ? 'Nenhuma distribuição aprovada no período selecionado.'
                : 'Reduza o período para conferir até 10.000 distribuições por relatório.']);
        }

        $groups = [];
        $members = [];
        $usesConab = $policy->usesConab();
        foreach ($source as $row) {
            $unit = trim((string) $row->unit);
            $cpf = preg_replace('/\D/', '', (string) $row->cpf);
            if (! self::validCpf($cpf) || $unit === '' || $row->unit_price === null || bccomp($row->unit_price, '0', 4) <= 0) {
                throw ValidationException::withMessages(['date_from' => 'Confira o CPF, a unidade e o preço da distribuição nº '.$row->id.'.']);
            }
            $members[$row->associate_id] ??= [
                'name' => trim((string) $row->member_name) ?: (trim((string) $row->nickname) ?: 'Membro #'.$row->associate_id),
                'cpf' => $cpf, 'rows' => [], 'total' => '0.00',
            ];
            $group = implode(':', [$row->associate_id, $row->customer_id, $row->product_id]);
            $price = $row->unit_price;
            $groups[$group]['member'] = $row->associate_id;
            $line = $groups[$group]['prices'][$price] ?? [
                'product_id' => $row->product_id, 'product' => $row->product, 'unit' => $unit, 'price' => $price,
                'quantity' => '0.0000', 'gross' => '0', 'distribution_ids' => [],
            ];
            $quantity = Decimal::of($row->quantity);
            $line['quantity'] = (string) $quantity->plus($line['quantity']);
            $line['gross'] = (string) $quantity->multipliedBy($price)->plus($line['gross']);
            $line['distribution_ids'][] = $row->id;
            if ($usesConab) {
                $line['factors'][$row->id] = [$quantity, $price];
            }
            $groups[$group]['prices'][$price] = $line;
        }

        if (count($members) > 500 || array_sum(array_map(fn ($group) => count($group['prices']), $groups)) > 2000) {
            throw ValidationException::withMessages(['date_from' => 'Reduza o período para gerar até 500 fornecedores e 2.000 linhas no mesmo documento.']);
        }

        $total = '0.00';
        foreach ($groups as $group) {
            $member = &$members[$group['member']];
            $accumulated = Decimal::of('0');
            $rounded = '0.00';
            $factors = [];
            foreach ($group['prices'] as $line) {
                $line['exact_amount'] = $line['gross'];
                $accumulated = $accumulated->plus($line['exact_amount']);
                // The existing program document presents each price line as the increment of its rounded subtotal.
                if ($usesConab) {
                    $factors += $line['factors'];
                    ksort($factors, SORT_NUMERIC);
                    unset($line['factors']);
                }
                $cents = (string) $policy->round($policy->gross($accumulated, $factors));
                $line['gross'] = bcsub($cents, $rounded, 2);
                $rounded = $cents;
                $member['rows'][] = $line;
            }
            $member['total'] = bcadd($member['total'], $rounded, 2);
            $total = bcadd($total, $rounded, 2);
            unset($member);
        }

        return [
            'project' => $project->title, 'contract' => $project->contract_number,
            'date_from' => $filters['date_from'], 'date_to' => $filters['date_to'],
            'members' => collect($members)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(), 'total' => $total,
            'precision_policy' => $policy->metadata(),
        ];
    }

    public static function decimal(string $amount, int $scale): string
    {
        return Decimal::format(Decimal::of($amount), $scale, RoundingMode::Down);
    }

    public static function validCpf(string $cpf): bool
    {
        if (! preg_match('/^\d{11}$/D', $cpf) || str_repeat($cpf[0], 11) === $cpf) {
            return false;
        }

        foreach ([9, 10] as $position) {
            $sum = 0;
            for ($index = 0; $index < $position; $index++) {
                $sum += (int) $cpf[$index] * ($position + 1 - $index);
            }
            if ((int) $cpf[$position] !== ($sum * 10 % 11) % 10) {
                return false;
            }
        }

        return true;
    }
}
