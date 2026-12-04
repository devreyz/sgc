# Precisão decimal e conciliação financeira no SGC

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
