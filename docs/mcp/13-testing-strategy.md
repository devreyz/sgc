# Estratégia de testes

| Camada | Casos de aceitação |
|---|---|
| Unitários | Schemas fechados, decimais e unidades, datas, filtros, normalização e hash determinísticos, DTO sem atributos proibidos, escolhas de catálogo e erros estáveis. |
| OAuth | Discovery, cliente e redirect registrado, PKCE ausente ou incorreto, código repetido, sessão de consentimento, resource/audience corretos, expiração, refresh rotativo, revogação e token de outro ambiente. |
| Multi-tenant | Ator membro em uma ou duas organizações, consentimento parcial, membro desativado, tenant inativo, role revogada, permissão ausente, referência ou cursor cruzado e cache isolado. |
| Operações em lote | Linha inválida por saldo ou preço, reversão total, saldo exatamente igual, divisão entre destinos, chave repetida, payload divergente, perda de resposta, aprovação expirada, alteração concorrente, permissão retirada antes da confirmação. |
| Privacidade | Semântica equivalente para registro inexistente ou proibido, PII em texto de origem, logs, sessão, exportações, filtros inválidos, metadados, links e erro interno. |
| MySQL/InnoDB | Conexões independentes em banco descartável. Duas gravações na mesma entrega, distribuição versus redução de recepção, duas confirmações do mesmo lote, revogação concorrente e recuperação depois de commit parcial de efeitos externos. |
| Compatibilidade real | Inspector e cliente piloto com OAuth. Depois os demais clientes. Exercitar leitura, escrita, lote, reapresentação de confirmação e comportamento sob 429. |
| Operação e carga | Medir latência, número de queries, P95, tamanho de respostas, falhas e quotas. Garantir jobs e downloads isolados. Usar tráfego sintético gradual em ambiente próprio. |

Aproveitar [DeliveryOperationalReportTest](../../tests/Feature/DeliveryOperationalReportTest.php), [PreDistributionFoundationTest](../../tests/Feature/PreDistributionFoundationTest.php), [BillingDistributionIsolationTest](../../tests/Feature/BillingDistributionIsolationTest.php), [ServiceRoleBoundaryTest](../../tests/Feature/ServiceRoleBoundaryTest.php) e os grupos MySQL existentes. SQLite em memória cobre regras e contratos. Concorrência real exige InnoDB.

Critérios de liberação: nenhum vazamento sob os casos negativos, uma única gravação por operação autorizada, valores equivalentes aos do portal, confirmação exata e revogação imediata. Acionar piloto somente depois do teste em HTTPS e com o cliente escolhido.
