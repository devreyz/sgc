<?php

namespace App\Console\Commands;

use App\Mcp\Security\McpServerAllowlist;
use App\Models\McpEphemeralLink;
use App\Models\McpGrant;
use App\Models\McpStagedOperation;
use App\Models\McpTenantSetting;
use App\Models\McpToken;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class McpDoctorCommand extends Command
{
    protected $signature = 'mcp:doctor {--json : Emitir saída estruturada em JSON}';

    protected $description = 'Verifica a prontidão de produção, segurança, allowlist e schema do servidor MCP.';

    public function handle(McpServerAllowlist $allowlist): int
    {
        $checks = [];
        $hasCritical = false;

        $add = function (string $key, string $status, string $message) use (&$checks, &$hasCritical): void {
            $checks[] = ['check' => $key, 'status' => $status, 'message' => $message];
            if ($status === 'fail') {
                $hasCritical = true;
            }
        };

        $env = (string) config('app.env');
        $isProd = $env === 'production';
        $appUrl = (string) config('app.url');
        $appScheme = strtolower((string) parse_url($appUrl, PHP_URL_SCHEME));
        $appHost = strtolower((string) parse_url($appUrl, PHP_URL_HOST));

        $add('app_env', 'ok', "Ambiente atual: {$env}");
        $add(
            'app_debug',
            ($isProd && config('app.debug')) ? 'fail' : 'ok',
            config('app.debug') ? 'APP_DEBUG está ativo (desative em produção).' : 'APP_DEBUG desativado.'
        );
        $add(
            'app_url_https',
            ($isProd && $appScheme !== 'https') ? 'fail' : ($appScheme === 'https' ? 'ok' : 'warn'),
            $appScheme === 'https' ? "APP_URL usa HTTPS ({$appUrl})." : "APP_URL não usa HTTPS ({$appUrl})."
        );
        $add(
            'mcp_enabled',
            config('mcp.enabled', true) ? 'ok' : 'warn',
            config('mcp.enabled', true) ? 'SGC_MCP_ENABLED=true.' : 'SGC_MCP_ENABLED=false (endpoints MCP responderão 404).'
        );
        $add(
            'mcp_require_https',
            ($isProd && ! config('mcp.require_https', false)) ? 'fail' : 'ok',
            config('mcp.require_https', false) ? 'Exigência de HTTPS ativa.' : 'Exigência de HTTPS desativada (apenas recomendado fora de produção).'
        );

        $cacheStore = (string) config('cache.default');
        $add(
            'cache_store',
            ($isProd && $cacheStore === 'array') ? 'fail' : 'ok',
            "CACHE_STORE={$cacheStore} (usado para rate limit do MCP e OAuth)."
        );

        $serverHosts = $allowlist->allowedServerHosts();
        if ($serverHosts === []) {
            $add(
                'allowed_server_hosts',
                $isProd ? 'warn' : 'ok',
                'SGC_MCP_ALLOWED_SERVER_HOSTS vazio (aceita qualquer Host). Recomendado fixar o domínio oficial em produção.'
            );
        } else {
            $includesAppHost = $appHost === '' || collect($serverHosts)->contains(fn (string $p) => $allowlist->hostMatches($appHost, $p));
            $add(
                'allowed_server_hosts',
                $includesAppHost ? 'ok' : 'fail',
                $includesAppHost
                    ? 'Allowlist de servidores MCP configurada: '.implode(', ', $serverHosts)
                    : "SGC_MCP_ALLOWED_SERVER_HOSTS não inclui o host de APP_URL ({$appHost})."
            );
        }

        $clientHosts = $allowlist->allowedClientHosts();
        $add(
            'allowed_client_hosts',
            'ok',
            $clientHosts === []
                ? 'SGC_MCP_ALLOWED_CLIENT_HOSTS vazio (apenas agentes oficiais e hosts por tenant).'
                : 'Hosts extras de clientes autorizados: '.implode(', ', $clientHosts)
        );

        $origins = $allowlist->allowedOrigins();
        $add(
            'allowed_origins',
            'ok',
            $origins === []
                ? 'SGC_MCP_ALLOWED_ORIGINS vazio (usa APP_URL + agentes oficiais + hosts autorizados).'
                : 'Origens extras autorizadas: '.implode(', ', $origins)
        );

        $ips = $allowlist->allowedIps();
        $add(
            'allowed_ips',
            'ok',
            $ips === []
                ? 'SGC_MCP_ALLOWED_IPS vazio (sem restrição por IP; recomendado para agentes em nuvem).'
                : count($ips).' faixa(s)/IP(s) configurados na allowlist.'
        );

        $add(
            'dcr_enabled',
            'ok',
            config('mcp.dcr_enabled', true)
                ? 'DCR habilitado (restrito à allowlist de agentes e servidores).'
                : 'DCR desabilitado (somente clientes OAuth pré-cadastrados).'
        );

        $requiredTables = [
            'mcp_tenant_settings',
            'mcp_clients',
            'mcp_member_authorizations',
            'mcp_oauth_authorization_codes',
            'mcp_grants',
            'mcp_tokens',
            'mcp_staged_operations',
            'mcp_ephemeral_links',
        ];
        $missingTables = array_values(array_filter($requiredTables, fn (string $t) => ! Schema::hasTable($t)));
        $add(
            'schema_tables',
            $missingTables === [] ? 'ok' : 'fail',
            $missingTables === []
                ? 'Todas as 8 tabelas mcp_* existem.'
                : 'Tabelas ausentes (execute php artisan migrate): '.implode(', ', $missingTables)
        );

        $missingColumns = [];
        if (Schema::hasTable('mcp_staged_operations')) {
            foreach (['undo_status', 'undone_at', 'undone_by', 'undo_reason', 'undo_result', 'reverses_operation_id'] as $col) {
                if (! Schema::hasColumn('mcp_staged_operations', $col)) {
                    $missingColumns[] = "mcp_staged_operations.{$col}";
                }
            }
        }
        if (Schema::hasTable('mcp_tenant_settings')) {
            foreach (['allowed_server_hosts', 'allowed_origins'] as $col) {
                if (! Schema::hasColumn('mcp_tenant_settings', $col)) {
                    $missingColumns[] = "mcp_tenant_settings.{$col}";
                }
            }
        }
        $add(
            'schema_production_columns',
            $missingTables !== [] ? 'warn' : ($missingColumns === [] ? 'ok' : 'fail'),
            $missingTables !== []
                ? 'Aguardando criação das tabelas mcp_* via php artisan migrate.'
                : ($missingColumns === []
                    ? 'Colunas de undo e allowlist por organização presentes.'
                    : 'Colunas ausentes (execute php artisan migrate): '.implode(', ', $missingColumns))
        );

        $stats = [
            'enabled_tenants' => Schema::hasTable('mcp_tenant_settings') ? McpTenantSetting::query()->where('enabled', true)->count() : 0,
            'active_grants' => Schema::hasTable('mcp_grants') ? McpGrant::query()->whereNull('revoked_at')->count() : 0,
            'expired_tokens_to_prune' => Schema::hasTable('mcp_tokens') ? McpToken::query()->where(fn ($q) => $q->whereNotNull('revoked_at')->orWhere('expires_at', '<', now()))->count() : 0,
            'expired_pending_ops' => Schema::hasTable('mcp_staged_operations') ? McpStagedOperation::query()->where('status', 'pending')->where('expires_at', '<', now())->count() : 0,
            'active_ephemeral_links' => Schema::hasTable('mcp_ephemeral_links') ? McpEphemeralLink::query()->whereNull('revoked_at')->where('expires_at', '>', now())->count() : 0,
        ];

        $payload = [
            'ok' => ! $hasCritical,
            'checks' => $checks,
            'stats' => $stats,
            'allowlist' => $allowlist->summary(),
        ];

        if ($this->option('json')) {
            $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } else {
            $this->table(
                ['Verificação', 'Status', 'Detalhes'],
                array_map(fn (array $c) => [$c['check'], strtoupper($c['status']), $c['message']], $checks)
            );
            $this->line('Resumo: '.json_encode($stats, JSON_UNESCAPED_UNICODE));
        }

        return $hasCritical ? self::FAILURE : self::SUCCESS;
    }
}
