# Sinorb · Fluxo Rápido

## 1. Diagnóstico e componentes

A triagem estática em fluxo-rapido.csv cobre 351 arquivos da base anterior, inclusive fragmentos, PDFs e views antigas. Apenas 17 receberam intervenção direta nesta rodada, além de dois novos componentes. Fora desses fluxos, as dificuldades são hipóteses para inspeção. A prioridade e a frequência são estimativas por módulo. Não há telemetria de uso nem medição de tempo.

Foram revistos os caminhos das rotas web, os controladores dos portais de finanças, serviços e entregas, o cadastro de módulos financeiros, a política de entrega, o serviço de comandos e os controles de interface. O portal do prestador usa services-orders e services-show. A view antiga provider/works aponta para uma rota inexistente. Nenhuma rota foi criada para reativá-la.

Os componentes Blade quick-period e quick-filter usam os controles do Campo. O primeiro preenche datas, o segundo filtra itens já carregados. O script quick-flow.js também identifica colunas em telas pequenas e compara preços digitados. As tabelas que já possuem cartões próprios mantêm esse fluxo. A busca em selects financeiros reutiliza campo-controls.js.

## 2. Fluxos prioritários

| Tarefa | Antes | Mudança e limite |
| --- | --- | --- |
| Encontrar entrega | Pesquisa literal | Palavras em qualquer ordem para projeto, associado e produto. O histórico do projeto e do associado ordena até três combinações de nome e unidade, sem selecionar automaticamente. |
| Distribuir saldo | Digitar a quantidade da linha | Um botão desconta o que já foi distribuído e digitado nos demais destinos. O operador ainda confere e salva. O servidor mantém a decisão final. |
| Consultar período | Preencher duas datas | Um atalho para hoje, sete dias inclusivos ou mês até hoje. Vale para histórico, entregas por projeto, processos, relatório analítico e módulos financeiros compatíveis. A data de referência é a do carregamento em São Paulo. |
| Consultar finanças | Percorrer páginas após a busca textual | Período, situação e tipo, conforme o módulo, são aplicados antes da paginação. A busca permite números de recibo e de ordem quando as colunas existem. A interface cancela consultas obsoletas e oferece nova tentativa só para leitura. |
| Atender uma ordem | Cruzar datas e situação na lista | Um toque em Hoje, combinável com situação e palavras. Campos de data e hora oferecem o relógio do aparelho mediante toque explícito. Conferir o horário antes de enviar. |
| Revisar preço | Memorizar o valor substituído | Diferença em reais durante a digitação, com até quatro casas. O resultado é informativo e não muda o cálculo do servidor. A aprovação exibe média e mediana ao lado do valor adotado. |

## 3. Portais complementares

Busca local nas contribuições do membro, limpeza de filtros de carteirinhas e secretaria, filtros de associado e destinatário no relatório analítico. Limpar a secretaria substitui até três alterações individuais por uma ação. As buscas locais não percorrem outras páginas. Os registros, comprovantes, exportadores e permissões permanecem nos fluxos existentes.

## 4. Verificação e próximos passos

A seleção final executou 240 casos PHP, com 239 aprovados e 3.373 asserções. O caso da referência privada da CONAB foi omitido por falta do arquivo. Os 59 testes JavaScript passaram. A suíte PHP completa permanece pendente.

- Prévia financeira com respostas fictícias no navegador em 375 px escuro e 1080 px claro. Conferidos a busca, a limpeza, os campos de período, o cabeçalho e a ausência de valores. Não foi feita movimentação financeira real.
- Testes de filtragem financeira com SQLite em memória, inclusive separação de organizações, restrição de edição e rejeição de filtros inválidos. Testes de frontend para datas, busca sem acentos e diferenças decimais.
- A compilação Blade verifica sintaxe. Não substitui a execução de todos os perfis. Falta homologar Android físico, PWA desconectado, TalkBack e fluxos completos com perfis distintos.
- Priorizar os testes de entrega com substituição, múltiplos destinos e perda de conexão. Continua pendente a revisão individual dos fluxos de conciliação, tesouraria, administração e PAA/PNAE.
- Nenhuma migration, alteração de autorização ou gravação automática foi adicionada. A proteção contra duplo toque nos formulários de preços não substitui a idempotência no servidor.

## Registro por lista e consulta financeira

- No registrador, escolha produtor, data e produto, informe a quantidade e use “Adicionar à lista de produtos”. Confira até 20 produtos diferentes para o mesmo produtor e data. Observações e substituições continuam no registro individual.
- A lista usa sessionStorage na mesma aba, sessão, organização e projeto. Selecione novamente o produtor após recarregar. Rascunhos não enviados expiram após 12 horas de inatividade. O envio pendente conserva o identificador para nova tentativa manual enquanto a aba e a sessão forem mantidas. A operação depende da tabela dot_operations existente. Não há sincronização offline automática.
- O financeiro consulta o registro ao abrir os detalhes com a mesma autorização da página completa. A lista mantém filtros e paginação. Testes com SQLite cobrem isolamento e resposta sem cache. Falta validar os dois fluxos em dispositivo físico.
