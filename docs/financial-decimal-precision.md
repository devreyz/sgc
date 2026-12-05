# Precisão decimal e conciliação financeira no SGC

## Finalização do catálogo e da ativação

| Perfil | Método | Uso |
|---|---|---|
| SGC_STANDARD | Decimal exato com arredondamento na fronteira de cada documento | Padrão do SGC |
| CONAB_H06 | Multiplicação e acumulação binary64 na ordem estável dos registros, com conversão do bruto para decimal em centavos | Comparação ou adoção homologada |
| CONAB_H07 | Acumulação binary64 de quantidades compatíveis por produto e preço antes da multiplicação, com conversão para decimal em centavos | Comparação ou adoção homologada |

O console e a ação **Comparar cálculos** na tabela de Tipos de Projeto usam os mesmos adaptadores. A ação exige permissão para editar o tipo e consultar o financeiro, aplica a visibilidade de projetos do Portal Contábil e disponibiliza o resultado em JSON. Mesmo quando o total geral coincide, cada produto e fornecedor tem sua diferença calculada. O formato de auditoria mantém a soma das linhas exibidas como diagnóstico de apresentação.

Para habilitar uma comparação, inclua o identificador estável do tipo personalizado no mapa `conab_comparison_types` do tenant em `config/financial_precision.php`. Antes da homologação, o comparativo apresenta H06, H07 e a referência decimal. Para uma homologação comprovada, registre **um** perfil em `conab_approvals[tenant][slug]` com `profile`, `effective_from` no formato AAAA-MM-DD e `approval_reference` identificando a evidência. A data é avaliada no fuso da aplicação. A partir dela, somente a estratégia homologada é exibida ao lado do padrão no comparativo desse tipo. O PAA genérico e os demais tipos nativos seguem SGC_STANDARD. A configuração entregue mantém os mapas vazios.

A fronteira do faturamento existente foi preservada. Quantidades compatíveis são consolidadas na linha documental e a soma de linhas monetárias forma a obrigação. Com SGC_STANDARD, calcula-se a taxa sobre o bruto exato. Com um perfil CONAB vigente, o bruto compatível em centavos entra no cálculo decimal das taxas e do líquido. O snapshot registra a política adotada, a referência de homologação e o bruto matemático original por linha. Comprovantes de associados mantêm as regras de taxa por distribuição, aplicam o bruto compatível na consolidação do documento e derivam o líquido a partir das parcelas monetárias armazenadas. As distribuições continuam fornecendo as quantidades e os preços originais, e as auditorias comparam a base exata congelada para distinguir mudanças reais de diferenças de método.

Os relatórios analíticos preservam a soma exata para projetos padrão. Projetos CONAB calculam o bruto compatível por linha analítica de projeto, fornecedor, destinatário e produto a partir dos fatores originais. O líquido analítico usa esse bruto e as taxas registradas. O total aprovado de uma cobrança ou comprovante continua vindo do snapshot, inclusive no PDF, no exportador e na liquidação. Os documentos de programa preservam seus agrupamentos e aplicam o perfil vigente aos acumulados no escopo do documento.

As duas vias em PDF do comprovante do associado usam os totais da prévia financeira ou do registro emitido. Quando o detalhamento das distribuições difere desses totais, o PDF identifica a origem de cada valor. O cálculo percentual efetivo aplica a escala existente apenas depois de multiplicar por 100.

Ambos os adaptadores reproduziram as 83 observações do demonstrativo analisado. Em um caso sintético de três parcelas de 0,024 × 0,625, o resultado exato é 0,045, H06 produz 0,04 e H07 produz 0,05. A reprodução da amostra comprova a aderência documental nesse conjunto. A escolha financeira exige evidência independente sobre cobrança, taxa, repasse e recebimento.

### Microbenchmark dos perfis

Medianas de cinco execuções após aquecimento em PHP 8.3.1. Cada fator representa 0,0049 × 1,0000. O teste mede processamento em memória com operandos previamente carregados.

| Fatores | SGC_STANDARD | CONAB_H06 | CONAB_H07 | Resultado monetário |
|---:|---:|---:|---:|---:|
| 1.000 | 1,53 ms | 0,59 ms | 0,78 ms | 4,90 |
| 10.000 | 15,17 ms | 5,94 ms | 8,36 ms | 49,00 |
| 100.000 | 171,45 ms | 86,09 ms | 76,51 ms | 490,00 |

O deploy desta etapa utiliza o schema existente. Para suspender uma adoção futura, retire a associação homologada e recarregue o cache de configuração. A reversão vale para novos cálculos, e documentos já aprovados seguem as versões gravadas.

### Verificação final

