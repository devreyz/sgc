# Isolamento multi-tenant

O contexto de segurança deve ser um objeto de vida por chamada com `user_id`, `oauth_client_id`, `connection_id`, `tenant_id` e capacidades já validadas. Uma conexão pode autorizar várias organizações, e cada ferramenta de negócio seleciona exatamente uma. Cada transação de lote fica restrita a essa organização. `list_tenants` lista apenas o que foi concedido e ainda está ativo.

Ordem de verificação: credencial válida → conexão ativa → tenant explicitamente autorizado → tenant e vínculo ativos → escopo delegado → permissão atual → relação do projeto e IDs com o tenant. Consultar diretamente o vínculo antes de escrita e durante efetivação. A conta super-admin obedece ao consentimento e ao desenho de vínculo do piloto. Para IDs inexistentes ou pertencentes a outra organização, devolver o mesmo resultado de busca autorizada.

O [scope de Eloquent](../../app/Traits/BelongsToTenant.php) lê a sessão e deixa a consulta aberta quando ela falta. Os casos de uso MCP precisam de filtros explícitos em tabelas, eager loads, pivôs, agregações, relações de pai e filho e jobs. [TenantSecurityAuthorization](../../app/Services/TenantSecurityAuthorization.php) demonstra como usar um ID explícito. Adaptar o atalho de super-admin e evitar adaptar chamadas gravando estado em sessão ou singleton.

Referências opacas e cursores precisam ter vinculação a tenant, entidade e consulta. O mesmo vale para arquivos, lotes, cache e chaves idempotentes. Cache de catálogo usa tenant + área autorizada + versão e, quando individual, identidade do usuário e conexão. Qualquer job recebe contexto explícito e reconsulta permissão quando executa ação delegada. Remover um vínculo ou suspender uma organização invalida o uso sem conceder acesso automático a novos vínculos.

Critérios principais de teste: trocar ID e slug, alternar organizações em paralelo com a mesma credencial, reusar cursor e arquivo de outra organização, alterar vínculo após validação e simular duas chamadas de atores diferentes no mesmo worker. [Estratégia de testes](13-testing-strategy.md)
