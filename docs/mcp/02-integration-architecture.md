# Arquitetura da integração

## Decisão

Implementar o piloto como adaptador HTTP dentro do Laravel. A camada MCP autentica, resolve um contexto explícito, valida o contrato, chama o caso de uso e serializa uma resposta mínima. Os serviços de negócio continuam no SGC. Avaliar `laravel/mcp` com uma versão compatível com o PHP efetivo. Avaliar Passport como Authorization Server e completar a descoberta e as restrições exigidas pela especificação.

```mermaid
flowchart LR
    A[Cliente MCP] --> B[Adaptador Laravel]
    B --> C[Autorização por organização]
    C --> D[Casos de uso do SGC]
    D --> E[(MySQL)]
    D --> F[Jobs de efeitos externos]
    B --> G[DTO de saída]
```

| Fronteira | Responsabilidade |
|---|---|
| Cliente | Entrada multimodal, esclarecimento de ambiguidades, preparação JSON, exibição da confirmação e leitura do resultado. |
| Adaptador MCP | Transporte, schemas de ferramentas, projeção segura, erros estáveis e correlação. |
| Aplicação | Permissão, restrições de projeto, travas e consistência. Idempotência e registro de lote persistidos no mesmo banco. |
| Navegador do SGC | Login, consentimento OAuth, escolha de organizações, aprovação de lote e revogação da conexão. |

### Transporte e versão

Usar endpoint HTTPS canônico `/mcp` e Streamable HTTP com respostas JSON compactas. Medir compatibilidade entre a revisão 2026-07-28 e clientes que ainda usam 2025-11-25. Na nova revisão, a negociação e o transporte mudaram e sessões MCP foram retiradas. A revisão anterior permite modo sem sessão quando adequado. Manter o estado de autorização e lote por identificadores de aplicação. Se a biblioteca só oferecer a revisão anterior, liberar apenas clientes homologados ou trocar o adaptador após o teste de compatibilidade.

Expor `tools/list` e `tools/call`. Resources e prompts podem ajudar clientes que implementam essas capacidades, mas o piloto mantém suas informações indispensáveis em ferramentas. Avisos MCP como `readOnlyHint` ajudam a interface. A camada de autorização permanece responsável pelos controles de escrita.

### Reuso sem HTTP interno

Extrair dos métodos `store`, `storeBatch` e `distribute` do controlador de entregas os comandos e validações que dependem hoje de Request, sessão e resposta HTTP. O controlador web e MCP podem chamar esses comandos com o ator e tenant explícitos. Colocar efeitos como notificações depois do commit. Preservar as restrições do fluxo de pré-distribuições e a fonte financeira de cada módulo.

### Evolução

Um gateway separado passa a ser candidato quando medições comprovarem limitação de infraestrutura, capacidade ou isolamento operacional. Mantê-lo como terminador do protocolo, delegando a uma interface Laravel interna autenticada. Filas, cache e orçamento de tráfego devem manter partição por tenant. [Transporte MCP 2026-07-28](https://modelcontextprotocol.io/specification/2026-07-28/basic/transports) · [Autorização MCP](https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization) · [Laravel MCP](https://laravel.com/docs/12.x/mcp)
