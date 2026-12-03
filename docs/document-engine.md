# Motor documental do SGC

## Arquitetura atual e pontos de integração

| Recurso | Situação | Código | Limite e integração |
| --- | --- | --- | --- |
| Tipos, modelos e personalização | Reutilizável | `DocumentTemplate`, `SystemPdfConfigurationResolver` | Chaves estáveis já identificam PDFs e variantes por projeto, cliente e organização compradora. A biblioteca referenciará essas mesmas chaves. |
| Editor, páginas, margens, estilos e prévia | Reutilizável | `SecretaryPortalController`, `resources/views/secretary/editor.blade.php`, `system-editor.blade.php` | O editor permanece como entrada para modelos locais. Tipos nativos recebem dados estruturados pelo ponto de geração existente. |
| Cabeçalhos, rodapés e tabelas | Reutilizável | `PdfLayoutTemplate`, `TemplatedPdfService`, `SecretaryPortalController::reportTable` | Layouts locais só podem ser resolvidos no tenant de origem. Variantes globais usam as opções compatíveis do tipo, sem referenciar IDs locais. |
| Registro de variáveis | Parcial | `DocumentTemplate::getAvailableVariables`, `DocumentGeneratorService` | As chaves legadas permanecem válidas. Novos provedores devem declarar os dados e validar campos manuais no servidor. |
| Emissão, versões e armazenamento | Parcial | `GeneratedDocument`, `OfficialLetterService`, `SyncOfficialLetterToDrive`, `CloudDocument` | A emissão de ofício já registra versões e bytes de PDF. A emissão nativa pode aproveitar o registro existente com snapshot e caminho privado próprios. |
| Visualização, exportação e Android | Reutilizável | `TemplatedPdfService`, `NativeDocumentPlugin.java`, `pdfjs-dist`, `data-sgc-pdf` | Usar o visualizador e as respostas PDF existentes. Filas do Laravel podem processar cargas maiores se houver worker no servidor. |
| Consolidação financeira | Reutilizável | `SalesProject::approvedDistributions`, `AnalyticalDeliveryReport`, `FinancialAmount` | Relatórios devem usar distribuições aprovadas e valores decimais. Comprovantes de membro e de cliente continuam com seus próprios fluxos de emissão. |
| Per capita e cobertura | Reutilizável | `ConsumptionReportService`, `ConsumptionCalculator`, `PlanningRuleEvaluator`, `ProjectPlanningController` | O Planejamento já permite regras versionadas por projeto, público, conversões e interseção de ciclos. Usar o resultado de conformidade e seus snapshots no futuro dossiê. |
| Conferência | Parcial | `BillingDocumentReconciliationService`, `DeliveryConferenceSheetController` | A conferência contábil existente compara vínculos e documentos internos. Um importador externo precisa conservar o original, os dados extraídos e as decisões de revisão. |

```mermaid
flowchart LR
    A[Secretaria e módulos] --> B[Configuração documental]
    C[Relatórios e cadastros] --> D[Renderização PDF]
    B --> D
    D --> E[Visualização e emissão]
```

```mermaid
flowchart LR
    A[Biblioteca global] --> B[Ativação e resolução]
    C[Contexto autorizado] --> D[Dados e conferência]
    B --> E[PDF e snapshot]
    D --> E
```

## Fontes e dados complementares

| Contexto | Origem automática | Dados eventualmente manuais |
| --- | --- | --- |
| Organização e representante | `Tenant` e configurações da organização | Representante por ato quando diferente do cadastro |
| Fornecedor associado | `Associate` e identidade local em `TenantIdentityService` | Complementos que não constem no cadastro |
| Projeto e contrato | `SalesProject`, incluindo `contract_number` | CPR, TPAF e identificação da chamada quando o cadastro não os informar |
| Destino | `Customer`, `Organization` e vínculo da distribuição | Representante, população e período de consumo conforme documento de referência |
| Produtos, preços, entregas | `Product`, `ProductionDelivery`, tabelas de preços e vínculos aprovados | Equivalências de unidade e aliases externos precisam de validação explícita |
| Comprovantes, receitas e despesas | `CustomerBillingReceipt`, `AssociateReceipt`, identidades e movimentos financeiros existentes | Número, chave e dados de transporte vindos da NF-e ou conferidos manualmente |
| Serviços, ordens e beneficiários | `ServiceOrder` e serviços de prestação de contas | Informações adicionais exigidas por cada formulário |

## Migração e verificação

