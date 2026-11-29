# Ambiente de teste MCP do SGC

O piloto roda no Laravel, com Streamable HTTP e respostas JSON. Os dados vêm de um catálogo fixo em PHP. A rota fica fora do grupo web de sessão e não consulta organizações, usuários, Eloquent, relatórios ou banco de dados. O único estado do piloto gravado pelo servidor é o contador temporário de requisições no cache em arquivo.

| Item | Configuração |
|---|---|
| Painel | `/integracoes/mcp-teste` |
| Servidor | `/mcp/sandbox` |
| Transporte | Streamable HTTP, JSON, sem sessão e sem SSE persistente |
| Revisões | 2025-11-25, 2025-06-18 e 2025-03-26 |
| Credencial | Bearer exclusivo do piloto. O Laravel guarda o SHA-256 do token. |
| Ativação | Desabilitado por padrão. HTTPS com origem de `APP_URL`, ou HTTP em loopback para ambiente local. |
| Limites | 60 requisições por minuto por IP, `Retry-After` em 429 e 8 KiB por mensagem no adaptador. |

## Como começar a utilizar agora

1. No ambiente onde o piloto será executado, gere o token localmente e guarde-o em local privado. O comando imprime o token e, na linha seguinte, o hash.

   ```sh
   php -r '$token = bin2hex(random_bytes(32)); echo $token, PHP_EOL, hash("sha256", $token), PHP_EOL;'
   ```

2. No `.env` desse ambiente, habilite o piloto e cole **somente a segunda linha**. Se o ambiente usa cache de configuração, atualize-o no deploy.

   ```dotenv
   SGC_MCP_SANDBOX_ENABLED=true
   SGC_MCP_SANDBOX_TOKEN_SHA256=
   ```

3. Localmente, use `php artisan serve --host=127.0.0.1 --port=8000` e abra [o painel local](http://127.0.0.1:8000/integracoes/mcp-teste). Digite o token, teste a descoberta e selecione um projeto. Fora do computador local, publique somente em hospedagem de teste autorizada, com HTTPS e `APP_URL` igual à origem que o cliente acessará. Use o endereço exibido pelo painel.

## Ferramentas disponíveis

Os schemas completos são publicados por `tools/list`. As ferramentas são idempotentes, de leitura e sem confirmação de ações.

| Ferramenta | Argumentos | Resposta permitida |
|---|---|---|
| `list_demo_projects` | `{}` | IDs fictícios, nomes e programas PAA/PNAE. |
| `get_demo_project_overview` | `{"project_id":"demo-paa"}` | Projeto, produtores, produtos, destinos, entregas, distribuições e saldo físico por produto/unidade. |
| `list_demo_records` | `{"project_id":"demo-paa","collection":"distributions","delivery_id":"demo-delivery-a"}` | Registros da coleção selecionada. Coleções: `producers`, `products`, `recipients`, `deliveries`, `distributions`. O filtro por entrega se aplica apenas a distribuições. |

Campos extras são recusados. Uma referência desconhecida ou pertencente ao outro projeto fictício retorna o mesmo erro sanitizado. As respostas incluem `dataset: synthetic`. No PAA fictício, a primeira entrega tem 40 kg de banana, 35 kg distribuídos para duas escolas e 5 kg de saldo. A alface aparece em unidades.

## Conexão com clientes

- **Painel e MCP Inspector:** no Inspector, use Streamable HTTP, informe a URL do painel e adicione o cabeçalho `Authorization: Bearer <token>` conforme a versão do cliente. Teste `tools/list` e depois `get_demo_project_overview`. O piloto também funciona com um cliente HTTP que envie as mensagens JSON-RPC.
- **Gemini CLI:** configure `mcpServers` com `httpUrl` e um cabeçalho `Authorization` carregado de variável de ambiente local. Exemplo de configuração no guia oficial. O aplicativo de conversação Gemini tem condições próprias.
- **ChatGPT e Claude:** as interfaces de conectores personalizadas têm regras próprias de plano, transporte e autenticação. Na interface do ChatGPT web, quando disponível, use **Plugins → Add custom MCP server**, nome **SGC — Ambiente de teste**, URL exibida no painel e autenticação compatível. A documentação oficial do ChatGPT lista OAuth e modos sem autenticação, e esse piloto exige Bearer estático. A ligação direta pelo formulário padrão, com o piloto atual, fica pendente de OAuth. Use o painel ou Inspector para testar agora. A mesma restrição se aplica a qualquer cliente que aceite somente OAuth e não permita cabeçalho próprio.

Uma conexão privada aponta para o servidor em um cliente que a suporte. Empacotar um plugin é uma tarefa separada. A publicação pública é outra etapa. O piloto não inclui publicação, vínculo de conta SGC, consentimento de organizações, autorização delegada, operações em lote ou emissão de documentos. Um adaptador OAuth consolidado deve ser avaliado quando houver dependências disponíveis e um ambiente de homologação.

## Limites da hospedagem e segurança

- A aplicação confere o host configurado e a origem quando o cabeçalho `Origin` existe. Em hospedagem por proxy, confirme HTTPS no Laravel e preserve o cabeçalho `Authorization`. O Apache do projeto já prevê esse cabeçalho em `public/.htaccess`.
- No deploy de teste, disponibilize o build de frontend do SGC para o painel usar o Tailwind do projeto. Em produção, use `APP_ENV=production` e `APP_DEBUG=false`.
- Verifique se o cache em arquivo do Laravel permite escrita. Identifique se um 429 veio do Laravel ou de uma camada anterior. O painel não repete chamadas automaticamente.
- Para revogar o acesso, desabilite a flag ou troque o hash e atualize o cache de configuração. O token não vai para URL, Git ou armazenamento do navegador. A aplicação não registra histórico de consultas do piloto.
- A configuração não precisa de migration, seeder, job, licença de API de IA ou mudança na conta do SGC. O passo seguinte para dados operacionais depende de OAuth, vínculo e permissão por tenant, e de uma homologação separada.

## Diagnóstico

| Resposta | Verificar |
|---|---|
| 404 | Flag, hash e cache de configuração. |
| 401 | Cabeçalho Bearer com o valor da primeira linha, em vez do hash. |
| 403 | HTTPS, origem, host configurado e ambiente local. |
| 405 | Use POST para mensagens MCP. O painel usa GET em outra rota. |
| 413, 415 ou 406 | Tamanho, `Content-Type: application/json` e `Accept: application/json, text/event-stream`. |
| 429 | Respeite o `Retry-After` e verifique o limite do Laravel e da hospedagem. |

## Testes

Execute `php artisan test --filter=McpSandboxTest` para validar descoberta, autenticação, bloqueio de origem, limites, respostas e isolamento dos dados. Os testes configuram um nome de conexão de banco inexistente. Para homologar a rede, execute a descoberta pelo Inspector na URL de teste e confira o saldo de 5 kg de banana no projeto fictício.

Fontes oficiais: [Streamable HTTP 2025-11-25](https://modelcontextprotocol.io/specification/2025-11-25/basic/transports) · [MCP Inspector](https://github.com/modelcontextprotocol/inspector) · [ChatGPT](https://developers.openai.com/api/docs/guides/custom-mcp-server) · [Claude](https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp) · [Gemini CLI](https://google-gemini.github.io/gemini-cli/docs/tools/mcp-server.html) · [Hostinger](https://www.hostinger.com/support/how-to-troubleshoot-http-error-429-at-hostinger/)