| Verificação | Resultado |
|---|---|
| Regressão financeira selecionada em SQLite | 97 aprovados, 1.565 asserções |
| Integração e concorrência em MySQL 8.0.31 descartável | 21 aprovados, 95 asserções |
| Fixture CONAB | 81/83 em SGC_STANDARD e 83/83 em cada adaptador |
| Histórico, isolamento e pagamentos | Verificados na seleção, inclusive saldo real de um centavo e conferência contra a base matemática congelada |
| Formatação da data no PDF | A asserção anterior esperava um separador que o cabeçalho deixou de usar. O teste agora verifica a data exibida na via direta e sua supressão na via de sistema |
| Suíte inteira da aplicação | Fora desta seleção |

Arquivos centrais desta finalização incluem `ConabAmount.php`, `FinancialPrecisionPolicy.php`, `ProjectFinancialPolicyResolver.php`, `financial_precision.php`, `ConabPrecisionSimulation.php`, `SalesProjectTypeResource.php`, `CustomerBillingLineConsolidator.php`, `CustomerBillingReceiptService.php`, `AssociateReceiptService.php`, `ProjectFinancialCalculator.php`, `AnalyticalDeliveryReport.php`, `ProgramDeliveryReport.php`, `ProgramDocumentsController.php`, `AssociateReceiptPresentation.php`, `TemplatedPdfService.php`, `DeliveryRegistrationController.php`, os templates de comprovante e os serviços de auditoria. Os logs de regressão por caso ficam em `storage/app/private/precision-finalization-sqlite.xml` e `storage/app/private/precision-finalization-mysql.xml`.

## Integração por tipo de projeto na etapa anterior

O tipo estável é o valor de `sales_projects.type`. Os tipos nativos usam `ProjectType` e os cadastrados por organização usam o `slug` de `SalesProjectType`. A configuração de precisão reaproveita esses identificadores. O resolvedor verifica o tenant, fixa a versão por contexto e permite usar os agrupamentos que já fazem parte da metodologia do SGC.

| Contexto | Serviço e fonte de verdade | Política efetiva |
|---|---|---|
| Nova cobrança | `CustomerBillingLineConsolidator` e `CustomerBillingReceiptService`, com o conjunto de distribuições oficiais selecionadas e as taxas do cliente | SGC_STANDARD v1, HALF_UP por linha consolidada. O JSON `fee_snapshot` registra a política de cada projeto |
| Novo comprovante do associado | `AssociateReceiptService`, com as distribuições elegíveis e as taxas do projeto do associado | SGC_STANDARD v1, consolidação exata antes do arredondamento de armazenamento |
| Documento de cobrança | Prévia de rascunho usa o cálculo vigente. Vias aprovadas usam os totais e as linhas congeladas quando disponíveis | A versão que consta no snapshot |
| Dossiê da folha | `BillingDossierReportService`, com as linhas congeladas e os totais aprovados no escopo da folha. O rateio existente usa vínculos compatíveis e serve à apresentação | A versão congelada. Documentos legados sem linhas preservam os totais, com detalhe operacional sinalizado |
| Exportação de cobrança | `CustomerBillingReceiptExport`, com linhas e totais congelados. O rodapé soma quantidades apenas quando compartilham unidade | A versão congelada. Valores financeiros de linha ausentes em cobrança histórica permanecem em branco |
| Recebimentos e indicadores | Saldos de clientes usam o total aprovado e o valor recebido. O portal do associado prioriza o valor aprovado do comprovante, inclusive se os vínculos atuais estiverem incompletos | Valores monetários em centavos. Distribuições sem obrigação aprovada continuam na apuração operacional |
| Relatórios analíticos e de programa | Quantidades e preços das distribuições aprovadas no escopo. O analítico identifica a política de cada projeto e consolida o valor preciso quando compartilham a mesma metodologia | Fronteiras analíticas do SGC_STANDARD v1. Os relatórios por período representam os fatos operacionais |

O dossiê aplicava taxas atuais para recompor valores de cobranças aprovadas. O portal do associado inferia o valor devido a partir das distribuições vinculadas mesmo quando o comprovante já tinha valor congelado. O exportador somava quantidades incompatíveis no rodapé. A integração corrige esses caminhos, mantém a referência operacional disponível e preserva os registros previamente gravados. Dois faturamentos independentes com referência exata de 10,004 aprovam 10,00 cada. Uma consolidação analítica única pode apresentar 20,01. O saldo financeiro segue 20,00 nesse exemplo.

### Comparação sob demanda

Por padrão, todos os projetos têm o perfil oficial SGC_STANDARD. `config/financial_precision.php` pode associar identificadores de tipos personalizados a um tenant para diagnóstico CONAB. Cadastre a associação somente para um identificador já utilizado pela organização, por exemplo `123 => ['paa_conab']` no mapa `conab_comparison_types`. Tipos genéricos do enum, como `paa`, permanecem fora da lista elegível.

