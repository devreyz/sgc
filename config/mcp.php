<?php

return [
    'enabled' => (filter_var(env('SGC_MCP_ENABLED', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true),

    'server_name' => 'sgc',
    'server_title' => 'SGC',
    'server_version' => '1.2.0',

    'protocol_versions' => ['2025-11-25', '2025-06-18', '2025-03-26'],

    'require_https' => (bool) env('SGC_MCP_REQUIRE_HTTPS', env('APP_ENV') === 'production'),
    'dcr_enabled' => (filter_var(env('SGC_MCP_DCR_ENABLED', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true),
    'undo_window_hours' => max(1, (int) env('SGC_MCP_UNDO_WINDOW_HOURS', 72)),

    'allowed_server_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('SGC_MCP_ALLOWED_SERVER_HOSTS', ''))))),
    'allowed_client_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('SGC_MCP_ALLOWED_CLIENT_HOSTS', ''))))),
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('SGC_MCP_ALLOWED_ORIGINS', ''))))),
    'allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('SGC_MCP_ALLOWED_IPS', ''))))),

    'access_token_ttl_seconds' => (int) env('SGC_MCP_ACCESS_TOKEN_TTL', 3600),
    'refresh_token_ttl_days' => (int) env('SGC_MCP_REFRESH_TOKEN_TTL_DAYS', 30),
    'auth_code_ttl_seconds' => (int) env('SGC_MCP_AUTH_CODE_TTL', 120),
    'staged_operation_ttl_minutes' => (int) env('SGC_MCP_STAGED_TTL_MINUTES', 15),

    'ephemeral_link_ttl_minutes' => max(3, min(60, (int) env('SGC_MCP_EPHEMERAL_LINK_TTL_MINUTES', 15))),
    'ephemeral_download_max_uses' => max(1, min(20, (int) env('SGC_MCP_EPHEMERAL_DOWNLOAD_MAX_USES', 5))),

    'max_body_bytes' => (int) env('SGC_MCP_MAX_BODY_BYTES', 131072),
    'max_upload_body_bytes' => (int) env('SGC_MCP_MAX_UPLOAD_BODY_BYTES', 12 * 1024 * 1024),
    'max_upload_bytes' => (int) env('SGC_MCP_MAX_UPLOAD_BYTES', 8 * 1024 * 1024),
    'max_pending_staged_per_grant' => max(5, min(50, (int) env('SGC_MCP_MAX_PENDING_STAGED_PER_GRANT', 15))),

    'rate_limit_per_minute' => (int) env('SGC_MCP_RATE_LIMIT_PER_MINUTE', 120),
    'write_rate_limit_per_minute' => max(5, (int) env('SGC_MCP_WRITE_RATE_LIMIT_PER_MINUTE', 30)),
    'upload_rate_limit_per_minute' => max(5, (int) env('SGC_MCP_UPLOAD_RATE_LIMIT_PER_MINUTE', 20)),
    'oauth_rate_limit_per_minute' => (int) env('SGC_MCP_OAUTH_RATE_LIMIT_PER_MINUTE', 30),

    'agents' => [
        'gemini' => [
            'label' => 'Google Gemini',
            'description' => 'Plugins e extensões oficiais do Google Gemini e Antigravity.',
            'redirect_hosts' => [
                'gemini.google.com',
                '*.google.com',
                '*.googleapis.com',
                '*.googleusercontent.com',
                '*.antigravity.google',
            ],
        ],
        'chatgpt' => [
            'label' => 'ChatGPT (OpenAI)',
            'description' => 'Conectores e plugins MCP do ChatGPT e plataforma OpenAI.',
            'redirect_hosts' => [
                'chatgpt.com',
                'chat.openai.com',
                'platform.openai.com',
                '*.openai.com',
            ],
        ],
        'meta_muse' => [
            'label' => 'Meta Muse',
            'description' => 'Agentes e integrações MCP do Meta Muse e Meta AI.',
            'redirect_hosts' => [
                'muse.meta.ai',
                'meta.ai',
                '*.meta.ai',
                '*.meta.com',
                '*.facebook.com',
            ],
        ],
        'claude' => [
            'label' => 'Claude (Anthropic)',
            'description' => 'Conectores remotos MCP do Claude e Anthropic.',
            'redirect_hosts' => [
                'claude.ai',
                '*.claude.ai',
                '*.anthropic.com',
            ],
        ],
        'authorized_server' => [
            'label' => 'Servidores MCP Autorizados (Allowlist)',
            'description' => 'Servidores/gateways de agentes pré-autorizados na allowlist global do ambiente ou da organização.',
            'redirect_hosts' => [],
        ],
        'custom' => [
            'label' => 'Aplicação customizada',
            'description' => 'Clientes OAuth pré-cadastrados manualmente pelo administrador da organização.',
            'redirect_hosts' => [],
        ],
    ],

    'scopes' => [
        'mcp:read' => [
            'label' => 'Leitura e contexto',
            'description' => 'Consultar organização ativa, projetos, membros (sem dados pessoais sensíveis), produtos, clientes e catálogo de relatórios.',
        ],
        'mcp:deliveries' => [
            'label' => 'Entregas, cotas e relatórios',
            'description' => 'Consultar entregas, verificar cotas e substituições, preparar e aprovar entregas em lote e gerar relatórios e comprovantes em PDF.',
        ],
        'mcp:distributions' => [
            'label' => 'Distribuições',
            'description' => 'Consultar saldos disponíveis, planejar e registrar distribuições em lote respeitando preços, prioridades e clientes habilitados.',
        ],
        'mcp:projects' => [
            'label' => 'Projetos de venda',
            'description' => 'Criar e configurar projetos de venda, demandas e limites de participantes.',
        ],
        'mcp:conferences' => [
            'label' => 'Conferências de entregas',
            'description' => 'Listar, criar rascunhos, emitir, revisar folhas de conferência, gerar PDF e preparar cobrança.',
        ],
        'mcp:accounting' => [
            'label' => 'Portal contábil e faturamentos',
            'description' => 'Selecionar distribuições por peso/quantidade/período, preparar, revisar faturamentos e gerar comprovantes/dossiês em PDF.',
        ],
        'mcp:services' => [
            'label' => 'Serviços, comprovantes e despesas',
            'description' => 'Gerir catálogo, ordens de serviço, execuções, envio de fotos/PDFs comprovantes, insumos/descontos, despesas, ajustes e relatórios em PDF.',
        ],
    ],

    'default_allowed_roles' => [
        'admin',
        'registrador_entregas',
        'financeiro',
        'tesoureiro',
        'contador',
        'visualizador_entregas',
    ],
];
