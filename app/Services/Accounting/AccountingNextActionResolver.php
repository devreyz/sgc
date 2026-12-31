<?php

namespace App\Services\Accounting;

use App\Enums\CustomerReceiptStatus;

class AccountingNextActionResolver
{
    /**
     * @return array{state: string, label: string, tone: string, next_action: string, next_action_key: string}
     */
    public function resolve(
        CustomerReceiptStatus|string|null $status,
        int $criticalIssues = 0,
        string $authorizationState = 'legacy_unsubmitted',
        ?array $fiscalGate = null,
        int $preparationIssues = 0,
    ): array {
        if ($criticalIssues > 0) {
            return [
                'state' => 'critical_inconsistency',
                'label' => 'Inconsistência crítica',
                'tone' => 'danger',
                'next_action' => 'Conferir a origem financeira',
                'next_action_key' => 'review_inconsistency',
            ];
        }

        $status = $status instanceof CustomerReceiptStatus ? $status : CustomerReceiptStatus::tryFrom((string) $status);

        if (($status === CustomerReceiptStatus::DRAFT || $status === null) && $preparationIssues > 0) {
            return [
                'state' => 'preparation_required',
                'label' => 'Dados a completar',
                'tone' => 'warning',
                'next_action' => 'Completar os itens e valores da cobrança',
                'next_action_key' => 'review_draft',
            ];
        }

        if ($status !== CustomerReceiptStatus::DRAFT) {
            if ($status === CustomerReceiptStatus::PAID) {
                return [
                    'state' => 'received',
                    'label' => 'Recebido',
                    'tone' => 'success',
                    'next_action' => 'Faturamento totalmente liquidado',
                    'next_action_key' => 'view_dossier',
                ];
            }

            if ($fiscalGate !== null) {
                $hardBlocks = collect($fiscalGate['blocks'] ?? [])->pluck('code')
                    ->intersect(['tenant_mismatch', 'financial_integrity_error']);
                if ($hardBlocks->isNotEmpty()) {
                    return ['state' => 'fiscal_blocked', 'label' => 'Dados a corrigir', 'tone' => 'danger', 'next_action' => 'Corrigir os dados indicados para gerar a folha', 'next_action_key' => 'review_fiscal_block'];
                }
            }

            $pendingAuthorization = match ($authorizationState) {
                'sent' => ['state' => 'awaiting_organization', 'label' => 'Aguardando comprador', 'tone' => 'warning', 'next_action' => 'Acompanhar conferência da organização compradora', 'next_action_key' => 'await_organization'],
                'correction_requested' => ['state' => 'correction_requested', 'label' => 'Correção solicitada', 'tone' => 'danger', 'next_action' => 'Revisar solicitação do comprador e reabrir ou reenviar', 'next_action_key' => 'review_correction'],
                'invalidated' => ['state' => 'authorization_invalidated', 'label' => 'Autorização invalidada', 'tone' => 'danger', 'next_action' => 'Enviar nova versão para conferência do comprador', 'next_action_key' => 'resend_authorization'],
                default => null,
            };
            if ($pendingAuthorization) {
                return $pendingAuthorization;
            }

            if ($status === CustomerReceiptStatus::PARTIALLY_PAID) {
                return [
                    'state' => 'partially_received',
                    'label' => 'Recebimento parcial',
                    'tone' => 'info',
                    'next_action' => 'Confirmar recebimento do saldo restante',
                    'next_action_key' => 'track_balance',
                ];
            }

            if ($authorizationState === 'authorized') {
                if ($fiscalGate === null || ($fiscalGate['ready'] ?? false)) {
                    return [
                        'state' => 'authorized',
                        'label' => 'Autorizado pelo comprador',
                        'tone' => 'success',
                        'next_action' => 'Confirmar recebimento quando o pagamento entrar',
                        'next_action_key' => 'register_payment',
                    ];
                }

                return $this->authorizedState($fiscalGate);
            }
        }

        return match ($status) {
            CustomerReceiptStatus::DRAFT, null => [
                'state' => 'preparing',
                'label' => 'Em preparação',
                'tone' => 'neutral',
                'next_action' => 'Conferir e fechar a cobrança',
                'next_action_key' => 'review_draft',
            ],
            CustomerReceiptStatus::PENDING_PAYMENT => [
                'state' => 'ready_for_authorization',
                'label' => 'Aguardando conferência ou recebimento',
                'tone' => 'warning',
                'next_action' => 'Enviar para conferência do comprador ou confirmar recebimento',
                'next_action_key' => 'send_authorization',
            ],
            CustomerReceiptStatus::PARTIALLY_PAID => [
                'state' => 'partially_received',
                'label' => 'Recebimento parcial',
                'tone' => 'info',
                'next_action' => 'Confirmar recebimento do saldo restante',
                'next_action_key' => 'track_balance',
            ],
            CustomerReceiptStatus::PAID => [
                'state' => 'received',
                'label' => 'Recebido',
                'tone' => 'success',
                'next_action' => 'Faturamento totalmente liquidado',
                'next_action_key' => 'view_dossier',
            ],
        };
    }

    private function authorizedState(?array $fiscalGate): array
    {
        if ($fiscalGate === null) {
            return ['state' => 'authorized', 'label' => 'Autorizada', 'tone' => 'success', 'next_action' => 'Aguardar a fase fiscal', 'next_action_key' => 'await_fiscal'];
        }

        if ($fiscalGate['ready'] ?? false) {
            return ['state' => 'ready_for_fiscal', 'label' => 'Pronto para emissão', 'tone' => 'success', 'next_action' => 'Preparar emissão', 'next_action_key' => 'prepare_fiscal'];
        }

        $codes = collect($fiscalGate['blocks'] ?? [])->pluck('code');
        if ($codes->contains(fn (string $code): bool => str_starts_with($code, 'fiscal_profile_') || in_array($code, ['document_type_missing', 'fiscal_amount_source_missing'], true))) {
            return ['state' => 'fiscal_configuration_required', 'label' => 'Configuração fiscal necessária', 'tone' => 'warning', 'next_action' => 'Configurar emissão', 'next_action_key' => 'configure_fiscal'];
        }

        return ['state' => 'fiscal_blocked', 'label' => 'Bloqueado para faturamento', 'tone' => 'danger', 'next_action' => 'Corrigir inconsistência', 'next_action_key' => 'review_fiscal_block'];
    }
}