```text
php artisan precision:simulate --tenant=123 --project=456 --from=2026-10-01 --to=2026-10-31
```

O comando também aceita `--customer` e mantém o modo de fixture local. O comparativo usa as distribuições oficiais aprovadas no escopo informado e seus preços históricos. A estratégia H07 fica isolada na simulação. O resultado discrimina totais, produtos, fornecedores e o resíduo entre o total independente e a soma dos produtos. A ferramenta é administrativa via console. O cadastro de projetos e o personalizador dos PDFs continuam com seus fluxos existentes.

### Banco, histórico e liberação

A implementação usa apenas os campos existentes e o JSON dos snapshots de novas emissões. Foram preservados quantidades, preços, pagamentos, cobranças e comprovantes históricos. A análise de referências exige a seleção e o período corretos. Uma leitura do projeto inteiro pode produzir um resultado diferente do valor de uma folha parcial, e valores ausentes em snapshots legados limitam a reconstrução de detalhes por linha.

A liberação do código mantém a metodologia financeira nativa como padrão. O diagnóstico é opcional por tenant e identificador estável. Uma eventual ativação financeira externa depende de demonstrativos independentes e da confirmação das regras de cobrança, recebimento, taxa e repasse. A reversão desta etapa consiste em restaurar a revisão anterior do código e atualizar o cache de configuração no fluxo habitual de publicação. As obrigações já emitidas permanecem nos snapshots gravados.

### Validação e desempenho desta integração

A fixture privada foi executada no motor do SGC. H06 e H07 reproduziram 25/25 linhas, 8/8 fornecedores, 12/12 produtos, 37/37 acumulados e 1/1 total. Na comparação do projeto sintético, o valor padrão foi 4350,08 e o candidato foi 4350,07 com a mesma quantidade e o mesmo preço. Os testes verificam o bloqueio para PAA genérico e a separação entre tenants. Um recebimento de 14944,26 sobre 14944,27 deixa saldo de 0,01. Após receber o centavo restante, o saldo chega a zero com a linha de apresentação ainda em 14944,26.

Microbenchmark local em PHP 8.3.1 com sete medições após aquecimento. Compara o agregador anterior e a mesma agregação acrescida da verificação de escopo e da resolução de política. Os tempos incluem apenas processamento em memória.

| Registros | Anterior | Com resolução e validação | Soma monetária |
|---:|---:|---:|---:|
| 1.000 | 12,34 ms | 11,23 ms | 4,90 |
| 10.000 | 79,73 ms | 80,03 ms | 49,00 |
| 100.000 | 555,46 ms | 573,39 ms | 490,00 |

Os resultados cobrem os serviços integrados, o PDF de dossiê, a exportação de cobrança e os indicadores citados. Os componentes legados que exibem detalhes operacionais ainda podem transportar números no contrato existente. O benchmark de SQL com volume real e a homologação financeira CONAB dependem de ambiente e registros independentes.

| Verificação desta etapa | Estado | Resultado |
|---|---|---|
| Suíte financeira selecionada em SQLite | FAILED | 81 de 82 casos aprovados, com 1.486 asserções. A única falha, na formatação do carimbo de data do PDF, já estava presente na linha de base |
| Integração selecionada e concorrência em MySQL 8.0.31 | PASSED | 18 casos e 66 asserções. Instância em diretório descartável e acesso local |
| Fixture CONAB completa e cenários de meio centavo | PASSED | Repetição pelo comando do SGC e cobertura automatizada das duas estratégias candidatas e dos sete exemplos adicionais |
| Suíte completa da aplicação nesta revisão | NOT_EXECUTED | O recorte inclui os módulos financeiros afetados |
| Ativação financeira de CONAB | BLOCKED | A evidência disponível cobre compatibilidade documental |

Os resultados por caso estão em `storage/app/private/project-precision-tests.xml` e `storage/app/private/project-precision-mysql.xml`. A matriz detalhada da fixture permanece em `storage/app/private/project-precision-conab-results.json`.

Arquivos desta integração incluem `config/financial_precision.php`, `ProjectFinancialPolicyResolver.php`, `FinancialPrecisionPolicy.php`, `CustomerBillingLineConsolidator.php`, `CustomerBillingReceiptService.php`, `AssociateReceiptService.php`, `AssociateFinancialSummaryService.php`, `CustomerBillingReceipt.php`, `FinancialDocumentPaymentService.php`, `HubActivity.php`, `BillingDossierReportService.php`, `billing-dossier-report-body.blade.php`, `CustomerBillingReceiptExport.php`, `AnalyticalDeliveryReport.php`, `ProgramDeliveryReport.php`, `ConabPrecisionSimulation.php` e `SimulateConabPrecision.php`. Os testes de referência e de integração foram incorporados aos arquivos de teste existentes.

