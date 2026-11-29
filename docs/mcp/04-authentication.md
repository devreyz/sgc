# OAuth e aplicativos conectados

## Desenho

Usar Authorization Code com PKCE S256, autorização delegada e consentimento no SGC. Reutilizar o guard e o login existentes em `/oauth/authorize`, com Google ou passkey quando disponíveis. O vínculo usa a identidade do usuário autenticado no SGC. A conta do fornecedor do modelo é independente. Validar redirect URI exata, estado OAuth e proteção CSRF na tela de consentimento. Usar autenticação recente para elevar a escrita e para aprovar ações de maior impacto.

1. O endpoint MCP responde à chamada sem credencial com 401 e desafio Bearer que aponta para metadados do recurso.
2. O cliente lê RFC 9728 e metadados do Authorization Server por RFC 8414 ou descoberta compatível com a versão negociada.
3. O cliente usa registro prévio no piloto. Testar Client ID Metadata Documents e DCR separadamente se exigidos por clientes homologados.
4. Após login, o usuário escolhe organizações ativas e vê os escopos concedidos por organização.
5. A troca de código verifica PKCE, cliente, redirect, expiração, uso único e `resource` conforme a revisão suportada. O acesso identifica recurso MCP, usuário, cliente e conexão.
6. Cada chamada valida assinatura ou referência do token, emissor, audience ou associação persistida ao recurso, validade, revogação e escopos. Também verifica permissões atuais do SGC.
7. Uma renovação rotaciona o refresh token, aplica revogação e preserva apenas os consentimentos ainda válidos. Reuso de refresh antigo deve invalidar a família conforme a política definida.

A documentação de Laravel MCP descreve `Mcp::oauthRoutes()` com apenas `mcp:use`. Para os escopos delegados do SGC, avaliar configuração própria dos metadados e do consentimento com Passport. Verificar emissão e vínculo ao recurso antes do piloto. Também é possível usar o escopo de transporte `mcp:use` e permissões por operação no consentimento interno, desde que os clientes e a política do SGC aceitem esse modelo. Validar interoperabilidade de ambos. Google Socialite resolve login; suas credenciais são independentes do token de acesso ao MCP. [Laravel MCP](https://laravel.com/docs/12.x/mcp#authentication) · [Passport](https://laravel.com/docs/12.x/passport) · [Autorização MCP](https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization) · [OpenAI e OAuth](https://developers.openai.com/plugins/build/auth)

## Persistência e experiência

Criar registros para cliente, conexão OAuth, autorização por tenant, associação de tokens à conexão e histórico. Um administrador local vê apenas eventos e permissões de sua organização. O usuário vê nome do aplicativo, organizações concedidas, escopos, criação, último uso e histórico limitado de operações. Permitir revogar uma conexão, uma organização da conexão ou todas as sessões do cliente. Aumentar privilégios exige novo consentimento. Revogação local deve surtir efeito antes do próximo uso, ainda que o token tenha validade remanescente.

Começar com tokens curtos e refresh rotativo. Definir tempos depois do teste de UX e da revisão de segurança. Guardar chaves fora do repositório e rotacioná-las com período de transição. Validar separação entre homologação e produção. Adiar DCR público até comprovar necessidade e limites de registro, redirects e resolução de metadados.
