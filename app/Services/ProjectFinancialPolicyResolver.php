<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ProjectType;
use App\Models\SalesProject;
use App\Support\FinancialPrecisionPolicy;
use DomainException;
use Illuminate\Support\Collection;

final class ProjectFinancialPolicyResolver
{
    public function resolve(SalesProject $project, int $tenantId, string $purpose): FinancialPrecisionPolicy
    {
        $type = $this->type($project, $tenantId);
        $base = match ($purpose) {
            'customer_billing' => FinancialPrecisionPolicy::customerBilling(),
            'associate_receipt' => FinancialPrecisionPolicy::associateReceipt(),
            'analytical_delivery' => FinancialPrecisionPolicy::analyticalDelivery(),
            'program_delivery' => FinancialPrecisionPolicy::programDelivery(),
            default => throw new DomainException('Finalidade de cálculo financeiro inválida.'),
        };

        $approval = $this->typeStatus($tenantId, $type);

        return new FinancialPrecisionPolicy(
            $base->id, $base->version, $base->rounding, $base->scale, $base->aggregation,
            $approval['effective_profile'], $type, $approval['approval_reference'],
        );
    }

    public function comparisonProfile(SalesProject $project, int $tenantId): ?array
    {
        $type = $this->type($project, $tenantId);
        $status = $this->typeStatus($tenantId, $type);

        return $status['profiles'] === [] ? null : $status + ['project_type' => $type];
    }

    public function typeStatus(int $tenantId, string $type): array
    {
        $default = [
            'effective_profile' => FinancialPrecisionPolicy::STANDARD,
            'profiles' => [],
            'status' => 'STANDARD',
            'approval_reference' => null,
        ];
        $type = strtolower($type);
        if ($tenantId <= 0 || $type === '' || ProjectType::tryFrom($type) !== null) {
            return $default;
        }
        $approval = config('financial_precision.conab_approvals.'.$tenantId.'.'.$type);
        if ($approval === null) {
            if (in_array($type, config('financial_precision.conab_comparison_types.'.$tenantId, []), true)) {
                $default['status'] = 'EXPERIMENTAL';
                $default['profiles'] = FinancialPrecisionPolicy::CONAB_PROFILES;
            }

            return $default;
        }
        $date = $approval['effective_from'] ?? '';
        $profile = $approval['profile'] ?? '';
        $reference = $approval['approval_reference'] ?? '';
        if (! is_array($approval) || ! is_string($date) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || ! in_array($profile, FinancialPrecisionPolicy::CONAB_PROFILES, true)
            || ! is_string($reference) || trim($reference) === '') {
            throw new DomainException('Configuração de homologação CONAB inválida para o tipo de projeto.');
        }

        if ($date > now()->toDateString()) {
            return array_replace($default, ['profiles' => FinancialPrecisionPolicy::CONAB_PROFILES, 'status' => 'SCHEDULED']);
        }

        return array_replace($default, ['effective_profile' => $profile, 'profiles' => [$profile],
            'status' => 'APPROVED', 'approval_reference' => trim($reference)]);
    }

    public function conabTypes(int $tenantId): array
    {
        $types = array_merge(config('financial_precision.conab_comparison_types.'.$tenantId, []),
            array_keys(config('financial_precision.conab_approvals.'.$tenantId, [])));

        return array_values(array_filter(array_unique($types),
            fn (string $type) => $this->typeStatus($tenantId, $type)['profiles'] !== []));
    }

    public function assertDistributions(Collection $distributions, int $tenantId, array $projectIds): void
    {
        $eligibleProjects = array_fill_keys($projectIds, true);
        foreach ($distributions as $distribution) {
            if ((int) $distribution->tenant_id !== $tenantId || ! isset($eligibleProjects[(int) $distribution->sales_project_id])) {
                throw new DomainException('A distribuição não pertence ao contexto deste cálculo financeiro.');
            }
        }
    }

    private function type(SalesProject $project, int $tenantId): string
    {
        if ($tenantId <= 0 || (int) $project->tenant_id !== $tenantId || (int) $project->getKey() <= 0) {
            throw new DomainException('O projeto não pertence ao contexto deste cálculo financeiro.');
        }

        return strtolower((string) $project->type);
    }
}