## Resumo executivo

A distribuição oficial aprovada é a fonte para quantidade e preço no fornecimento de produtos. O bruto de referência é o produto desses dois valores. A taxa de um projeto segue sua configuração e a taxa do cliente segue seu próprio cadastro. A liquidação usa o valor congelado do documento e as parcelas, alocações ou eventos efetivamente registrados. Cada origem tem seu próprio estágio de arredondamento.

A alteração mantém decimais exatos nos novos cálculos integrados, preserva a política documental por linha do faturamento de clientes e usa a soma exata antes de arredondar os totais do relatório analítico. A diferença entre o total do relatório e a soma das linhas impressas fica disponível no diagnóstico e no PDF. Os documentos de programas continuam apresentando os incrementos de um subtotal arredondado, com o valor exato disponível no payload.

## Matriz de auditoria

O inventário estático incluiu models, migrations, controllers, serviços, jobs, observers, commands, Filament, Livewire/Volt, templates, JavaScript, SQL, exportações, importações e testes. A matriz detalha os caminhos financeiros verificados. Encontrar uma conversão por busca estática indica um ponto de revisão. A revisão de cada chamador legado é necessária antes de migrar todo um módulo.

| Módulo | Arquivo | Método | Cálculo anterior | Fonte de verdade | Precisão anterior | Estágio anterior | Risco | Problema identificado | Solução ou pendência | Migração | Risco de regressão |
|---|---|---|---|---|---|---|---|---|---|---|---|
| Distribuição oficial | `ProductionDelivery.php`, `FinancialDistributionService.php` | `exactGrossValue`, `processDelivery` | Produto via accessor float e fallback BCMath | Quantidade e preço oficial. Líquido e taxa persistidos quando presentes | Quantidade e preço 4, bruto gerado 4 | Accessor e armazenamento | Alto | Reconversão de bruto e saldo por float | Produto decimal e leitura do saldo persistido. Accessor numérico legado mantido para consumidores existentes | Diferida para ampliar escala física | Médio |
| Conferência e devolução | `DeliveryRegistrationController.php`, `DeliveryQuantityAdjustmentService.php` | Validação de origem e `adjust` | Float e margens fixas no saldo | Recepção e distribuições ativas do mesmo tenant | 4 no schema | Durante comparação | Alto | Um excesso real podia passar e o saldo padrão era calculado antes do lock | Soma decimal sob lock, validação da escala e relatório de excedente sem margem | Nenhuma | Médio |
| Vínculos financeiros | `FinancialDistributionInvariantService.php` | `assertCommonProjects` | Positividade via cast float | Distribuição aprovada vinculada à origem, cliente e projeto | 4 | Durante validação | Médio | Cast mistura ausência com valor inválido | Validação do decimal no contexto existente | Nenhuma | Baixo |
| Taxas de projetos/cliente | `ProjectFinancialCalculator.php`, `ProjectFee.php`, `CustomerProjectFee.php` | `calculate`, `applyFees`, `calculateWithFees` | BCMath com cortes intermediários | Taxas ativas de cada escopo e fallback de projeto | 8 no cálculo, taxas 4 no schema | Depois de cada operação | Alto | Perda cumulativa de frações e rótulos via float | Multiplicação e divisão exata por 100, soma exata e formatação decimal. Percentual efetivo legado mantém sua escala de compatibilidade | Nenhuma | Médio |
| Comprovante do associado | `AssociateReceiptService.php` | `computeSnapshot`, `freezeReceipt` | Entrada pelo accessor float e redução a 8 por distribuição | Distribuições vinculadas, taxa de projeto e snapshot congelado | 8 no cálculo, 4 na coluna | Por parcela e no armazenamento | Alto | Bruto de referência passava por float, resíduos somados após corte | Totais decimais exatos no snapshot novo e arredondamento explícito a 4 nas colunas | Nenhuma | Médio |
| Cobrança de clientes | `CustomerBillingLineConsolidator.php`, `CustomerBillingReceiptService.php` | `consolidate`, `computeSnapshot` | Consolidação em escala fixa 8 e normalização inválida para zero | Distribuições aprovadas e taxa própria do cliente | 8 bruto, 2 por linha | Linha consolidada | Alto | Dados inválidos pareciam zero, produto podia exceder a escala intermediária | Decimal exato, preço e unidade na chave, HALF_UP por linha, metadados no snapshot | Nenhuma | Médio |
| Pagamentos e cheque | `FinancialAmount.php`, `FinancialCheckService.php`, `FinancialDocumentPaymentService.php` | `paymentCents`, `issue`, `balanceDecimal` | Cheque com round(float), saldo float e tolerância | Saldo do comprovante ou obrigação congelada | 2 | Entrada e liquidação | Crítico | Comparação passava por float e uma margem | Centavos decimais, entrada de pagamento validada e saldos de serviços convertidos a partir dos centavos inteiros | Nenhuma | Médio |
| Auditoria e conciliação interna | `FinancialIntegrityAuditService.php`, `BillingDocumentReconciliationService.php` | `auditReceipts`, `differentMoney` | Comparação por float ou tolerância de um centavo | Parcelas, distribuições e documentos congelados | 2 a 4 | Comparação | Alto | Divergência de um centavo ficava invisível | Comparação em decimais, com alertas para diferenças e sem escrita | Nenhuma | Baixo |
| Prestação de serviços | `ServiceCalculationRules.php`, `ServiceCompositionCalculator.php`, `ServiceMoney.php` | `amountDecimal`, `amount`, composição e pagamento | Conversão de operandos a float e corte intermediário; pagamentos usam centavos inteiros | Catálogo, execução validada, obrigação e eventos | 4 em campos de execução recentes, 2 na liquidação e em campos legados | Por fórmula e liquidação | Alto | Perda de precisão antes da fórmula | Fórmula decimal integrada. Composição e adapters legados ainda aceitam ou devolvem números | Diferida para ampliar horas | Médio |
| Relatório analítico | `AnalyticalDeliveryReport.php`, `analytical-delivery-report.blade.php` | `build`, `totals` | Soma exata em SQL DECIMAL e soma posterior das linhas arredondadas | Distribuições aprovadas, líquido armazenado quando presente | 8 no bruto, 4 na taxa, 2 na apresentação | Linha anterior ao subtotal | Alto | Resultado depende do número de linhas exibidas | Soma dos valores exatos em cada grupo e diagnóstico que evidencia o resíduo | Nenhuma | Médio |
| Relatórios PAA/PNAE | `ProgramDeliveryReport.php` e templates de programas | `build`, `decimal` | Acumulação BCMath em escala fixa e incremento documental | Distribuições com quantidade e preço aprovados | 4 e 8 no cálculo. Escala visual depende do programa | Subtotal fornecedor/cliente/produto | Médio | O payload usava o mesmo campo para bruto real e valor da linha | Bruto exato disponível junto com o incremento já utilizado na apresentação | Nenhuma | Médio |
| Relatórios legados e portal | `ReceiptDataBuilder.php`, `DeliveryReportService.php`, `AssociateFinancialSummaryService.php`, `BillingDossierReportService.php` | Prévia, agrupamentos e relatórios | Float em prévias e cálculos de apresentação, BCMath em dossiês e rateios existentes | Vínculos, valores persistidos e snapshots conforme a tela | 2 a 8 | Variável | Alto | Alguns consumidores ainda recalculam valores ou somam saídas formatadas | Pendente validar contratos de payload e compatibilidade com snapshots antes de migrar cada chamada. Rateios dependem de política autorizada | A definir por módulo | Alto |
| Reservas, estoque e saldos operacionais | `BuyerRequestFulfillmentService.php`, `AssociateProjectLimitService.php`, `PreDistributionReconciliationService.php`, `StockService.php` | Limites, reserva, conciliação de pré-distribuição e movimentos | DECIMAL/BCMath em parte do fluxo, agregados float em outros pontos | Recepção, distribuição, reservas e movimentos autorizados | 3–4 na maioria das quantidades auditadas | Persistência e comparação | Alto | Limites via float e tolerâncias permanecem em escopos operacionais específicos | Pendente validar as regras de limites, conversões de unidade e casos em concorrência no MySQL | A definir | Alto |
| Extratos, APIs, exportações e importações | `FinancialDocumentPresenter.php`, `CustomerBillingReceiptExport.php`, `DeliveryRegistrationController.php`, `resources/js` | Serialização, leitura de planilhas e interface | Casts para números em payloads legados, cálculos auxiliares JS, células numéricas em exportações | Documento e registros de origem de cada fluxo | Dependente do consumidor | Transporte ou apresentação | Alto | Consumidores podem perder dígitos ou fazer novo cálculo sobre números formatados | Pendente validar o contrato ponta a ponta e migrar consumidores para strings com semântica explícita | A definir | Alto |
| Compatibilidade externa | `ExternalFinancialReconciliation.php`, `ConabPrecisionSimulation.php`, `SimulateConabPrecision.php` | `compare`, `summarize`, `run` | Conferência prévia sem comparação das hipóteses do anexo | Valores declarados no demonstrativo fornecido | Precisão observável de 3, 4 e 2 | Por fornecedor, produto, acumulados e total | Alto | Total geral comum podia ocultar discrepâncias nas linhas | Simulação local sem banco e comparação por nível, com resíduo líquido, absoluto e máximo | Nenhuma | Baixo |

