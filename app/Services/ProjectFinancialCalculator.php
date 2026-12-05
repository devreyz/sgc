<?php

namespace App\Services;

use App\Models\ProjectFee;
use App\Models\SalesProject;
use App\Support\Decimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * Motor central de cálculo financeiro de projetos.
 *
 * Este serviço é a ÚNICA fonte de verdade para aplicação de taxas,
 * descontos e acréscimos sobre um valor bruto. Todos os pontos do
 * sistema (distribuição, faturamento, comprovante, relatório, portal)
 * DEVEM usar este serviço. Nenhuma tela pode calcular por conta própria.
 *
 * Ordem de precedência das taxas:
 *   1. ProjectFee ativos do projeto (se houver) — ordenados por sort_order
 *   2. Fallback: admin_fee_percentage do projeto como desconto percentual único
 *
 * Natureza das taxas:
 *   'discount'  → reduz o valor líquido (ex: taxa adm, frete)
 *   'accrual'   → aumenta o valor líquido (ex: bônus de produção, incentivo)
 *
 * Fórmula:
 *   Líquido = Bruto - Σ(descontos) + Σ(acréscimos)
 */
class ProjectFinancialCalculator
{
    private const SCALE = 8;

    /**
     * Calcula o breakdown financeiro completo para um valor bruto.
     *
     * @param  string  $gross  Valor bruto com precisão BCMath (string)
     * @return array{
     *   gross: string,
     *   fees: list<array{id: int|null, name: string, type: string, nature: string, rate: string, amount: string, label: string}>,
     *   total_discounts: string,
     *   total_accruals: string,
     *   total_fee: string,
     *   net: string,
     *   admin_fee_percentage_eff: string,
     * }
     */
    public function calculate(SalesProject $project, string $gross): array
    {
        $projectFees = $this->loadFees($project);
        $adminPct = (string) ($project->admin_fee_percentage ?? '0');
        $hasAdminFee = bccomp($adminPct, '0', 4) > 0;

        // Sem taxas de nenhum tipo → retorna zero
        if ($projectFees->isEmpty() && ! $hasAdminFee) {
            return $this->buildResult($gross, [], '0', '0');
        }

        // A taxa administrativa antiga existe apenas como fallback de projetos
        // que ainda nao possuem configuracao no motor moderno.
        if ($projectFees->isEmpty()) {
            return $this->fallbackCalculation($project, $gross);
        }

        return $this->applyFees($gross, $projectFees);
    }

    /**
     * Retorna apenas o total de taxas líquidas (desconto - acréscimo).
     * Atalho para casos onde só precisamos do fee total.
     */
    public function getTotalFee(SalesProject $project, string $gross): string
    {
        return $this->calculate($project, $gross)['total_fee'];
    }

    /**
     * Retorna o percentual efetivo de desconto líquido (para compatibilidade retroativa).
     * Calculado como: (total_fee / gross) * 100
     */
    public function getEffectivePercentage(SalesProject $project, string $gross): string
    {
        if (Decimal::of($gross)->isZero()) {
            return '0';
        }

        $totalFee = $this->getTotalFee($project, $gross);

        return (string) Decimal::of($totalFee)->multipliedBy(100)->dividedBy($gross, self::SCALE, RoundingMode::Down);
    }

