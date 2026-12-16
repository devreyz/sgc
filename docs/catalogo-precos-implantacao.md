# Catálogo e pesquisa de preços

A implantação desta fundação mantém os IDs dos produtos, clientes, tabelas e itens. As migrations criam um vínculo opcional para o catálogo compartilhado, registram as unidades já usadas e criam a estrutura de pesquisa. Produtos anteriores permanecem utilizáveis e só recebem vínculo global quando a identidade é confirmada. Não há atualização de entregas, distribuições, comprovantes ou lançamentos existentes.

A referência a uma pesquisa é registrada quando ela gera uma tabela. A pesquisa aprovada guarda os preços adotados e a metodologia, mesmo após a edição dos preços operacionais. A tabela gerada começa inativa. A classificação global possui esquema, fonte e vigência, sem inferir tributos ou classificar produtos antigos automaticamente.

## Solicitações de catálogo e PDV

A permissão de criar produtos permite solicitar inclusão no catálogo. A revisão global exige `super_admin`. As aprovações não vinculam os produtos antigos. Revise os vínculos na própria organização.

A migration de 16 de dezembro amplia a coluna `pdv_sale_items.unit_price` para `decimal(14,4)` e cria `global_product_requests`. Verifique o tempo de alteração da tabela no ensaio de migração. O rollback preserva a precisão ampliada e remove o histórico de solicitações.

## Publicação

1. Execute `php artisan catalog:audit` antes da publicação, guarde as contagens e investigue qualquer vínculo inválido.
2. Restaure um backup recente da produção em homologação. Use a mesma versão do banco, execute `php artisan migrate --pretend` para inspecionar o SQL e, em seguida, as migrations efetivas na cópia.
3. Rode `php artisan catalog:audit` na cópia migrada. Compare os totais de produtos, tabelas e itens com os valores anteriores. Confira registros históricos conhecidos e teste o cadastro de um produto, a aprovação de uma pesquisa, a exportação e a abertura de distribuições de cada organização representativa.
4. Na publicação, pause gravações e workers, faça um backup restaurável, aplique as migrations antes de liberar o código novo, gere os caches aplicáveis e execute a auditoria novamente antes de reabrir os fluxos.
5. Caso a publicação falhe, preserve o banco para diagnóstico. Reverter o código é preferível a executar `migrate:rollback` depois de registrar pesquisas ou vínculos globais, pois o rollback remove essas estruturas e seus dados.

Para clientes e PDV, revise em homologação as tabelas com datas de vigência antigas. Esses fluxos começam a respeitar as datas cadastradas quando escolhem um preço atual.