## Arquitetura e políticas

`App\Support\Decimal` valida entradas e usa `Brick\Math\BigDecimal` 0.14. Operações como soma, subtração, multiplicação, comparação, valor absoluto, mínimo e máximo são fornecidas por Brick Math. Divisões não exatas exigem escala e modo. Entradas canônicas e localizadas têm parsers separados. Números JSON legados continuam sendo aceitos nos pontos de integração existentes, enquanto novos cálculos e resultados de conciliação usam strings ou objetos decimais. As rotinas legadas com BCMath continuam dependentes de `ext-bcmath`.

| Política | Versão | Escala de saída | Fronteira |
|---|---:|---:|---|
| SGC_CUSTOMER_BILLING | 1 | 2 | HALF_UP por linha consolidada e por taxa. Líquido calculado pela diferença entre os componentes documentais em centavos |
| SGC_ASSOCIATE_RECEIPT | 1 | 4 | HALF_UP nas colunas do snapshot após somar. O JSON guarda totais exatos. Pagamento usa centavos aplicados ao valor congelado |
| SGC_ANALYTICAL_DELIVERY | 1 | 2 | HALF_UP por nível de apresentação. Cada agrupamento arredonda sua própria soma exata |
| SGC_PROGRAM_DELIVERY | 1 | 2 | HALF_UP no subtotal de fornecedor, cliente e produto. Cada linha de preço apresenta a diferença para o subtotal arredondado anterior |
| Simulação CONAB | 1 | 2 | Candidatas experimentais. As variantes binary64 vivem exclusivamente no serviço de simulação |

