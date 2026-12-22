# Guia de Implantação em Produção — Servidor MCP (Sinorb / SGC)

Este guia reúne o passo a passo completo para publicar o servidor MCP (`/mcp`) do Sinorb com segurança, isolamento multi-tenant, **OAuth 2.1 + PKCE S256**, **allowlist de servidores autorizados**, **proteção de dados sensíveis (PII)** e **desfazimento auditável de ações de agentes**.

---

## 1. Variáveis de Ambiente (`.env` de produção)

Configure obrigatoriamente:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://seu-dominio.com.br

CACHE_STORE=database   # ou redis (nunca "array" em produção; usado no rate limit)

# Servidor MCP de produção
SGC_MCP_ENABLED=true
SGC_MCP_REQUIRE_HTTPS=true
SGC_MCP_DCR_ENABLED=true
SGC_MCP_UNDO_WINDOW_HOURS=72

# Allowlist de servidores autorizados (CSV; aceita host exato ou *.dominio.com; nunca *)
SGC_MCP_ALLOWED_SERVER_HOSTS=seu-dominio.com.br
SGC_MCP_ALLOWED_CLIENT_HOSTS=
SGC_MCP_ALLOWED_ORIGINS=
SGC_MCP_ALLOWED_IPS=

# Tokens e limites
SGC_MCP_ACCESS_TOKEN_TTL=3600
SGC_MCP_REFRESH_TOKEN_TTL_DAYS=30
SGC_MCP_AUTH_CODE_TTL=120
SGC_MCP_STAGED_TTL_MINUTES=15
SGC_MCP_MAX_BODY_BYTES=131072
SGC_MCP_RATE_LIMIT_PER_MINUTE=120
SGC_MCP_OAUTH_RATE_LIMIT_PER_MINUTE=30

