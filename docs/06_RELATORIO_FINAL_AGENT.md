# SGC — Fechamento de produtos, preços e Campo Icons

**Data:** 16/12/2026 · **Ambiente:** Windows, PHP 8.3.1, MySQL 8.0.31 local.  
**Repositório** [devreyz/sgc, main, da376f9](https://github.com/devreyz/sgc/commit/da376f9bc3b2b591174a51de617efa2fa497fed4)
**Publicado no GitHub em 16/12/2026**. A integração preservou os 21 commits entre a base original `3b7301e` e `d096927`. A árvore publicada confere com a árvore testada. O servidor de produção não foi acessado. A pasta .git do checkout original estava em modo de leitura. Os arquivos do projeto estão atualizados, mas o índice e a referência da main nesse checkout continuam na base original. O relatório foi mantido apenas localmente.

## 1. Auditoria e arquitetura

- O catálogo compartilhado, as unidades cadastradas, a estrutura de pesquisa e os formulários já estavam parcialmente implementados no workspace. O banco não tinha recebido as migrations correspondentes.
- O cliente, o PDV e os cálculos de projeto usavam consultas de preços diferentes. As consultas operacionais modificadas agora passam pelo `PricingService`, incluindo seleção explícita para PDV. A ordem é contrato, projeto, cliente, padrão geral da organização. O padrão do PDV permanece independente.
- Uma referência explícita inválida, expirada, de outra organização, sem item ou com unidade incompatível não autoriza usar outra tabela silenciosamente.
- Publicação cria uma versão imutável. As quatro tabelas ativas anteriores são consideradas publicadas. Cópias independentes são rascunhos; revisões substituem a referência vigente de clientes, projetos e padrões sem modificar os itens históricos. A revisão de uma tabela fixada em contrato não pode substituir automaticamente esse contrato.
- A correção de distribuição exige autorização do projeto e da produção, prévia com fingerprint e motivo. Registros faturados, pagos ou vinculados a comprovantes ficam protegidos. Não houve correção automática de operações existentes.
- O snapshot da unidade foi preenchido com a unidade já cadastrada; nenhuma conversão implícita é feita. O resolvedor recusa divergências.
- O PDV mantém três casas na quantidade e quatro no preço unitário. Calcula com decimais exatos e arredonda em centavos pelo critério HALF_UP. O total de cada linha é a diferença entre dois subtotais acumulados arredondados. A soma das linhas confere com a venda mesmo quando há frações de centavo. O preço é resolvido no servidor. O painel desconta os recebimentos posteriores e a baixa de fiado verifica o saldo sob bloqueio.

## 2. Campo Icons

- Versão real 1.1.0: 600 SVGs individuais, 19 categorias, incluindo polpas e congelados. Todos os arquivos SVG foram inspecionados quanto a presença, identificador, XML, referências externas e conteúdo executável. O ZIP original contém também 600 PNGs; eles não foram colocados no app, conforme preferência por SVG.
- Caminho: `public/assets/campo-icons/1.1.0/svg/`; manifest original em `catalogo.json`.
- Campos opcionais `global_products.icon_key` e `products.icon_key`. O override local prevalece; depois o global; por fim `produto`. O ícone não é identificador comercial, fiscal ou de preço.
- Componente Blade reutilizável com tamanho fixo e carregamento lazy. Seletor por nome, ID, aliases e categoria, carregamento do manifest sob demanda e paginação de resultados. Usado na gestão de produtos, catálogo, tabelas de preço, detalhes e PDV; Filament inclui seleção e miniaturas de produto.
- O catálogo inicial aprovado inclui 599 referências em 19 categorias. O SVG genérico `produto` ficou reservado para a exibição de produtos sem desenho específico. A primeira execução de `php artisan db:seed --class=GlobalProductCatalogSeeder` inseriu 599 registros e a segunda inseriu zero. A carga usa códigos próprios e preserva edições existentes. Não inclui preços, unidades, aliases ou classificações fiscais. Os vínculos locais continuam sujeitos a revisão. O comando `php artisan catalog:icons` fornece sugestões de ícones.
- O mesmo SVG aparece na pesquisa de preços, nos limites de projeto e cotas de associados, no registro de entrega, na listagem de entregas por projeto, na pré-distribuição e na busca, carrinho, histórico e painel do PDV. A geração dos PDFs dispensa os ícones. Não foram feitos 600 pedidos HTTP individuais nem medição de desempenho em WebView.

## 3. Funcionalidades

- Portal de produtos: detalhe, preços e projetos, cadastro, vínculo/desvínculo global explícito, seletor de ícone.
- Tabelas: cópia, revisão, publicação, padrão, comparação e reajuste percentual com prévia. Importação CSV assistida com limite de 500 linhas, correspondência exata de nome/unidade, validação de ambiguidade e token de confirmação.
- Exportação de tabelas em CSV/Excel/PDF, preservando PDF personalizável sem alterar os preços persistidos. Pesquisa de preços com exportação CSV, PDF e Excel das cotações, fontes, datas, valores adotados e justificativa.
- Filament: gestão de itens compatível com rascunhos e publicações, copiar/revisar/publicar e utilizar produto com ícone.
- Em **Produtos e preços → Catálogo do SGC**, quem pode criar produtos pode solicitar uma inclusão e acompanhar as decisões da própria organização. O perfil `super_admin` tem fila de revisão entre organizações, seleciona o ícone e pode aprovar ou recusar com motivo. A aprovação aproveita um produto ativo do mesmo nome ou cria a referência. Um pedido decidido não pode ser processado de novo. Os produtos locais precisam de vinculação explícita.

## 4. Migração de dados

Backup privado criado localmente antes de aplicar qualquer migration. Verificação da restauração: 162 tabelas e 12.761 linhas. SHA-256 do arquivo de backup: `40617adddd8fd636e9956e538cf6a8880f3a940d2d48044dc0508133e2abe861`.

O primeiro ensaio na cópia revelou que o motor padrão MySQL do ambiente era MyISAM e uma migration pré-existente dependia de FK. Configurado InnoDB para novas tabelas na conexão Laravel, sem conversão global das tabelas anteriores. Uma nova cópia do backup foi restaurada e as 25 migrations pendentes executadas com sucesso. Após comparação, a mesma sequência foi aplicada ao banco local `sgc`, autorizado como cópia de testes. Nenhum banco remoto foi acessado.

Migrations relacionadas ao módulo, na ordem:

1. `2026_12_08_000001_add_shared_product_catalog.php` (já presente no trabalho local).
2. `2026_12_08_000002_create_price_researches.php` (já presente no trabalho local).
3. `2026_12_16_000001_add_campo_product_icons.php`.
4. `2026_12_16_000002_add_operational_price_contexts.php`.
5. `2026_12_16_000003_add_catalog_requests_and_pdv_precision.php`.

A última migration foi aplicada em uma segunda etapa, primeiro no ensaio restaurado e depois em `sgc`. A conferência confirmou `decimal(14,4)` no preço unitário do PDV. O conjunto das contagens, totais e hashes listados abaixo permaneceu igual ao da etapa anterior. A reversão não reduz a precisão das vendas já gravadas.

| Registro | Antes | Depois |
|---|---:|---:|
| Produtos | 71 | 71 |
| Referências globais após a carga | 0 | 599 |
| Tabelas de preços | 4 | 4 |
| Itens de preço | 143 | 143 |
| Entregas e distribuições | 1.517 | 1.517 |
| Comprovantes de associados | 77 | 77 |
| Comprovantes de clientes | 18 | 18 |
| Vendas PDV | 2 | 2 |
| Itens PDV | 2 | 2 |
| Organizações | 1 | 1 |

Sete unidades registradas; quatro tabelas publicadas; 69 produtos ativos sem vínculo global. Nenhum registro pessoal exibido. Contagens, totais financeiros agregados por organização e hashes dos registros históricos de produtos, itens de preço e entregas foram iguais antes/depois na cópia e no banco de teste. A auditoria posterior não encontrou itens órfãos, vínculos de tabelas inválidos, divergências de unidade, padrões PDV duplicados ou ícones inválidos. Os artefatos com dados de teste permanecem locais e privados.

## 5. Verificações de 16 de dezembro de 2026

| Verificação | Resultado |
|---|---|
| MySQL local e ensaio restaurado | 25 migrations iniciais e mais uma para pedidos de catálogo e precisão do PDV |
| Resolvedor MySQL | 138 preços comparados com o resolvedor individual. Publicação testada com operação sintética revertida |
| Compilação e sintaxe | Vite e cache Blade concluídos. 69 arquivos PHP verificados, JavaScript do seletor e da pré-distribuição válidos e `git diff --check` sem erros |
| Navegador | Produtos, catálogo, solicitação e revisão em larguras de celular, tablet e desktop. Diálogos e busca de ícones exercitados com registros fictícios. A seleção de polpa de manga atualizou a imagem. Sem transbordamento horizontal nas medições finais |
| PHPUnit geral em SQLite | 892 testes descobertos, 811 passaram, 81 ignorados, 8.077 asserções, zero falhas e zero erros |
| Concorrência em MySQL | Os 80 casos exclusivos de MySQL passaram com 582 asserções no banco descartável. Incluem autorização de cobrança, financeiro, serviços e pré-distribuições |
| Reexecução dirigida | 105 testes e 1.293 asserções passaram após o ajuste final do painel do PDV. Esses testes já fazem parte dos 892 |
| Conferência do PDV | Venda de R$ 6,85 com R$ 4,00 em Pix e R$ 3,00 em dinheiro. O painel contabiliza R$ 2,85 em dinheiro e exclui R$ 0,15 de troco. O total por método conferiu com os valores recebidos na cópia MySQL |
| Exportações de pesquisa | PDF gerado e arquivo XLSX reaberto. Células numéricas com quatro casas, fonte iniciada por sinal de igualdade mantida em texto e acesso entre organizações bloqueado |
| JavaScript do PDV | Simulação do cálculo de quantidades fracionárias, desconto, pagamentos fracionados e centavos no Node |

Corrigimos o escopo do projeto nos relatórios analíticos, a leitura de registros históricos no dossiê e a apresentação de quantidades nos PDFs. Atualizamos os esquemas de teste para refletir vigência, vínculos e tabela padrão. Os testes de autorização, navegação, limites de requisições e documentos passaram a verificar as rotas e telas vigentes. O teste de paginação conserva a exigência de cinco páginas com um nome fictício mais longo.

O teste de exportação usa o gerador real de planilha e substitui o envio HTTP do arquivo. O ambiente Windows restringiu a leitura do caminho de download pelo Symfony. PHPUnit e Artisan usaram um auxiliar local para as verificações de leitura e escrita. Nenhuma mudança de permissão do ambiente foi incorporada à aplicação.

O cruzamento dos relatórios JUnit por classe e método confirmou **891 dos 892 testes aprovados**. A única exceção é a comparação financeira que depende da referência privada `SGC_CONAB_PRECISION_REFERENCE`, ausente no ambiente. A rodada final incluiu os três testes de reabertura de faturamento vindos do GitHub. Os cenários MySQL tinham sido executados na etapa anterior. Após a integração, a conferência de 138 preços no MySQL passou novamente.

A validação de interface usou Blade, estilos Campo e scripts de diálogo e de seleção de ícones em prévias locais com dados simulados. Corrigimos a quebra dos botões em telas pequenas, o alinhamento dos formulários e o contraste dos botões lime no tema escuro. O navegador de prévia bloqueava o envio de formulários. A validação de decisões e autorização ocorreu nos testes do servidor. Não havia aparelho Android ou emulador ativo disponível no ADB.

## 6. Antes da publicação

- Confira a revisão da aplicação no servidor e as migrations pendentes antes de liberar o acesso.
- Validar com contas de teste o ciclo de solicitar, aprovar, vincular, publicar e vender. Conferir navegação por toque e teclado, download HTTP do Excel e PDF e a WebView Android.
- Para conferir a referência histórica da CONAB, disponibilizar o arquivo privado apenas no ambiente de testes.
- Restaurar o backup em homologação, revisar o SQL, pausar escritas e workers na janela de atualização, aplicar migrations e comparar a auditoria antes de reabrir. Preservar dados novos em caso de reversão.
- Para o banco novo de 2027, carregar o catálogo com `php artisan db:seed --class=GlobalProductCatalogSeeder`. A instalação nova é separada da base de testes. Nenhuma base existente foi zerada.

Nenhum deploy foi realizado. Este relatório registra a validação local e os limites do que foi exercitado.