HALF_UP resolve empates afastando de zero. HALF_DOWN aproxima de zero no empate. HALF_EVEN escolhe o último dígito par no empate. UP afasta de zero, DOWN trunca em direção a zero, CEILING aproxima de mais infinito e FLOOR de menos infinito. O valor `-0.005` vira `-0.01` com HALF_UP e `0.00` com HALF_EVEN. O bruto menos taxas produz o líquido exato. Arredondar componentes independentemente pode romper essa igualdade, como no caso de R$ 0,05 com taxa de 50%. O faturamento de clientes já deriva o líquido de componentes em centavos. O registro de pagamentos segue o saldo congelado.

A conciliação calcula **externo declarado − interno arredondado**. Mantém valores declarados e liquidados como observações separadas. Uma diferença só recebe a classificação de arredondamento quando existe uma política alternativa comprovada no contexto. Uma observação ausente permanece nula. A soma de diferenças absolutas evidencia valores que se compensam no total líquido.

## Referência CONAB/SIGPAA/PAANET

| Medição | Valor |
|---|---:|
| Soma exata dos produtos a partir da quantidade e do preço apresentados | 14944.26589 |
| Total exato arredondado e total declarado nos dois documentos | 14944.27 |
| Soma das linhas SGC | 14944.27 |
| Soma das linhas CONAB | 14944.28 |
| Soma dos subtotais por fornecedor CONAB | 14944.26 |
| Soma dos consolidados por produto CONAB | 14944.26 |
| Divergências declaradas por fornecedor/produto | 11/25 |
| Divergências nos subtotais declarados por fornecedor | 4/8 |
| Soma absoluta das diferenças declaradas por fornecedor | 0.13 |

| Hipótese | Linhas | Fornecedores | Produtos | Acumulados | Geral | Soma absoluta | Maior diferença |
|---|---:|---:|---:|---:|---:|---:|---:|
| H01 Decimal HALF_UP | 25/25 | 8/8 | 11/12 | 36/37 | 1/1 | 0.02 | 0.01 |
| H02 Decimal HALF_EVEN | 25/25 | 8/8 | 11/12 | 37/37 | 1/1 | 0.01 | 0.01 |
| H03 Decimal HALF_DOWN | 25/25 | 8/8 | 12/12 | 36/37 | 1/1 | 0.01 | 0.01 |
| H04 Truncamento decimal | 14/25 | 6/8 | 9/12 | 16/37 | 0/1 | 0.38 | 0.01 |
| H05 Multiplicação binary64 e soma decimal da aproximação | 25/25 | 8/8 | 11/12 | 36/37 | 1/1 | 0.02 | 0.01 |
| H06/H10 Acumulação binary64 com formatação printf | 25/25 | 8/8 | 12/12 | 37/37 | 1/1 | 0.00 | 0.00 |
| H07 Soma binary64 da quantidade por produto/preço antes da multiplicação | 25/25 | 8/8 | 12/12 | 37/37 | 1/1 | 0.00 | 0.00 |
| H08 Soma dos valores arredondados nas linhas | 25/25 | 6/8 | 10/12 | 23/37 | 0/1 | 0.21 | 0.02 |
| H11 Acumulação binary64 em ordem invertida | 25/25 | 8/8 | 12/12 | 36/37 | 1/1 | 0.01 | 0.01 |
| H14 Quantidade normalizada a 3 casas | 25/25 | 8/8 | 11/12 | 37/37 | 1/1 | 0.01 | 0.01 |

