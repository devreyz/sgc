# Mensalidades e contribuições associativas

## Modelagem e operação

O módulo é opcional por organização e começa desativado. Ativar o recurso não vincula
membros automaticamente. A gestão fica em “Contribuições da organização” no Hub e em
“Contribuições” na ficha administrativa do associado.

Um plano define nome, valor por parcela em reais, periodicidade em meses e quantidade
opcional de parcelas. A associação de um membro ao plano define o primeiro vencimento
e uma data final opcional. O primeiro limite atingido encerra a geração.

Exemplos:

| Uso | Periodicidade | Parcelas | Efeito |
| --- | --- | --- | --- |
| Mensalidade de associação | Mensal | Em branco | Continua enquanto a adesão estiver ativa |
| Contribuição temporária de cooperativa | Mensal | 12 | Gera exatamente doze parcelas |
| Taxa anual associativa | Anual | Em branco | Gera uma parcela por ano |
| Contribuição única | Mensal | 1 | Gera uma cobrança |

O valor informado é o valor de cada parcela. Por exemplo, doze parcelas de R$ 30,00
representam R$ 360,00. Esta modelagem trata contribuições administrativas. Não presume
integralização contábil de capital social ou regras estatutárias de resgate de quotas.

Planos são imutáveis quanto a valor e periodicidade. Alterações futuras usam outro plano
e novas adesões, com encerramento das anteriores. Encerrar plano ou adesão impede novas
parcelas e preserva cobranças existentes. Desativar o módulo impede novos planos,
adesões e geração, mas permite consultar e liquidar pendências anteriores.

## Vencimentos e emissão

O vencimento parte sempre da data original. Dia 31 usa o último dia de fevereiro e volta
ao dia 31 em março. Os valores de cobrança são armazenados em centavos inteiros e o
valor do plano é copiado para cada cobrança.

Ao vincular um membro, são geradas as cobranças até o fim do mês corrente. O comando
`contributions:generate` repete a geração diariamente às 01h10 de São Paulo através do
scheduler existente. O painel também permite escolher uma data limite de emissão.
A instalação precisa manter o cron Laravel que já atende as outras tarefas do sistema.

Locks por adesão/plano e unicidade por adesão + sequência evitam duplicidade. A geração
respeita a quantidade de parcelas, a data final e os encerramentos. Os históricos de
anos anteriores podem ser emitidos escolhendo o primeiro vencimento correspondente.

## Recebimentos e estornos

O pagamento, inclusive parcial, gera um `FinancialReceipt` através do serviço financeiro
existente. A emissão do recibo produz a entrada no caixa uma única vez. A relação com
a contribuição e o recibo é gravada na mesma transação. A chave da operação permite
repetir a requisição sem duplicar recebimentos.

O saldo deriva dos recibos emitidos. O estorno usa `FinancialReceiptService::cancel` e
reabre o saldo da contribuição. Não existe uma segunda movimentação financeira própria
do módulo. Recibos podem ser abertos pelo fluxo existente de impressão.

Cobranças sem recebimentos confirmados podem ser dispensadas mediante motivo. Uma
cobrança parcialmente paga precisa ter seus recebimentos estornados antes da dispensa.
As operações gerenciais são registradas na auditoria de segurança existente.

## Autorização e consulta do membro

Gerir exige `manage_associative_contributions` e vínculo ativo com a organização.
A migration concede a permissão aos papéis existentes admin, tesoureiro e financeiro.
Registrar e estornar pagamentos exige adicionalmente as permissões financeiras
existentes, verificadas pelo serviço de recibos.

O membro consulta apenas as cobranças vinculadas ao próprio associado. O portal normal
possui um acesso pelo extrato. A sessão de carteirinha tem a seção Contribuições em sua
interface de consulta. A seção aparece quando o recurso está ativo ou há histórico.
Todas as referências de plano, adesão, cobrança e conta são resolvidas na organização
ativa. O membro não recebe ações gerenciais.

## Arquivos e instalação

- Migrations `2026_12_05_000002_create_associative_contributions.php` e
  `2026_12_05_000003_register_contribution_permission.php`.
- Modelos `ContributionSetting`, `ContributionPlan`, `ContributionEnrollment`,
  `ContributionCharge` e `ContributionPayment`.
- Serviço `AssociativeContributions`, controlador `ContributionController`, rotas
  `routes/contributions.php` e comando `GenerateAssociativeContributions`.
- Views em `contributions`, `associate/contributions` e componente `contributions/charges`.
- Integração no Hub, navegação financeira, ficha Filament, extrato e portal da carteirinha.

As migrations são incrementais. Não reclassificam lançamentos anteriores nem importam
mensalidades presumidas. Não foram executadas no banco real durante a implementação.

## Validação

A suíte de recibos financeiros passou com 11 testes e 85 assertions, incluindo geração
idempotente, vencimentos no dia 31, limite de parcelas e data final, encerramento,
pagamento parcial, rejeição de pagamento acima do saldo, estorno e dispensa. Também
foram verificadas as permissões gerenciais, consultas próprias e bloqueio entre tenants.
Depois das integrações finais, uma execução direcionada de contribuições e acesso
por carteirinha passou com 6 testes e 73 assertions. O build Vite de produção foi concluído.
