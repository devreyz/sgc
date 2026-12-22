<?php

namespace App\Console\Commands;

use App\Models\McpOAuthAuthorizationCode;
use App\Models\McpStagedOperation;
use App\Models\McpToken;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class McpPruneCommand extends Command
{
    protected $signature = 'mcp:prune {--days=30 : Dias de retenção para tokens expirados/revogados e operações não concluídas}';

    protected $description = 'Limpa códigos OAuth, tokens antigos e marca operações MCP pendentes expiradas (preservando histórico de ações concluídas e auditoria).';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $markedExpired = 0;
        $deletedStaged = 0;
        $deletedCodes = 0;
        $deletedTokens = 0;

        if (Schema::hasTable('mcp_staged_operations')) {
            $markedExpired = McpStagedOperation::query()
                ->where('status', 'pending')
                ->where('expires_at', '<', now())
                ->update(['status' => 'expired']);

            // Never delete committed operations — they provide audit history and undo metadata.
            $deletedStaged = McpStagedOperation::query()
                ->whereIn('status', ['expired', 'cancelled'])
                ->where('updated_at', '<', $cutoff)
                ->delete();
        }

        if (Schema::hasTable('mcp_oauth_authorization_codes')) {
            $deletedCodes = McpOAuthAuthorizationCode::query()
                ->where(function ($q): void {
                    $q->where('expires_at', '<', now()->subDay())
                        ->orWhere('consumed_at', '<', now()->subDay());
                })
                ->delete();
        }

        if (Schema::hasTable('mcp_tokens')) {
            $deletedTokens = McpToken::query()
                ->where(function ($q) use ($cutoff): void {
                    $q->where('expires_at', '<', $cutoff)
                        ->orWhere('revoked_at', '<', $cutoff);
                })
                ->delete();
        }

        $summary = [
            'marked_pending_expired' => $markedExpired,
            'deleted_non_committed_operations' => $deletedStaged,
            'deleted_auth_codes' => $deletedCodes,
            'deleted_tokens' => $deletedTokens,
        ];

        $this->line(json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
