<?php

namespace App\Mcp;

use App\Enums\BillingStatus;
use App\Enums\CustomerReceiptStatus;
use App\Enums\DeliveryConferenceGroupingMode;
use App\Enums\DeliveryConferenceStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ProjectStatus;

final class McpFriendlyFormatter
{
    public static function roleLabel(string $role): string
    {
        $key = mb_strtolower(trim($role));

        return match ($key) {
            'admin' => 'Administrador',
            'super_admin' => 'Administrador Geral',
            'registrador_entregas' => 'Registrador de entregas',
            'visualizador_entregas' => 'Visualizador de entregas',
            'financeiro' => 'Financeiro',
            'tesoureiro' => 'Tesoureiro',
            'contador' => 'Contador',
            'associado' => 'Associado',
            'prestador_servico' => 'Prestador de serviço',
            'presidente' => 'Presidente',
            'secretario' => 'Secretário',
            default => mb_convert_case(str_replace(['_', '-'], ' ', $key), MB_CASE_TITLE, 'UTF-8'),
        };
    }

    /**
     * @param  list<string>  $roles
     * @return list<string>
     */
    public static function roleLabels(array $roles): array
    {
        $labels = array_values(array_unique(array_filter(
            array_map(fn (string $r): string => self::roleLabel($r), $roles),
            fn (string $label): bool => $label !== '',
        )));

        return $labels !== [] ? $labels : ['Membro'];
    }

