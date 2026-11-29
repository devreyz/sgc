# Integração MCP do SGC

Planejamento técnico · 25/11/2026

**Disponível no código:** [piloto de leitura com dados fictícios](SANDBOX.md). O restante deste índice descreve a integração futura com contas e dados operacionais.

## Resumo executivo

- O SGC pode receber chamadas MCP no próprio Laravel. Começar com HTTPS e respostas JSON curtas via Streamable HTTP. Validar o pacote Laravel MCP e as duas revisões de protocolo em homologação.
- O Laravel continuará responsável por autorização, valores, taxas, saldo, persistência e documentos. O assistente interpreta voz, imagem, PDF ou planilha e envia dados estruturados.
- A maior dependência técnica é extrair as operações de recepção e distribuição do controlador web e reaproveitá-las tanto na interface atual quanto no MCP. A pré-distribuição já fornece mecanismos úteis de versão, histórico e conciliação.
- Cada conexão tem usuário, cliente OAuth, organizações autorizadas e permissões específicas. Cada chamada revalida vínculo ativo e autorização atual. A confirmação de escrita ocorre no SGC.
- Piloto pessoal recomendado com Claude remoto ou um cliente de desenvolvimento. O ChatGPT Plus pessoal não é uma premissa para escrita MCP. O Gemini pessoal documenta disponibilidade nos EUA. Detalhes na matriz.
- A Hostinger é candidata para piloto de baixo volume. O relato de 429 exige diagnóstico específico. Prever medição antes de contratar infraestrutura adicional.

## Índice

1. [Sistema atual](01-system-analysis.md)
2. [Arquitetura](02-integration-architecture.md)
3. [Ferramentas](03-tools-catalog.md)
4. [Autenticação e aplicativos conectados](04-authentication.md)
5. [Isolamento multi-tenant](05-tenant-isolation.md)
6. [Privacidade](06-privacy-and-data-protection.md)
7. [Lotes e confirmações](07-batch-operations.md)
8. [Segurança e auditoria](08-security-and-audit.md)
9. [Hospedagem](09-infrastructure.md)
10. [Cenários reais](10-use-cases.md)
11. [Compatibilidade](11-client-compatibility.md)
12. [Configuração](12-setup-guide.md)
13. [Testes](13-testing-strategy.md)
14. [Implementação por fases](14-implementation-roadmap.md)

A documentação descreve uma proposta. Os comandos de configuração pertencem à etapa futura de implementação. A aferição desta análise usa o repositório local, testes selecionados e documentação pública. Credenciais, configuração efetiva da hospedagem e dados de produção ficaram fora da inspeção.
