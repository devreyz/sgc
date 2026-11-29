# Pré-registros e operações em lote

## Fluxo

```mermaid
sequenceDiagram
    participant C as Cliente MCP
    participant S as SGC
    participant U as Usuário no SGC
    C->>S: Consultar contexto e schema
    C->>C: Preparar linhas e esclarecer dúvidas
    C->>S: Validar lote
    S-->>C: Resumo e referência de revisão
    U->>S: Revisar e confirmar
    C->>S: Efetivar lote confirmado
    S-->>C: Resultado persistido
```

1. Contexto retorna schema e catálogo versionados. O cliente usa referências exatas, revisa ambiguidade e evita chamadas por linha.
2. Enviar lote limitado com referência da linha, schema, chave de requisição e entidade autorizada. O Laravel normaliza decimais, valida unidades, confirma relacionamento e consolida quantidades para validar limites cruzados.
3. Persistir conteúdo canônico, hash, ator, cliente, conexão, período, tenant, revisão de schema e expiração. Uma edição produz nova versão, invalida a aprovação e exige nova revisão. TTL inicial de 30 minutos para validação, a homologar.
4. A tela web mostra as linhas, quantidades, relações e avisos vindos do SGC. Aprovação server-side vincula hash, versão, tenant, ator e conexão. A ferramenta recebe só a referência do lote.
5. Efetivar em transação única com trava do lote, ordem estável de travas e nova autorização e validação. Validar saldo, destino, preço, taxa, situação, limites, concorrência e versão. Se a nova prévia divergir do que foi aprovado, retornar `stale_data`; não recalcular e gravar silenciosamente.
6. Persistir o estado e as referências resultantes na mesma transação dos registros. Logo após commit, disparar efeitos externos como notificações por job confiável. Se a conexão cair, consultar estado ou reenviar a mesma referência.
7. Estados propostos: validado, aguarda confirmação, aprovado, aplicado, inválido, expirado, cancelado. Atrasos não autorizam novo lote; a consulta de estado recupera a operação original.

### Atomicidade e referências

Começar com um tipo de operação, tenant e projeto por lote. Recepção cria registros pendentes. Distribuição oficial exige recepção aprovada. Pré-distribuição é declaração operacional e usa regras de edição, atribuição e versão próprias. IDs temporários servem para feedback por linha; dependências entre novos registros, se necessárias, entram em fase posterior com grafo acíclico, referências internas ao lote e validação das transições. Nunca confirmar recepção e distribuição automaticamente para contornar a conferência.

Derivar idempotência de tenant + conexão + ator + operação + chave. Mesmo conteúdo devolve o resultado original. Conteúdo divergente na mesma chave gera conflito. Não usar cache como autoridade de escrita. Limitar tentativas concorrentes e preferir lock no banco antes de decidir a gravação.

### Onde reaproveitar

[Pré-distribuições](../../app/Services/PreDistributions/PreDistributionSheetService.php) e [conciliação](../../app/Services/PreDistributions/PreDistributionReconciliationService.php) oferecem precedentes de versão, chave, reserva e trilha. [Distribuição oficial](../../app/Http/Controllers/Delivery/DeliveryRegistrationController.php) usa preço e saldo oficiais. [Recepções](../../app/Models/ProductionDelivery.php) validam projeto/associado e mantêm seus valores físicos. [Criação de OS](../../app/Services/Services/CreateServiceOrder.php) e sincronização offline seguem contratos próprios, reutilizáveis na etapa de serviços.