# Mantenha o sandbox desativado em produção
SGC_MCP_SANDBOX_ENABLED=false
SGC_MCP_SANDBOX_TOKEN_SHA256=
```

> **Dica:** para operação máxima com **somente clientes pré-cadastrados** (sem registro dinâmico DCR), defina `SGC_MCP_DCR_ENABLED=false` e crie os clientes OAuth na seção 3 do painel `/admin/mcp-integrations-page`.

---

## 2. Como funciona a Allowlist de Servidores Autorizados

O guarda `App\Mcp\Security\McpServerAllowlist` valida todas as requisições em `/mcp`, `/.well-known/*` e `/mcp/oauth/*`:

1. **`SGC_MCP_ALLOWED_SERVER_HOSTS`**: restringe em quais domínios (`Host`) o endpoint MCP pode responder. Evita *Host Header Injection* e uso através de domínios não oficiais.
2. **`SGC_MCP_ALLOWED_CLIENT_HOSTS`**: libera servidores/gateways corporativos extras (além dos agentes oficiais **Google Gemini**, **ChatGPT**, **Meta Muse** e **Claude**) para se registrarem via OAuth/DCR sob a categoria `authorized_server`.
3. **Allowlist por organização** (painel `/admin/mcp-integrations-page`): permite que o admin de uma organização adicione `allowed_server_hosts` e `allowed_origins` exclusivos daquela organização. Um host autorizado pela Organização A **nunca** pode autenticar tokens para a Organização B.
4. **`SGC_MCP_ALLOWED_ORIGINS`**: libera origens CORS adicionais para clientes web (sempre exigindo HTTPS fora de `local`/`testing`).
5. **`SGC_MCP_ALLOWED_IPS`**: opcionalmente restringe por IP ou CIDR (ex.: `203.0.113.10,10.0.0.0/8`). **Deixe vazio** se quiser conectar agentes em nuvem com IPs dinâmicos (Gemini, ChatGPT, Meta Muse, Claude).
6. Curingas soltos (`*`), URLs com credenciais ou `http://` (exceto loopback em `local`/`testing`) são automaticamente rejeitados e auditados como `mcp_request_blocked`.

---

## 3. Deploy e Verificação Automática

No deploy de produção, execute:

```bash
composer dump-autoload -o
php artisan migrate --force
php artisan optimize:clear
php artisan filament:clear-cached-components
php artisan permission:cache-reset
php artisan config:cache
php artisan route:cache
php artisan filament:cache-components
php artisan mcp:doctor
```

> **Sobre 404 e `.env`:** **nenhuma** variável de `.env` é necessária apenas para abrir o painel **Integrações MCP (IA)** (`/admin/mcp-integrations-page` ou `/super-admin/mcp-integrations-page`). Apenas `SGC_MCP_ENABLED=false` desativa `/mcp` e `/mcp/oauth/*` (retornando 404), enquanto `/integracoes/mcp-teste` pertence ao sandbox antigo (desativado por padrão com `SGC_MCP_SANDBOX_ENABLED=false`). Se receber 404 no painel em produção, rode a sequência de rebuild de cache acima (`route:cache`, `filament:clear-cached-components` e `permission:cache-reset`).

- `php artisan mcp:doctor` (ou `--json` para CI/CD) verifica: `APP_ENV`, `APP_DEBUG`, `APP_URL` HTTPS, `SGC_MCP_REQUIRE_HTTPS`, `CACHE_STORE`, `SGC_MCP_ALLOWED_SERVER_HOSTS`, tabelas `mcp_*`, colunas de undo/allowlist e contagem de tokens/operações pendentes para limpeza.
- O comando retorna código `0` quando não há bloqueios críticos e `1` se houver algum item `FAIL`.

---

## 4. Proxy Reverso (Nginx / Apache / Cloudflare)

Garanta que o proxy encaminhe:

- Cabeçalho `Authorization` intacto (Bearer token)
- `X-Forwarded-Proto: https` e `X-Forwarded-Host` (configure `TrustProxies` no Laravel para o IP do proxy/Cloudflare)
- **Sem cache** para `/mcp`, `/mcp/oauth/*` e `/.well-known/*`

Exemplo Nginx:

```nginx
location ~ ^/(\.well-known/oauth-|mcp) {
    proxy_pass http://127.0.0.1:8000;
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header Authorization $http_authorization;
    proxy_buffering off;
    proxy_cache off;
    add_header X-Content-Type-Options nosniff always;
    add_header Referrer-Policy no-referrer always;
}
```

---

## 5. Agendador e Manutenção (`mcp:prune`)

O comando `mcp:prune --days=30` já está agendado diariamente às `03:30` (`America/Sao_Paulo`) em `routes/console.php`. Ele:
- marca operações `pending` vencidas como `expired`;
- remove códigos OAuth antigos (> 1 dia);
- remove tokens expirados/revogados e operações `expired`/`cancelled` com mais de 30 dias;
- **nunca apaga operações `committed`**, preservando integralmente o histórico de auditoria e a capacidade de desfazer ações.

Confirme que o cron do Laravel está ativo no servidor:

```cron
* * * * * cd /caminho/do/sgc && php artisan schedule:run >> /dev/null 2>&1
```

---

## 6. Governança, Desfazer Ações e Resposta a Incidentes

- **Fluxo obrigatório em 2 etapas**: gravações passam por `prepare_*` → confirmação humana explícita → `commit_staged_operation` (protegido por `confirmation_digest` SHA-256, `expected_tenant_id`, `expected_project_id` e trava anti-replay).
- **Desfazer ações de agentes (Undo)**:
  - **Via agente**: `list_agent_actions` e `prepare_undo_agent_action` (respeitando `SGC_MCP_UNDO_WINDOW_HOURS`, padrão 72h).
  - **Via admin (sem limite de janela)**: seção **6. Ações Recentes dos Agentes (Desfazer)** em `/admin/mcp-integrations-page`.
  - **Travas de integridade**: entregas já distribuídas/pagas, distribuições já faturadas ou em folha ativa, faturamentos já emitidos/recebidos, projetos fora de rascunho/com movimento e ordens de serviço já iniciadas são bloqueados automaticamente contra reversão indevida.
- **Revogação emergencial**:
  - Revogue uma conexão específica ou um membro na tela `/admin/mcp-integrations-page` (efeito imediato — todos os tokens da família são invalidados).
  - Para desligamento global imediato: defina `SGC_MCP_ENABLED=false` e execute `php artisan config:cache`.

---

## 7. Conectar os Agentes de IA (OAuth 2.1 automático)

Em cada organização, o admin deve acessar `/admin/mcp-integrations-page`, ativar o MCP, marcar os agentes permitidos e autorizar os membros desejados.

Depois, no conector remoto do agente, basta informar a URL:

```text
https://seu-dominio.com.br/mcp
```

- **Google Gemini**, **ChatGPT (OpenAI)**, **Meta Muse** e **Claude (Anthropic)**: descobrem automaticamente `/.well-known/oauth-protected-resource` e `/.well-known/oauth-authorization-server`, registram-se via DCR (quando `SGC_MCP_DCR_ENABLED=true`) e abrem a tela de consentimento em `/mcp/oauth/authorize` com PKCE S256.
- **Servidores/gateways corporativos autorizados**: adicione o host em `SGC_MCP_ALLOWED_CLIENT_HOSTS` (global) ou na allowlist da organização no painel admin e habilite a opção **Servidores MCP Autorizados (Allowlist)**.
- **Aplicações customizadas**: cadastre na seção 3 do painel admin para gerar `client_id` e `client_secret` exclusivos da organização.
