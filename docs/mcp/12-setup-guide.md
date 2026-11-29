# Tutorial de implementação e conexão

Guia para o futuro ambiente de homologação. Usar domínio e banco descartáveis, dados fictícios e configuração separada. Nenhuma etapa requer uma chave de API de IA para o SGC.

## 1. Preparar o ambiente

1. Identificar a versão efetiva de PHP no web server e no CLI, extensões do SGC e versões de dependências. Avaliar `laravel/mcp` e `laravel/passport` com resolução do Composer em branch de implementação antes de modificar o lock do projeto.
2. Instalar os pacotes na homologação e aplicar somente ali as migrações do Passport e do domínio de conexões/lotes. Conferir se as chaves OAuth ficam em storage privado ou secret manager. Preservar o guard web padrão e criar um guard restrito ao recurso MCP.
3. Habilitar HTTPS com URL canônica e verificar aplicação atrás do proxy. Criar primeiras organizações e contas fictícias. Iniciar com integração desabilitada, sem autoaprovação.
4. Registrar o adaptador na entrada MCP, com autorização OAuth, resolução explícita de organização, limites e serialização segura. Laravel MCP documenta `Mcp::web('/mcp', ...)`, normalmente em `routes/ai.php`, e o comando `php artisan mcp:inspector`. Confirmar autodiscovery, versões de transporte e modo de resposta na versão escolhida.

Variáveis propostas nesta etapa futura: `SGC_MCP_ENABLED=false`, `SGC_MCP_RESOURCE=https://sgc.example.org/mcp`, `SGC_MCP_MAX_BATCH=50`, `SGC_MCP_PREVIEW_TTL_MINUTES=30` e configurações de issuer e chaves OAuth do provedor escolhido. Configurar `APP_URL` com o domínio real de cada ambiente. Usar o padrão de configuração do projeto e manter valores de produção fora dos exemplos.

## 2. Autorização e rotas

| Rota proposta | Uso |
|---|---|
| `POST /mcp` | Único endpoint de ferramentas. Bearer com audience e escopos validados. Resposta JSON quando suportada. |
| `GET /.well-known/oauth-protected-resource/mcp` | RFC 9728. Informa recurso canônico e emissores. Publicar alias na raiz apenas se a semântica e clientes exigirem. |
| `GET /.well-known/oauth-authorization-server` | RFC 8414 para issuer na raiz. Publica endpoints e PKCE S256. |
| `GET /oauth/authorize`, `POST /oauth/token` | Autorização por navegador e troca/renovação de credenciais conforme versão do provedor. |
| `POST /oauth/revoke` | Revogação do token quando suportada pelo Authorization Server. Revogação do SGC também encerra concessão. |
| `/configuracoes/aplicativos-conectados` | Interface autenticada para autorizar, inspecionar e remover concessões. |
| `GET/POST /integracoes/lotes/{batch_ref}/revisao` | Abrir revisão e enviar confirmação CSRF pela sessão web. A referência não concede acesso por si. |

Registrar um cliente de homologação com redirect exata e método de autenticação documentado. Usar PKCE S256 e escopos mínimos. Testar consentimento para uma organização, depois duas. Conferir o desafio 401 inicial, discovery, falha de PKCE, audience incompatível, renovação e revogação. Antes de habilitar DCR ou metadata documents, verificar as exigências de cada cliente e as restrições de rede e registro. [Laravel MCP](https://laravel.com/docs/12.x/mcp) · [Passport](https://laravel.com/docs/12.x/passport) · [Autorização MCP](https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization)

## 3. Conectar clientes

- **MCP Inspector:** selecionar Streamable HTTP, informar a URL de homologação e testar as ferramentas com o cliente OAuth registrado. Começar por `list_tenants` e executar um lote fictício.
- **Claude remoto:** em Customize → Connectors, adicionar conector customizado web. Informar a URL. Selecionar a opção OAuth disponível, autenticar no SGC, escolher organizações e testar leitura. Confirmar escrita na conta piloto antes de usar dados reais.
- **ChatGPT web:** quando elegível, abrir Plugins → Add custom MCP server, fornecer URL HTTPS e configurar OAuth. Respeitar as políticas de workspace. Na conta Plus, usar outro cliente homologado para escrita. Uma entrada web para revisar JSON preparado no chat é uma alternativa futura.
- **Gemini CLI:** adicionar entrada no `mcpServers` com `httpUrl` e OAuth conforme a documentação. Conferir a descoberta e executar a autenticação pela CLI. O app pessoal tem condições distintas. Para Gemini Enterprise, usar a configuração de conector do workspace e validar redirect e escopos.
- **APIs de modelo e outros clientes:** testar a versão do protocolo, forma de credencial, confirmação e limites da ferramenta. O aplicativo chamador faz o login OAuth quando a API não o executa.

### Diagnóstico

| Resultado | Verificar |
|---|---|
| 401 ou loop de login | `WWW-Authenticate`, descoberta, issuer, audience, relógio, redirect e validade do token. |
| 403 ou insuficiência de escopo | Consentimento, conexão ativa, vínculo atual, papel e autorização do recurso. |
| 404 | Rota, versão publicada e escopo da referência. Registros não autorizados têm a mesma resposta de inexistentes. |
| 409 | Conteúdo ou estado mudou; abrir lote original e revalidar. |
| 429 | Camada que emitiu, correlação, limites e `Retry-After`. Retentar com chave original depois da espera prevista. |
| OAuth funciona e ferramentas não aparecem | Revisão do protocolo, schema aceito, capacidade de descoberta, política do plano e atualização do catálogo publicado. |
| Ferramenta expirou durante escrita | Consultar `get_batch_status`; se precisar repetir, usar a referência inicial. |

A verificação em produção, quando houver implantação autorizada, deve começar com consultas agregadas e conta piloto de baixa permissão, seguida de lote fictício em organização de teste. Verificar logs redigidos, escala de rate limit, rollback, revogação e isolamento. [Matriz de clientes](11-client-compatibility.md) · [Hospedagem](09-infrastructure.md)