A soma absoluta nesta tabela mede cada observação comparada, incluindo observações em níveis sobrepostos. Ela serve para avaliar a aderência da estratégia. Em P04, o decimal exato é 4350.075 e HALF_EVEN resulta em 4350.08. A referência declarou 4350.07. O acumulado de 348.625 resulta em 348.62 com HALF_EVEN e em 348.63 com HALF_UP. A inversão da ordem alterou um dos acumulados na simulação binary64. H09 (precisão oculta), H12 (políticas mistas) e H13 (arredondamento na distribuição elementar) permanecem sem evidência suficiente. A confiança das candidatas é experimental e limitada à referência única.

A fixture pseudonimizada está em `storage/app/private/precision-conab-reference.json`, em caminho ignorado pelo Git. O teste condicionado a `SGC_CONAB_PRECISION_REFERENCE` usa esse JSON. A saída completa inclui diferenças não explicadas e pode ser gerada localmente:

```powershell
php artisan precision:simulate storage/app/private/precision-conab-reference.json
$env:SGC_CONAB_PRECISION_REFERENCE='storage/app/private/precision-conab-reference.json'
php vendor/bin/phpunit --filter FinancialPrecisionTest
```

O JSON recebe `rows` com `supplier`, `product`, `quantity`, `unit_price`, `sgc_reported` e `conab_reported`. `supplier_totals` é indexado por fornecedor e guarda os dois valores declarados. `product_totals` é indexado por produto. `supplier_accumulated` e `consumer_accumulated` usam mapas ordenados conforme a sequência candidata. `grand_total` representa o valor externo declarado. Todos os campos decimais são strings.

## Banco, histórico, segurança e isolamento

As migrations atuais definem quantidade/preço da entrega como DECIMAL(12,4), bruto gerado e valores de taxa/líquido como DECIMAL(14,4). Comprovantes de associado e cliente armazenam bruto, taxas e líquido em DECIMAL(14,4), e pagamentos usam centavos. Há quantidades de execução recentes de serviços em DECIMAL(18,4) e campos legados com 2 casas. O motor suporta operandos de 6 casas e produtos de 12 ou mais em memória. Preservar seis casas na origem exige alterar a coluna, o cast, as validações de entrada, os índices e os consumidores correspondentes. Ampliar a escala não restaura os dígitos perdidos.

Nenhum DDL, backfill ou migração de produção foi executado. As novas políticas acompanham somente novos cálculos e snapshots produzidos pelos fluxos existentes. O resultado externo fica separado de registros de cobrança, pagamento e documentos validados. A devolução usa o tenant da entrega e consulta as distribuições sob a transação existente. Os relatórios continuam limitados aos projetos do tenant autorizado. A simulação recebe apenas arquivo local, sem consultas ao banco e sem envio de dados.

## Benchmark

Microbenchmark local em PHP 8.3.1 com cinco repetições por tamanho. Cada entrada valia 0.0049. A mediana compara a consolidação legada em centavos por linha com o método novo, que calcula a soma exata e a soma das linhas exibidas na mesma passagem. A medição exclui a alocação das entradas e consultas ao banco.

| Registros | Legado | Decimal e diagnóstico | Total legado | Total decimal |
|---:|---:|---:|---:|---:|
| 1.000 | 0,43 ms | 4,44 ms | 0,00 | 4,90 |
| 10.000 | 2,43 ms | 66,86 ms | 0,00 | 49,00 |
| 100.000 | 24,69 ms | 1.022,85 ms | 0,00 | 490,00 |

O cálculo decimal acrescentou 1,6 KB de pico de memória incremental na amostra depois de carregar as entradas. A consulta do relatório analítico continua agregando no banco, e o PHP processa até 2.000 linhas consolidadas. O microbenchmark não mede tempo de SQL, renderização, latência de produção ou escrita concorrente.

## Verificação