1. Registrar versões globais de configuração e referências de ativação em tabelas aditivas. Preservar os modelos locais e suas rotas.
2. Integrar as ativações ao resolvedor. Uma variante local específica tem prioridade. Sem seleção compatível, permanece a configuração legada.
3. Ligar as fontes autorizadas aos documentos nativos. Validar dados ausentes, valores zero, preços, unidades e identificação antes da emissão.
4. Arquivar bytes e snapshot em armazenamento privado. Comparar dados externos com a mesma fonte de distribuições, preservando a origem e as diferenças individuais.
5. Validar publicação, atualização de versão, fallback, isolamento, arquivo malformado, somas decimais e renderização multipágina. Usar fixtures fictícias nos testes.

O repositório dispõe de Dompdf, visualizador PDF e infraestrutura de filas. A disponibilidade de executáveis de OCR, processadores de Word e workers contínuos depende da hospedagem e deve ser medida antes de se tornar requisito. Modelos institucionais exigem conferência contra o original em branco aplicável e aprovação editorial antes da publicação.

## Fluxos disponíveis

- **Super Admin → Sistema → Modelos globais.** Cadastro e edição de rascunhos, publicação, nova versão e descontinuação. A versão publicada permanece imutável. A descontinuação impede novas ativações e mantém os vínculos existentes até a organização optar pela troca.
- **Secretaria → PDFs do sistema → Biblioteca global.** Prévia fictícia para os tipos com amostra, ativação por tipo na organização ou em projeto compatível, atualização explícita e desativação. A configuração local específica continua prevalecendo sobre a ativação do projeto. Uma configuração local geral prevalece sobre o padrão global da organização. Sem ativação ou configuração local, o PDF usa o padrão já registrado no sistema.
- **Contabilidade → Relatório analítico → Documentos PAA e PNAE.** Prévia de relatórios internos por fornecedor, emissão em PDF e arquivo privado com snapshot. O PAA recebe o relatório de pré-transmissão e o PNAE recebe o de fornecimento. Ambos usam a consulta de distribuições aprovadas do `AnalyticalDeliveryReport`. O Planejamento também oferece acesso ao contexto do projeto quando o usuário tem permissão na Contabilidade.
- **Conferência de documentos externos.** A CPR estruturada em PDF e o XML processado de NF-e preservam o arquivo recebido, a extração e a comparação. A conferência exibe diferenças que se anulariam no valor total e conserva as referências de origem. O vínculo explícito de produto guarda a justificativa e mantém os dados extraídos originais. Aprovação exige correspondência de todas as linhas. O cancelamento conserva o arquivo e registra autoria e justificativa. O XML contém declarações fiscais do arquivo recebido. A conferência interna não consulta situação ou assinatura na SEFAZ.
- **Dossiê de fornecimento.** O ZIP reúne os arquivos selecionados que usam o mesmo projeto, período e snapshot de distribuições. Inclui manifesto com estado e hash dos documentos. Conferências canceladas ficam fora da exportação. A exportação requer a extensão ZIP do PHP.
- **Operação.** A migração é aditiva e torna opcional o vínculo de `GeneratedDocument` com um modelo legado. O arquivo e os dados pessoais ficam no contexto autorizado da Contabilidade. Para disponibilizar a extração CPR, configure `DOCUMENT_PDFTOTEXT` com o executável Poppler no servidor e valide o layout usando relatórios reais autorizados. O importador atual requer camada de texto e identificadores legíveis.

## Etapas pendentes

O catálogo atual configura tipos nativos já registrados. Ainda faltam composição de novos documentos pelo editor com componentes globais, campos complementares generalizados, correções de valores extraídos, extração OCR, adaptadores DOCX e PDF de formulário, lote com filas e checklist configurável para a prestação de contas. A conferência de per capita permanece em Planejamento, onde as regras versionadas já existem.

O anexo ilustrativo de PAA apresenta o TRA com a referência de julho de 2025. A [versão do Título 30 localizada no manual da Conab](https://www.gov.br/conab/pt-br/acesso-a-informacao/institucional/atos-normativos/manual-de-operacoes-1/30_compra_com_doacao_simultanea_cds.pdf) apresenta o comunicado de setembro de 2025. Para publicar o TRA e a declaração como formulários institucionais, é necessário confirmar os arquivos oficiais em branco e a revisão aplicável ao projeto e à unidade regional. O relatório interno de pré-transmissão é distinto do relatório emitido pelo PAANet após a transmissão.
