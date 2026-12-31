<?php

namespace App\Support;

class NotificationEventCatalog
{
    public const PRIORITIES = ['info', 'normal', 'high', 'critical'];

    public static function all(): array
    {
        return [
            'delivery.approved' => self::event('Entrega aprovada', 'Entregas', 'Uma entrega foi aprovada e está pronta para distribuição.', ['registrador_entregas', 'admin'], true, 'normal'),
            'delivery.rejected' => self::event('Entrega rejeitada', 'Entregas', 'Uma entrega foi rejeitada e requer atenção.', ['registrador_entregas', 'admin'], true, 'high'),
            'distribution.completed' => self::event('Distribuição concluída', 'Entregas', 'Toda a quantidade de uma entrega foi distribuída.', ['registrador_entregas', 'admin'], true, 'normal'),
            'receipt.generated' => self::event('Comprovante gerado', 'Comprovantes', 'Um comprovante do associado foi gerado ou regenerado.', ['associado', 'registrador_entregas', 'admin'], true, 'high'),
            'receipt.obsolete' => self::event('Comprovante obsoleto', 'Comprovantes', 'Um comprovante precisa ser conferido e regenerado.', ['registrador_entregas', 'financeiro', 'admin'], true, 'high'),
            'drive.receipt_synced' => self::event('Comprovante salvo no Google Drive', 'Comprovantes', 'A versão mais recente do comprovante foi atualizada no Google Drive.', ['admin', 'tesoureiro'], true, 'normal'),
            'ledger.credit' => self::event('Credito registrado', 'Financeiro', 'Credito lancado para o associado.', ['associado'], true, 'high'),
            'ledger.debit' => self::event('Debito registrado', 'Financeiro', 'Debito lancado para o associado.', ['associado'], true, 'high'),
            'stock.low' => self::event('Estoque baixo', 'Estoque', 'Produto atingiu o estoque minimo.', ['comprador', 'admin'], true, 'normal'),
            'associate.document_expiring' => self::event('Documento a vencer', 'Associados', 'DAP ou CAF proximo do vencimento.', ['admin'], true, 'normal'),
            'expense.overdue' => self::event('Despesa vencida', 'Financeiro', 'Despesa ultrapassou a data de vencimento.', ['financeiro', 'tesoureiro', 'admin'], true, 'high'),
            'associate.limit_updated' => self::event('Limite atualizado', 'Projetos', 'Limite de participacao ou produto do associado alterado.', ['associado', 'registrador_entregas'], true, 'normal'),
            'buyer_request.created' => self::event('Solicitação recebida', 'Compradores', 'Nova solicitação enviada por uma organização compradora.', ['registrador_entregas', 'admin'], true, 'high'),
            'buyer_request.forwarded' => self::event('Solicitação encaminhada', 'Entregas', 'Uma solicitação de compra foi encaminhada para atendimento.', ['registrador_entregas', 'admin'], true, 'high'),
            'buyer_request.updated' => self::event('Solicitação atualizada', 'Compradores', 'A organização atualizou o andamento da solicitação.', ['comprador'], true, 'high'),
            'buyer_request.cancelled' => self::event('Solicitação cancelada', 'Compradores', 'A organização compradora cancelou um pedido.', ['registrador_entregas', 'admin'], true, 'high'),
            'buyer_request.opened_for_members' => self::event('Novo pedido disponível para entrega', 'Entregas', 'Um pedido foi aberto para reserva voluntária dos produtores.', ['associado'], true, 'high'),
            'buyer_request.allocation_assigned' => self::event('Cota de entrega atribuída', 'Entregas', 'O registrador destinou parte de um pedido para você entregar.', ['associado'], true, 'high'),
            'buyer_request.member_claimed' => self::event('Reserva de entrega solicitada', 'Entregas', 'Um produtor reservou quantidade de uma solicitação e aguarda aprovação.', ['registrador_entregas', 'admin'], true, 'high'),
            'buyer_request.allocation_reviewed' => self::event('Reserva de entrega analisada', 'Entregas', 'O registrador aprovou ou ajustou sua reserva de entrega.', ['associado'], true, 'high'),
            'buyer_request.negotiation_sent' => self::event('Proposta de divisão recebida', 'Entregas', 'Outro produtor propôs dividir a quantidade de um produto solicitado.', ['associado'], true, 'normal'),
            'buyer.limit_request.created' => self::event('Proposta de limites recebida', 'Compradores', 'Uma organização compradora propôs ajuste nos limites de um projeto.', ['admin', 'tesoureiro', 'registrador_entregas'], true, 'high'),
            'buyer.limit_request.reviewed' => self::event('Proposta de limites analisada', 'Compradores', 'A organização respondeu à solicitação de ajuste de limites.', ['comprador'], true, 'high'),
            'buyer.billing.issued' => self::event('Faturamento emitido', 'Compradores', 'Um novo faturamento está disponível no portal da organização compradora.', ['comprador'], true, 'high'),
            'buyer.billing_document.uploaded' => self::event('Nota fiscal ou documento disponibilizado', 'Compradores', 'A organização fornecedora anexou uma nota fiscal ou documento ao faturamento pelo Portal Contábil.', ['comprador'], true, 'high'),
            'buyer.delivery_conference.submitted' => self::event('Conferência de entrega recebida', 'Compradores', 'Uma unidade recebedora informou entregas ou solicitou conferência/correção.', ['registrador_entregas', 'contador', 'financeiro', 'tesoureiro', 'admin'], true, 'high'),
            'buyer.delivery_conference.reviewed' => self::event('Conferência de entrega analisada', 'Compradores', 'A organização respondeu à conferência ou solicitação de correção de entrega.', ['comprador'], true, 'high'),
            'billing.authorization.requested' => self::event('Cobrança para autorização', 'Autorizações', 'Uma cobrança aguarda análise da organização compradora.', ['comprador'], true, 'high'),
            'billing.authorization.resent' => self::event('Nova versão da cobrança', 'Autorizações', 'Uma cobrança corrigida foi reenviada para análise.', ['comprador'], true, 'high'),
            'billing.authorization.authorized' => self::event('Faturamento autorizado', 'Autorizações', 'A organização compradora autorizou o faturamento.', ['contador', 'financeiro', 'tesoureiro', 'admin'], true, 'high'),
            'billing.authorization.correction_requested' => self::event('Correção solicitada', 'Autorizações', 'A organização compradora solicitou correção da cobrança.', ['contador', 'financeiro', 'tesoureiro', 'admin'], true, 'high'),
            'billing.authorization.invalidated' => self::event('Autorização invalidada', 'Autorizações', 'Uma alteração material exige nova autorização.', ['contador', 'financeiro', 'tesoureiro', 'admin'], true, 'critical'),
            'manual.message' => self::event('Mensagem administrativa', 'Administracao', 'Mensagem enviada diretamente por um administrador.', [], true, 'normal'),
        ];
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function roles(): array
    {
        return [
            'admin' => 'Administradores',
            'financeiro' => 'Financeiro',
            'tesoureiro' => 'Tesouraria',
            'contador' => 'Contabilidade',
            'registrador_entregas' => 'Registradores de entregas',
            'visualizador_entregas' => 'Visualizadores de entregas',
            'associado' => 'Associados',
            'comprador' => 'Compradores',
        ];
    }

    public static function safePushBody(string $key): string
    {
        $group = self::get($key)['group'] ?? 'Administracao';

        return match ($group) {
            'Financeiro', 'Autorizações' => 'Ha uma nova atualizacao financeira no Sinorb.',
            'Comprovantes' => 'Um novo documento esta disponivel no Sinorb.',
            'Entregas', 'Estoque' => 'Ha uma nova atualizacao operacional no Sinorb.',
            default => 'Ha uma nova atualizacao no Sinorb.',
        };
    }

    public static function safePushTitle(string $key): string
    {
        return match ($key) {
            'manual.message' => 'Nova mensagem administrativa',
            default => (string) (self::get($key)['label'] ?? 'Nova notificacao'),
        };
    }

    public static function soundEvent(string $key, string $priority = 'normal'): string
    {
        return match ($key) {
            'delivery.approved' => 'delivery',
            'ledger.credit', 'ledger.debit' => 'payment',
            'associate.document_expiring', 'expense.overdue' => 'reminder',
            'manual.message', 'buyer_request.created', 'buyer_request.forwarded', 'buyer_request.updated',
            'buyer_request.cancelled', 'buyer_request.opened_for_members', 'buyer_request.allocation_assigned',
            'buyer_request.member_claimed', 'buyer_request.allocation_reviewed', 'buyer_request.negotiation_sent' => 'message',
            'organization.announcement' => 'announcement',
            'delivery.rejected', 'receipt.obsolete', 'stock.low',
            'billing.authorization.correction_requested', 'billing.authorization.invalidated' => 'warning',
            'distribution.completed', 'receipt.generated', 'drive.receipt_synced', 'associate.limit_updated',
            'billing.authorization.resent', 'billing.authorization.authorized' => 'update',
            default => $priority === 'critical' ? 'warning' : 'notification',
        };
    }

    public static function androidChannel(string $key): string
    {
        $group = self::get($key)['group'] ?? 'Administracao';

        return match ($group) {
            'Financeiro', 'Autorizações' => 'financial_high_v2',
            'Comprovantes' => 'documents_high_v2',
            'Entregas', 'Estoque' => 'operations_high_v2',
            default => 'general_high_v2',
        };
    }

    private static function event(
        string $label,
        string $group,
        string $description,
        array $roles,
        bool $pushDefault,
        string $priority,
        bool $pushAllowed = true,
    ): array {
        return compact('label', 'group', 'description', 'roles', 'pushDefault', 'priority', 'pushAllowed') + [
            'databaseDefault' => true,
        ];
    }
}