    /**
     * Snapshot adequado para armazenamento em JSON.
     * Contém apenas as taxas aplicadas — sem o gross (que fica nas colunas da tabela).
     */
    public function buildSnapshot(SalesProject $project, string $gross): array
    {
        $result = $this->calculate($project, $gross);

        return [
            'fees' => $result['fees'],
            'total_discounts' => $result['total_discounts'],
            'total_accruals' => $result['total_accruals'],
            'total_fee' => $result['total_fee'],
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  Internals
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Calcula com uma coleção de taxas explicitamente fornecida (sem consulta ao BD).
     *
     * Usado pelo CustomerBillingReceiptService para aplicar customer_project_fees
     * em vez das project_fees padrão.
     *
     * Uma colecao vazia representa deliberadamente ausencia de taxas nesse
     * escopo. Taxas de cliente nunca usam project_fees nem a taxa legada.
     *
     * As taxas da coleção devem expor: name, type, nature, value, active (e o método calculate()).
     */
    public function calculateWithFees(SalesProject $project, string $gross, ?Collection $customFees = null): array
    {
        if ($customFees === null || $customFees->isEmpty()) {
            return $this->buildResult($gross, [], '0', '0');
        }

        return $this->applyFees($gross, $customFees);
    }

    private function loadFees(SalesProject $project)
    {
        if ($project->relationLoaded('fees')) {
            return $project->fees
                ->where('active', true)
                ->sortBy([
                    ['sort_order', 'asc'],
                    ['id', 'asc'],
                ])
                ->values();
        }

        return ProjectFee::where('sales_project_id', $project->id)
            ->where('active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    private function fallbackCalculation(SalesProject $project, string $gross): array
    {
        $pct = (string) ($project->admin_fee_percentage ?? '0');

        if (bccomp($pct, '0', 4) <= 0) {
            // Sem taxas
            return $this->buildResult($gross, [], '0', '0');
        }

        $amount = (string) Decimal::percentage($gross, $pct);

        $fees = [[
            'id' => null,
            'name' => 'Taxa Administrativa',
            'column_name' => 'Taxa Adm.',
            'type' => 'percentage',
            'nature' => 'discount',
            'rate' => $pct,
            'amount' => $amount,
            'label' => Decimal::format(Decimal::of($pct), 2, RoundingMode::HalfUp).'%',
        ]];

        return $this->buildResult($gross, $fees, $amount, '0');
    }

    private function applyFees(string $gross, $projectFees): array
    {
        $fees = [];
        $totalDiscounts = Decimal::of('0');
        $totalAccruals = Decimal::of('0');

        foreach ($projectFees as $fee) {
            $amount = $fee->calculate($gross);
            $nature = $fee->nature ?? 'discount';
            $typeLabel = $fee->type === 'percentage'
                ? Decimal::format(Decimal::of($fee->value), 2, RoundingMode::HalfUp).'%'
                : 'R$ '.Decimal::format(Decimal::of($fee->value), 2, RoundingMode::HalfUp);

            $fees[] = [
                'id' => $fee->id,
                'name' => $fee->name,
                'column_name' => $fee->receipt_column_name ?: $fee->name,
                'type' => $fee->type,
                'nature' => $nature,
                'rate' => (string) $fee->value,
                'amount' => $amount,
                'label' => $typeLabel,
            ];

            if ($nature === 'discount') {
                $totalDiscounts = $totalDiscounts->plus($amount);
            } else {
                $totalAccruals = $totalAccruals->plus($amount);
            }
        }

        return $this->buildResult($gross, $fees, (string) $totalDiscounts, (string) $totalAccruals);
    }

    private function buildResult(string $gross, array $fees, string $totalDiscounts, string $totalAccruals): array
    {
        // Líquido = Bruto - Descontos + Acréscimos
        $totalFee = Decimal::of($totalDiscounts)->minus($totalAccruals);
        $net = Decimal::of($gross)->minus($totalFee);

        // Percentual efetivo para retrocompatibilidade
        $effPct = ! Decimal::of($gross)->isZero()
            ? (string) $totalFee->multipliedBy(100)->dividedBy($gross, self::SCALE, RoundingMode::Down)
            : '0';

        return [
            'gross' => $gross,
            'fees' => $fees,
            'total_discounts' => $totalDiscounts,
            'total_accruals' => $totalAccruals,
            'total_fee' => (string) $totalFee,
            'net' => (string) $net,
            'admin_fee_percentage_eff' => $effPct,
        ];
    }
}
