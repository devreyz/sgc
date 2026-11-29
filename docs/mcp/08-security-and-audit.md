# Segurança e auditoria

| Ameaça | Controle |
|---|---|
| Instruções em foto, PDF, planilha e respostas de ferramenta | Tratar conteúdo como dados, validar estrutura e domínio, limitar acesso por ferramenta. A prévia no SGC é criada daquilo que o backend validou. |
| Escalada, ID manipulado e referências cruzadas | Negar por padrão, vínculo explícito e atual, escopo e permissão internos, relações filtradas e respostas uniformes. |
| Roubo ou repetição de token | TLS, expiração curta, público e audiência válidos, token concedido ao cliente e recurso corretos, revogação efetiva e rotação de refresh. |
| Repetição, adulteração de lote e corrida | Chave idempotente com hash, aprovação vinculada a versão, invalidação após mudanças, locks e transações. |
| Exposição por exportação, links, cache ou erros | DTO de campos permitidos, arquivos privados, autorização no download, erros estáveis e logs filtrados. |
| Custos e requisições excessivas | Limitar bytes, cardinalidade, período, paginação, fila e taxa por ator, cliente, tenant e operação. |
| Alterações financeiras, exclusões e acesso administrativo | Deixar fora do piloto. Para futura escrita sensível, revisar segregação de funções, autenticação recente e trilha. |

Em cada chamada relevante, registrar instante, usuário, organização, aplicativo, ferramenta, lote, resultado, duração, código de correlação e IDs afetados quando necessários. Centralizar políticas de retenção e consultar o histórico por tenant. Eventos de conexão e segurança podem seguir o desenho de [SecurityAuditService](../../app/Services/SecurityAuditService.php). O Activitylog segue registrando as mudanças de domínio e deve carregar o identificador de correlação sem copiar a entrada.

Estabelecer trilhas de investigação para recusa de autorização, revogação, lote divergente, tentativa de replay e falha temporal do provedor. Alertas contêm metadados mínimos. Testar transporte, privacidade, autenticação, autorização e integridade no pipeline antes do primeiro uso com dados reais. [Autorização MCP](https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization)
