# Cenários de uso

| Rotina | Passos no cliente | Controle no SGC |
|---|---|---|
| Caderno de distribuição | Ocultar identificadores particulares, fotografar lista, associar “Escola Cedro” e produtos a referências do catálogo, perguntar sobre rasuras, validar um lote. | Conferir se a recepção já está aprovada, o cliente pode receber, a unidade bate e há saldo. Se falta origem oficial, usar pré-distribuição autorizada. |
| Recepção por voz | Ditar “Lia, vinte quilos de banana, hoje” e repetir para outros produtos. Mostrar texto transcrito e corrigir o que estiver ambíguo. | Validar data, produtor, projeto, unidade e limites. A confirmação cria recepções pendentes de conferência. |
| Planilha de PAA/PNAE | Consultar contexto, importar as linhas necessárias pelo cliente e separar semana e período de consumo. | Comparar com a execução e regras vigentes. Publicar apenas totais e pendências relevantes. |
| Consulta de comprovantes | Pedir o total distribuído, quais documentos estão emitidos e quais pendências estão abertas. | Separar produtor, cliente, conferência e documento fiscal. Abrir originais no SGC autenticado. |
| Serviços | Consultar agenda, preparar novas OS e revisar quantidade, tarifa e evidência no contexto. | Filtrar prestador e autorização, usar versão do catálogo, seguir aprovação e registro financeiro existentes. Fase 2. |
| Financeiro | Pedir valores a receber, pagamentos ao prestador ou saldo em aberto até uma data. | Explicitar competência de execução, data de corte, caixa e saldo negociado atual. Consultas com escopo próprio. Fase 2. |
| Múltiplas associações | Pedir as disponíveis e escolher uma para o próximo lote. | Cada chamada leva `tenant_ref`. Um lote não muda de organização quando o usuário alterna o contexto no chat. |
| Divergências e gerência | Perguntar o que ainda falta distribuir, conferir ou emitir em uma semana. | Devolver totais e referências de pendências com acesso direto ao registro autorizado. As correções seguem os fluxos de domínio. |

Dados fictícios. A entrada multimodal acontece no cliente. Uma transcrição de voz ou extração de texto é uma proposta a revisar. Relatórios são calculados pelo SGC.
