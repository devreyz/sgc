# Hostinger, desempenho e escalabilidade

O usuário relata 429. A causa no domínio específico permanece sem confirmação. A Hostinger documenta rate limiting em sua infraestrutura para certos intervalos de rede e diferencia CDN, tráfego e limites de recursos. Confirmar plano, PHP e extensões, PHP workers, cron, memória, tempo máximo, proxy e disponibilidade do endpoint a partir dos clientes reais. [Diagnóstico 429](https://www.hostinger.com/support/how-to-troubleshoot-http-error-429-at-hostinger/) · [Limites](https://www.hostinger.com/support/6976044-parameters-and-limits-of-hosting-plans-in-hostinger/) · [Configuração PHP](https://www.hostinger.com/support/1583467-how-to-check-the-php-information-of-your-website-in-hostinger/)

| Prática | Piloto |
|---|---|
| Transporte | Usar HTTPS no Laravel com respostas JSON curtas, sem workers permanentes nem streaming de longa duração como prerequisito. Confirmar semântica MCP no proxy. |
| Chamadas | Carregar contexto e esquema uma vez por versão, fazer consultas agrupadas e usar lotes. Evitar polling agressivo. |
| Cache | Cachear catálogos autorizados com revisão e tenant. Metadados públicos e schemas estáveis podem ser cacheados. Tokens, autorização atual e respostas privadas exigem controle próprio. |
| Rate limiting | Limites por rota de OAuth e por ferramenta, ator, cliente e tenant. Quando controlado pelo SGC, enviar `Retry-After` e identificador de requisição. O cliente espera esse prazo e usa backoff com jitter, preservando a chave original. |
| Exportação | Para o piloto, resumos síncronos com índices e intervalo limitado. Enfileirar PDFs pesados depois, com jobs idempotentes e revalidação de acesso. |
| Observabilidade | P50/P95 por ferramenta, 429 por camada, tempo em banco, taxa de erro, bytes, rejeições, fila e idade dos jobs. Registrar origem em nível agregado e sem extrair credenciais ou dados de usuário. |

Para diagnosticar 429, comparar horário, rota, operação, headers da resposta e correlação nos logs do Laravel e no painel de hospedagem. Um 429 sem passagem pelo Laravel indica investigar camadas anteriores. Ausência de log sozinho não prova qual camada aplicou o limite. Reproduzir com teste controlado em homologação, respeitar a proteção e consultar suporte com horários e IDs. Não mudar a origem para contornar a limitação.

### Evolução comercial

Quando o piloto medir saturação persistente ou necessidade operacional, avaliar VPS ou gateway MCP independente, Redis para rate limiting e cache, e filas com partições lógicas, quotas e prioridade por tenant. Definir SLO a partir da medição. O gateway continua submetido ao contrato de negócio do Laravel. Registrar consumo por plano sem misturar controle comercial e autorização. [Rate limits externos](https://www.hostinger.com/support/429-errors-on-automated-integrations-and-link-previews/) · [Filas existentes](../../config/queue.php) · [Agendamento](../../routes/console.php)