| Cenário do relatório | Resultado local | Evidência |
|---|---|---|
| A–K: aritmética, resíduos, arredondamento simples/duplo, frações, saldos, taxas e divisão | PASSED | Testes de precisão e atualização da entrega |
| L: resíduo no rateio de 100,00 por três | PASSED | Resíduo de 0,01 verificado. Distribuição automática do centavo ficou fora dos fluxos integrados |
| M: horas decimais e cálculo da ordem de serviço | PASSED | Fórmulas de serviço e valores esperados em centavos |
| N–O: preços por distribuição e unidades incompatíveis | PASSED | Casos existentes de faturamento e do relatório analítico |
| P: alto volume | PASSED | Microbenchmark com até 100 mil entradas |
| Q: normalização localizada e entradas inválidas | PASSED | Testes de decimal canônico, pt_BR e en_US |
| R: serialização decimal em JSON | PASSED | Ida e volta do valor em string |
| R: persistência e transporte em todos os sistemas | NOT_EXECUTED | Matriz ponta a ponta com MySQL, exportação e frontend pendente |
| S–U: arredondamento de negativos, hierarquia e invariância de ordem | PASSED | Testes unitários, consolidação analítica e testes de propriedades com semente fixa |
| V: escopo de tenant em cobrança e apresentação | PASSED | Testes em SQLite, incluindo projetos e vínculos de organizações distintas |
| W: idempotência nos fluxos financeiros testados em SQLite | PASSED | Testes direcionados de pagamento, comprovantes e pré-distribuição |
| W: transações simultâneas em MySQL/InnoDB | PASSED | Suítes de concorrência financeira, autorização, pré-distribuição e serviços em instância descartável |
| X: histórico congelado e diferença entre referência e liquidado | PASSED | Verificação de identidades documentais e conciliação sem escrita |
| Demonstrativo CONAB, incluindo 37 acumulados | PASSED | Fixture privada executada e métricas registradas neste relatório |
| Homologação da política externa | BLOCKED | Requer demonstrativos independentes e evidência sobre os dados originais |

A linha de base direcionada anterior às alterações concluiu 98 testes com 671 asserções. Após a implementação e a correção da compatibilidade do comprovante com calculadores legados, a seleção direcionada executou 157 testes com 2.059 asserções. 156 passaram e um teste de concorrência MySQL foi omitido em SQLite.

A suíte final registrou 846 casos e 6.060 asserções. Foram 711 aprovados, 51 falhas de asserção, 4 erros e 80 omitidos por exigirem MySQL. Os 55 casos com falha ou erro também apresentaram problemas em recortes executados numa cópia da versão anterior. Os quatro erros finais reproduziram os mesmos problemas de origem, incluindo tabelas ou colunas ausentes nos testes e um faturamento fora do estado de correção editável. Como a cópia usou configuração local isolada, a coincidência dos casos não implica que toda falha de asserção teve a mesma causa. Os relatórios locais por caso estão nos arquivos `precision-final-suite.xml` e `precision-final-targeted.xml` sob `storage/app/private`.

Em uma instância descartável do MySQL 8.0.31, passaram os 13 testes direcionados do motor decimal e dos fluxos de devolução, cobrança por projeto e relatório analítico, com 1.021 asserções. O relatório por caso está em `storage/app/private/precision-production-flows-mysql.xml`.

Na mesma instância, em um schema separado, passaram os 80 casos das suítes MySQL de concorrência financeira, autorizações, pré-distribuição e serviços, com 574 asserções. O servidor de teste foi encerrado e os schemas descartados. O relatório por caso está em `storage/app/private/precision-production-mysql.xml`.

## Migração, reversão e ativação

- A atualização usa a versão de Brick Math já presente no lockfile. A instalação padrão do Composer atende os requisitos atuais.
- Repita no ambiente de homologação as verificações de MySQL executadas localmente, incluindo concorrência e valores próximos aos limites de quantidade, preço e saldo. Faça o inventário de máximos, mínimos, nulos, overflow, índices e casts antes de preparar qualquer expansão do schema.
- Gere o relatório analítico em homologação e compare o total novo com `sum_of_rounded_lines`, que representa a soma legada das linhas. Compare também um lote de novos rascunhos de associados e cobranças nos dois releases antes de habilitar a revisão em produção. Esse procedimento usa a infraestrutura atual e uma comparação somente de leitura no relatório. Uma flag por tenant para caminhos de escrita ainda exigiria implementação e homologação.
- Reverta o deploy ao release anterior se necessário. Como não existe alteração de schema, basta uma reversão de código/dependências. Documentos emitidos durante o rollout devem conservar os valores que foram congelados. Divergências que demandem correção seguem o fluxo autorizado de cancelamento e reemissão.
- Homologue qualquer política externa com demonstrativos independentes e, quando possível, registros originais de distribuição. O comando experimental pode comparar novas versões com a mesma referência e com amostras privadas adicionais.
- Próximas verificações pedidas pelo relatório incluem pipeline completo MySQL → API → exportação → PDF, operação concorrente em MySQL, revisão do contrato numérico dos módulos legados, validação de limites por comprador, diagnóstico web de referências externas e benchmark de SQL do relatório em volume real.