    public static function scopeLabel(string $scope): string
    {
        $configured = config("mcp.scopes.{$scope}.label");
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return mb_convert_case(str_replace(['mcp:', '_', '-', ':'], ['', ' ', ' ', ' '], $scope), MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * @param  list<string>  $scopes
     * @return list<string>
     */
    public static function scopeLabels(array $scopes): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn (string $s): string => self::scopeLabel($s), $scopes),
            fn (string $label): bool => $label !== '',
        )));
    }

    public static function accessLevelLabel(bool $canWrite): string
    {
        return $canWrite
            ? 'Consulta e registro (sempre com sua confirmação antes de salvar)'
            : 'Somente consulta';
    }

    public static function healthStatusLabel(string $status): string
    {
        return match (mb_strtolower(trim($status))) {
            'healthy' => 'Tudo em ordem',
            'attention' => 'Requer atenção',
            'critical' => 'Exige ação urgente',
            default => 'Em verificação',
        };
    }

    public static function projectStatusLabel(?string $status): string
    {
        if ($status === null || $status === '') {
            return 'Não informado';
        }

        return ProjectStatus::tryFrom($status)?->getLabel()
            ?? match (mb_strtolower(trim($status))) {
                'unknown' => 'Não informado',
                default => mb_convert_case(str_replace(['_', '-'], ' ', $status), MB_CASE_TITLE, 'UTF-8'),
            };
    }

    public static function deliveryStatusLabel(?string $status): string
    {
        if ($status === null || $status === '') {
            return 'Não informado';
        }

        return DeliveryStatus::tryFrom($status)?->getLabel()
            ?? mb_convert_case(str_replace(['_', '-'], ' ', $status), MB_CASE_TITLE, 'UTF-8');
    }

    public static function billingStatusLabel(?string $status): string
    {
        if ($status === null || $status === '') {
            return 'Não informado';
        }

        return BillingStatus::tryFrom($status)?->getLabel()
            ?? mb_convert_case(str_replace(['_', '-'], ' ', $status), MB_CASE_TITLE, 'UTF-8');
    }

    public static function receiptStatusLabel(?string $status): string
    {
        if ($status === null || $status === '') {
            return 'Não informado';
        }

        return CustomerReceiptStatus::tryFrom($status)?->getLabel()
            ?? mb_convert_case(str_replace(['_', '-'], ' ', $status), MB_CASE_TITLE, 'UTF-8');
    }

    public static function conferenceStatusLabel(?string $status): string
    {
        if ($status === null || $status === '') {
            return 'Não informado';
        }

        return DeliveryConferenceStatus::tryFrom($status)?->label()
            ?? mb_convert_case(str_replace(['_', '-'], ' ', $status), MB_CASE_TITLE, 'UTF-8');
    }

    public static function conferenceGroupingLabel(?string $mode): string
    {
        if ($mode === null || $mode === '') {
            return 'Não informado';
        }

        return DeliveryConferenceGroupingMode::tryFrom($mode)?->label()
            ?? mb_convert_case(str_replace(['_', '-'], ' ', $mode), MB_CASE_TITLE, 'UTF-8');
    }

    public static function serviceStatusLabel(?string $status): string
    {
        if ($status === null || $status === '') {
            return 'Não informado';
        }

        return match (mb_strtolower(trim($status))) {
            'scheduled' => 'Agendada',
            'in_progress' => 'Em andamento',
            'submitted' => 'Enviada para aprovação',
            'completed' => 'Concluída',
            'approved' => 'Aprovada',
            'draft' => 'Rascunho',
            'cancelled' => 'Cancelada',
            'awaiting_payment' => 'Aguardando pagamento',
            'paid' => 'Paga',
            'billed' => 'Faturada',
            default => mb_convert_case(str_replace(['_', '-'], ' ', $status), MB_CASE_TITLE, 'UTF-8'),
        };
    }

    public static function operationTypeLabel(string $type): string
    {
        return match ($type) {
            'delivery.batch_create' => 'Registro de entregas em lote',
            'delivery.batch_approve' => 'Aprovação de entregas em lote',
            'delivery.batch_reject' => 'Rejeição de entregas em lote',
            'distribution.batch_create' => 'Distribuição de entregas em lote',
            'sales_project.upsert' => 'Criação ou atualização de projeto de venda',
            'accounting.billing_create' => 'Criação de faturamento contábil',
            'accounting.billing_discard' => 'Descarte de rascunho de faturamento',
            'conference.sheet_action' => 'Ação em folha de conferência',
            'service_order.action' => 'Ação em ordem de serviço',
            'service_resource.add' => 'Lançamento de insumo ou desconto em ordem de serviço',
            'service_expense.create' => 'Registro de despesa de serviço',
            'service_expense.action' => 'Atualização ou vínculo de despesa de serviço',
            'service_obligation.adjust' => 'Ajuste financeiro (desconto ou acréscimo) em ordem de serviço',
            'agent_action.undo' => 'Desfazer ação anterior',
            default => 'Operação registrada',
        };
    }

    public static function stagedStatusLabel(?string $status): string
    {
        return match (mb_strtolower(trim((string) $status))) {
            'pending' => 'Aguardando confirmação',
            'staged_for_confirmation' => 'Aguardando confirmação',
            'committing' => 'Em processamento',
            'committed' => 'Concluída',
            'cancelled' => 'Cancelada',
            'expired' => 'Expirada',
            default => 'Em andamento',
        };
    }

    public static function billingMismatchLabel(string $reason): string
    {
        return match ($reason) {
            'billed_without_receipt_id' => 'Marcada como faturada, mas sem vínculo com um recibo de cobrança',
            'receipt_not_found' => 'Vinculada a um recibo de cobrança não encontrado',
            default => 'Divergência no vínculo de faturamento',
        };
    }

    public static function conferenceActionLabel(string $action): string
    {
        return match ($action) {
            'create_draft' => 'Criar rascunho de folha de conferência',
            'issue' => 'Emitir folha de conferência',
            'review' => 'Registrar revisão da folha de conferência',
            'prepare_billing' => 'Gerar rascunho de faturamento',
            default => 'Atualizar folha de conferência',
        };
    }

    public static function serviceOrderActionLabel(string $action): string
    {
        return match ($action) {
            'create' => 'Criar ordem de serviço',
            'save_draft' => 'Salvar rascunho da execução',
            'start' => 'Iniciar execução da ordem de serviço',
            'submit' => 'Enviar execução para aprovação',
            'approve' => 'Aprovar execução da ordem de serviço',
            'request_correction' => 'Solicitar correção da execução',
            default => 'Atualizar ordem de serviço',
        };
    }

    public static function serviceResourceProviderLabel(?string $providedBy): string
    {
        return match (mb_strtolower(trim((string) $providedBy))) {
            'organization' => 'Organização',
            'provider' => 'Prestador',
            'customer' => 'Cliente / Beneficiário',
            'third_party' => 'Terceiro',
            default => 'Não informado',
        };
    }

    public static function serviceResourceEffectLabel(?string $effect): string
    {
        return match (mb_strtolower(trim((string) $effect))) {
            'information_only' => 'Apenas registro informativo',
            'deduct_from_receivable' => 'Descontar do valor a receber do cliente',
            'add_to_receivable' => 'Acrescentar ao valor a receber do cliente',
            'reimburse_provider' => 'Reembolsar o prestador',
            'create_association_expense' => 'Lançar como despesa da organização',
            default => 'Não informado',
        };
    }

    public static function serviceExpenseStatusLabel(?string $status): string
    {
        return match (mb_strtolower(trim((string) $status))) {
            'pending' => 'Em aberto',
            'overdue' => 'Vencida',
            'paid' => 'Paga',
            'partially_paid' => 'Parcialmente paga',
            'cancelled' => 'Cancelada',
            default => $status ? mb_convert_case(str_replace(['_', '-'], ' ', $status), MB_CASE_TITLE, 'UTF-8') : 'Não informado',
        };
    }

    public static function memberLabel(?string $name, ?string $nickname): string
    {
        $cleanName = trim((string) $name);
        $cleanNick = trim((string) $nickname);

        if ($cleanName !== '' && $cleanNick !== '' && mb_strtolower($cleanName) !== mb_strtolower($cleanNick)) {
            return "{$cleanName} ({$cleanNick})";
        }

        if ($cleanName !== '') {
            return $cleanName;
        }

        if ($cleanNick !== '') {
            return $cleanNick;
        }

        return 'Membro';
    }

    public static function agentLabel(?string $agentKey, ?string $fallback = null): string
    {
        if (is_string($agentKey) && $agentKey !== '') {
            $configured = config("mcp.agents.{$agentKey}.label");
            if (is_string($configured) && $configured !== '') {
                return $configured;
            }
        }

        return ($fallback !== null && trim($fallback) !== '') ? trim($fallback) : 'Assistente';
    }

    public static function serviceFieldPhaseLabel(?string $phase): string
    {
        return match (mb_strtolower(trim((string) $phase))) {
            'order' => 'Abertura',
            'execution' => 'Execução',
            'closing' => 'Encerramento',
            default => $phase ? mb_convert_case(str_replace(['_', '-'], ' ', $phase), MB_CASE_TITLE, 'UTF-8') : 'Geral',
        };
    }
}
