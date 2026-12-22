<?php

namespace App\Mcp;

use App\Mcp\Security\McpSanitizer;
use App\Mcp\Tools\AccountingTools;
use App\Mcp\Tools\BatchCommitTools;
use App\Mcp\Tools\ConferenceTools;
use App\Mcp\Tools\ContextTools;
use App\Mcp\Tools\DeliveryTools;
use App\Mcp\Tools\DistributionTools;
use App\Mcp\Tools\McpToolProvider;
use App\Mcp\Tools\ProjectTools;
use App\Mcp\Tools\ReportTools;
use App\Mcp\Tools\ServiceTools;
use App\Mcp\Tools\UndoTools;
use App\Mcp\Tools\VerificationTools;
use App\Services\SecurityAuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class McpServer
{
    /** @var list<McpToolProvider> */
    private array $providers;

    private StagedOperationService $staging;

    private McpArtifactService $artifacts;

    private McpFileUploadService $uploads;

    public function __construct(
        private readonly SecurityAuditService $audit,
        ?McpArtifactService $artifacts = null,
        ?McpFileUploadService $uploads = null,
    ) {
        $this->staging = new StagedOperationService($audit);
        $this->artifacts = $artifacts ?? app(McpArtifactService::class);
        $this->uploads = $uploads ?? app(McpFileUploadService::class);
        $this->providers = [
            new ContextTools,
            new ProjectTools($this->staging),
            new DeliveryTools($this->staging),
            new DistributionTools($this->staging),
            new VerificationTools,
            new ConferenceTools($this->staging),
            new AccountingTools($this->staging),
            new ReportTools($this->artifacts),
            new ServiceTools($this->staging, $this->artifacts, $this->uploads),
            new UndoTools($this->staging, new AgentUndoService($audit)),
            new BatchCommitTools($this->staging),
        ];
    }

    public function handle(McpContext $context, object $message): array
    {
        $params = $message->params ?? new stdClass;

        return match ($message->method) {
            'initialize' => ['result' => $this->initialize($context, $params)],
            'ping' => ['result' => new stdClass],
            'tools/list' => ['result' => ['tools' => $this->publicTools($context)]],
            'tools/call' => $this->callTool($context, $params),
            'prompts/list' => ['result' => ['prompts' => $this->prompts()]],
            'prompts/get' => $this->getPrompt($context, $params),
            default => ['error' => ['code' => -32601, 'message' => 'Method not found']],
        };
    }

    private function initialize(McpContext $context, stdClass $params): array
    {
        $versions = (array) config('mcp.protocol_versions', ['2025-11-25']);
        $requested = $params->protocolVersion ?? null;
        $roles = McpFriendlyFormatter::roleLabels($context->roles);
        $rolesText = implode(', ', $roles);
        $accessLabel = McpFriendlyFormatter::accessLevelLabel($context->canWrite);
        $areasText = implode(', ', McpFriendlyFormatter::scopeLabels($context->scopes));

        $instructions = implode("\n", [
            "Você está conectado ao SGC para a organização **{$context->tenant->name}**.",
            "Pessoa autenticada nesta organização: {$context->memberDisplayName} (perfis: {$rolesText}). Nível de acesso: {$accessLabel}. Áreas liberadas: {$areasText}.",
            "[PARÂMETRO INTERNO PARA CHAMADAS DE FERRAMENTAS — NUNCA EXIBA AO USUÁRIO]: expected_tenant_id = {$context->tenant->id}",
            "REGRA DE ABERTURA AMIGÁVEL: Ao iniciar a conversa, cumprimente de forma acolhedora e informe claramente o nome da organização conectada (\"{$context->tenant->name}\") uma vez no início, sem exibir IDs, códigos ou termos técnicos.",
            'REGRA DE LINGUAGEM AMIGÁVEL EM PORTUGUÊS: Responda sempre em português do Brasil, de modo caloroso, simples, direto e fácil de entender. NUNCA exiba termos técnicos em inglês, flags booleanas ou códigos internos (como can_write: true, attention, healthy, critical, pending, approved, unbilled, draft, scheduled, staged_for_confirmation, slug, scope, tenant, payload, snapshot, MCP, JSON, mcp:* ou nomes técnicos de ferramentas/campos). Use sempre expressões naturais como "Requer atenção", "Tudo em ordem", "Exige ação urgente", "Aguardando confirmação", "Somente consulta", "Consulta e registro com confirmação".',
            'REGRA DE IDENTIFICAÇÃO (NUNCA EXIBA IDs): Jamais mostre ao usuário ID de membro (associate_id, member_id, user_id), ID de organização, ID de projeto, ID de entrega/distribuição, ID de operação ou código de confirmação (confirmation_digest). Para membros, informe APENAS nome e apelido (e matrícula ou código de associado somente quando realmente necessário para diferenciar pessoas com o mesmo nome). Para projetos, produtos, clientes, faturamentos e ordens de serviço, use seus títulos, nomes ou números oficiais.',
            'PERMISSÕES EM LINGUAGEM HUMANA: Nunca imprima listas técnicas de permissões ou papéis. Se o usuário perguntar o que pode fazer, explique em português simples e amigável.',
            'REGRA DE GRAVAÇÃO SEGURA EM 2 ETAPAS: Antes de inserir ou alterar entregas, distribuições, projetos, folhas de conferência, faturamentos ou ordens de serviço, confirme sempre o nome da organização ativa e o título exato do projeto de venda (usando expected_tenant_id e sales_project_id apenas internamente nas chamadas). Use primeiro as ferramentas prepare_* para estruturar e validar os dados, apresente um resumo amigável sem códigos ou IDs e só execute commit_staged_operation após confirmação explícita do usuário.',
            'DESFAZER AÇÕES: Caso algo precise ser revertido, use list_agent_actions e prepare_undo_agent_action (com confirmação em 2 etapas), explicando em linguagem simples o que será desfeito. Use verify_tenant_health para verificar pendências gerais da organização e traduza tudo em um diagnóstico claro.',
            'RELATÓRIOS E COMPROVANTES EM PDF (PRÉVIA TEMPORÁRIA E PRIVACIDADE ESTRITA): Quando o usuário pedir um relatório ou comprovante (entregas, recibo de associado, faturamento/dossiê, folha de conferência, ordem de serviço ou prestação de contas de serviços), use as ferramentas generate_* e envie SEMPRE o link de prévia (preview_url) retornado. Se o aplicativo Sinorb/SGC estiver instalado no dispositivo, o link abre direto no visualizador interno do app; caso contrário, abre no pré-visualizador do SGC no navegador. Os links são temporários (máximo 30 minutos) e removidos automaticamente após expirar.',
            'REGRA ABSOLUTA DE NÃO-ARMAZENAMENTO: Nenhuma informação pessoal, dado sensível ou conteúdo de PDF/relatório/comprovante pode ser salvo, armazenado em memória persistente, cacheado, indexado ou copiado nos servidores do agente de IA. Sempre entregue apenas o link temporário de prévia para visualização ou download direto no dispositivo do usuário.',
            'SERVIÇOS, COMPROVANTES, INSUMOS E DESPESAS: Você pode abrir ordens de serviço por nome, preencher campos de execução, listar o que ainda falta (como foto de horímetro) e anexar comprovantes. Se o usuário enviar uma foto ou PDF no chat, envie via upload_service_evidence / prepare_service_resource / prepare_service_expense; se o canal não repassar o arquivo binário, gere um link de envio rápido de uso único com create_service_upload_link. Quando o usuário relatar algo como "Manoel forneceu 500 reais de óleo", use prepare_service_resource com provided_by="customer" e effect="deduct_from_receivable" vinculando automaticamente à ordem do beneficiário (e anexe a foto da nota se disponível).',
            'DISTRIBUIÇÃO FACILITADA: Para distribuir entregas já registradas, consulte primeiro list_available_delivery_balances e use prepare_distribution_batch com nomes/apelidos (inclusive member_priority_queries para priorizar produtores).',
            'ENTREGA + DISTRIBUIÇÃO AUTOMÁTICA E AGRUPAMENTO DIÁRIO: Ao registrar uma entrega, SEMPRE peça/confirme a data da entrega com o usuário (nunca invente ou assuma a data sem confirmar). Se o usuário disser também para qual cliente foi entregue (ex.: "José entregou 20 kg de banana na creche"), informe customer_query/customer_id (ou distributions) diretamente em prepare_delivery_batch para criar/atualizar a entrega, aprovar e distribuir na mesma operação. Por padrão (group_daily_deliveries=true), se o produtor já entregou o mesmo produto na mesma data no mesmo projeto, o sistema EDITA a entrega existente somando a nova quantidade (ex.: 20 kg + 10 kg = 30 kg) e registra a nova distribuição; avise isso claramente no resumo antes de confirmar. Só use create_separate_delivery=true (ou group_daily_deliveries=false) quando o usuário pedir explicitamente uma entrega separada.',
            'PRIVACIDADE: Nunca peça nem exponha CPF, CNPJ, RG, DAP/CAF, e-mail, telefone, endereço, dados bancários ou PIX. Localize membros por nome, apelido ou matrícula.',
        ]);

        return [
            'protocolVersion' => in_array($requested, $versions, true) ? $requested : $versions[0],
            'capabilities' => [
                'tools' => new stdClass,
                'prompts' => new stdClass,
            ],
            'serverInfo' => [
                'name' => (string) config('mcp.server_name', 'sgc'),
                'title' => (string) config('mcp.server_title', 'SGC'),
                'version' => (string) config('mcp.server_version', '1.0.0'),
            ],
            'instructions' => $instructions,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function publicTools(McpContext $context): array
    {
        $tools = [];
        foreach ($this->availableTools($context) as $entry) {
            $def = $entry['definition'];
            $tools[] = [
                'name' => $def['name'],
                'description' => $def['description'],
                'inputSchema' => $def['inputSchema'],
                'annotations' => $def['annotations'],
            ];
        }

        return $tools;
    }

    /** @return array<string, array{provider: McpToolProvider, definition: array<string, mixed>}> */
    private function availableTools(McpContext $context): array
    {
        $map = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->definitions($context) as $definition) {
                if (! $context->hasScope($definition['scope'])) {
                    continue;
                }
                if ($definition['write'] && ! $context->canWrite) {
                    continue;
                }
                $map[$definition['name']] = [
                    'provider' => $provider,
                    'definition' => $definition,
                ];
            }
        }

        return $map;
    }

    private function callTool(McpContext $context, stdClass $params): array
    {
        $name = $params->name ?? null;
        $rawArgs = $params->arguments ?? new stdClass;

        if (! is_string($name) || ! $rawArgs instanceof stdClass) {
            return ['error' => ['code' => -32602, 'message' => 'Invalid tool name or arguments']];
        }

        $entry = $this->availableTools($context)[$name] ?? null;
        if (! $entry) {
            $this->audit->record('mcp_tool_denied', 'denied', [
                'tenant_id' => $context->tenant->id,
                'actor_user_id' => $context->user->id,
                'context' => [
                    'agent_key' => $context->client->agent_key,
                    'tool' => $name,
                ],
            ]);

            return ['result' => $this->errorContent("Ferramenta '{$name}' não está disponível ou autorizada nesta organização.")];
        }

        if ($entry['definition']['write']) {
            $limiter = new RateLimiter(Cache::store());
            $writeKey = 'mcp-write:'.$context->grant->id;
            $writeLimit = max(5, (int) config('mcp.write_rate_limit_per_minute', 30));
            if ($limiter->tooManyAttempts($writeKey, $writeLimit)) {
                $this->audit->record('mcp_write_rate_limited', 'denied', [
                    'tenant_id' => $context->tenant->id,
                    'actor_user_id' => $context->user->id,
                    'context' => ['agent_key' => $context->client->agent_key, 'tool' => $name],
                ]);
                $wait = max(1, $limiter->availableIn($writeKey));

                return ['result' => $this->errorContent("Muitas alterações em sequência. Aguarde {$wait} segundo(s) antes de continuar.")];
            }
            $limiter->hit($writeKey, 60);
        }

        $arguments = json_decode(json_encode($rawArgs, JSON_THROW_ON_ERROR), true, 32, JSON_THROW_ON_ERROR);
        $validationError = $this->validateSchema($arguments, $entry['definition']['inputSchema']);
        if ($validationError !== null) {
            return ['error' => ['code' => -32602, 'message' => $validationError]];
        }

        try {
            $data = $entry['provider']->execute($context, $name, $arguments);
            $sanitized = McpSanitizer::sanitize($data);

            return ['result' => [
                'structuredContent' => $sanitized,
                'content' => [[
                    'type' => 'text',
                    'text' => json_encode($sanitized, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]],
            ]];
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: $exception->getMessage();

            return ['result' => $this->errorContent($message)];
        } catch (AuthorizationException $exception) {
            $this->audit->record('mcp_tool_denied', 'denied', [
                'tenant_id' => $context->tenant->id,
                'actor_user_id' => $context->user->id,
                'context' => ['agent_key' => $context->client->agent_key, 'tool' => $name],
            ]);

            return ['result' => $this->errorContent($exception->getMessage() ?: 'Sem permissão para executar esta operação.')];
        } catch (ModelNotFoundException) {
            return ['result' => $this->errorContent('Registro não encontrado na organização conectada.')];
        } catch (HttpExceptionInterface $exception) {
            return ['result' => $this->errorContent($exception->getMessage() ?: 'Operação recusada.')];
        } catch (\PDOException $exception) {
            report($exception);

            return ['result' => $this->errorContent('Não foi possível concluir a operação agora. Revise os dados e tente novamente.')];
        } catch (InvalidArgumentException|\DomainException|\RuntimeException $exception) {
            return ['result' => $this->errorContent($exception->getMessage())];
        } catch (Throwable $exception) {
            report($exception);

            return ['result' => $this->errorContent('Não foi possível concluir a operação agora. Revise os dados e tente novamente.')];
        }
    }

    /** @return list<array<string, mixed>> */
    private function prompts(): array
    {
        return [
            [
                'name' => 'registrar_entregas_lote',
                'description' => 'Fluxo seguro para estruturar, validar cotas/substituições e registrar entregas em lote no projeto correto.',
            ],
            [
                'name' => 'selecionar_faturamento_por_peso',
                'description' => 'Seleciona distribuições elegíveis até atingir um peso alvo (ex.: 2 toneladas) e prepara o faturamento contábil.',
            ],
            [
                'name' => 'verificar_pendencias_projeto',
                'description' => 'Verifica integridade, pendências de aprovação, saldos não distribuídos e itens prontos para faturar.',
            ],
            [
                'name' => 'auditoria_saude_organizacao',
                'description' => 'Executa visão geral e auditoria de integridade de toda a organização conectada.',
            ],
            [
                'name' => 'desfazer_acao_agente',
                'description' => 'Lista ações recentes executadas por agentes MCP e reverte com segurança uma ação escolhida.',
            ],
            [
                'name' => 'gerar_relatorio_ou_comprovante',
                'description' => 'Gera relatórios e comprovantes oficiais em PDF com link temporário seguro para envio ao usuário.',
            ],
            [
                'name' => 'registrar_insumo_despesa_ou_comprovante_servico',
                'description' => 'Orienta o lançamento rápido de insumos/descontos (ex.: óleo fornecido pelo cliente), despesas e envio de fotos/PDFs comprovantes em ordens de serviço.',
            ],
        ];
    }

    private function getPrompt(McpContext $context, stdClass $params): array
    {
        $name = $params->name ?? null;
        $org = $context->tenant->name;
        $friendlyRule = ' Responda sempre em português amigável e simples, sem exibir IDs internos (principalmente IDs de membros), códigos técnicos ou termos em inglês.';

        $text = match ($name) {
            'registrar_entregas_lote' => "Organização ativa: {$org} [parâmetro interno expected_tenant_id={$context->tenant->id} — não exiba ao usuário]. 1) Chame list_sales_projects e confirme com o usuário qual projeto (pelo título) receberá as entregas. 2) Confirme SEMPRE a data de cada entrega com o usuário antes de preparar. 3) Localize membros via search_members (aceita apelido), produtos via search_products e clientes (quando o usuário informar para onde foi entregue) via search_customers. 4) Valide cotas com check_member_quotas_and_substitutions se necessário. 5) Chame prepare_delivery_batch informando customer_query/customer_id/distributions para criar/agrupar a entrega e distribuir automaticamente na mesma operação (o agrupamento diário por produtor/produto/data/projeto é o padrão; só use create_separate_delivery=true se o usuário pedir uma entrega separada). 6) Mostre um resumo amigável destacando se vai somar em uma entrega já registrada no mesmo dia e só chame commit_staged_operation após confirmação explícita.{$friendlyRule}",
            'selecionar_faturamento_por_peso' => "Organização ativa: {$org} [parâmetro interno expected_tenant_id={$context->tenant->id} — não exiba ao usuário]. 1) Chame list_sales_projects e search_customers para confirmar projeto e destinatário pelos nomes. 2) Use select_distributions_for_billing com target_weight_kg (ex.: 2000 para 2 toneladas) e order (oldest_first ou newest_first). 3) Apresente peso atingido, diferença para o alvo, valores bruto/taxas/líquido e resumo dos itens. 4) Só após aprovação, chame prepare_accounting_billing e depois commit_staged_operation.{$friendlyRule}",
            'verificar_pendencias_projeto' => "Organização ativa: {$org}. Chame list_sales_projects e execute verify_project_data no projeto escolhido, destacando em linguagem simples os pontos urgentes, entregas pendentes, saldos não distribuídos, possíveis duplicidades, divergências e distribuições prontas para faturar.{$friendlyRule}",
            'auditoria_saude_organizacao' => "Organização ativa: {$org}. Chame get_organization_overview e verify_tenant_health e apresente um diagnóstico amigável e claro com os pontos que exigem atenção imediata.{$friendlyRule}",
            'desfazer_acao_agente' => "Organização ativa: {$org} [parâmetro interno expected_tenant_id={$context->tenant->id} — não exiba ao usuário]. 1) Chame list_agent_actions com only_undoable=true. 2) Mostre ao usuário em linguagem simples o que pode ser desfeito e peça o motivo. 3) Chame prepare_undo_agent_action com os parâmetros internos e o motivo. 4) Só execute commit_staged_operation após confirmação explícita.{$friendlyRule}",
            'gerar_relatorio_ou_comprovante' => "Organização ativa: {$org}. 1) Se não souber qual relatório o usuário deseja, chame list_available_reports. 2) Gere o PDF oficial usando generate_delivery_report, generate_associate_receipt_pdf, generate_billing_receipt_pdf, generate_conference_sheet_pdf, generate_service_order_pdf ou generate_service_report_pdf. 3) Entregue ao usuário o link temporário de prévia (preview_url) — orientando que ele abra no app Sinorb/SGC (ou no navegador) antes de expirar (máx. 30 min). NUNCA salve dados pessoais ou o conteúdo do PDF nos servidores do agente.{$friendlyRule}",
            'registrar_insumo_despesa_ou_comprovante_servico' => "Organização ativa: {$org} [parâmetro interno expected_tenant_id={$context->tenant->id} — não exiba ao usuário]. 1) Localize a ordem via list_service_orders ou get_service_order_details (verifique o que falta preencher ou fotografar). 2) Para insumo/desconto fornecido pelo cliente (ex.: \"Manoel forneceu 500 reais de óleo\"), use prepare_service_resource com provided_by=customer e effect=deduct_from_receivable (e proof_base64 se houver foto JPG/PNG/WebP). 3) Para despesa com foto ou PDF, use prepare_service_expense. 4) Se o canal não enviar o binário, gere um link de envio com create_service_upload_link. 5) Confirme o resumo amigável e só chame commit_staged_operation após confirmação explícita.{$friendlyRule}",
            default => null,
        };

        if ($text === null) {
            return ['error' => ['code' => -32602, 'message' => 'Prompt not found']];
        }

        return ['result' => [
            'description' => $name,
            'messages' => [[
                'role' => 'user',
                'content' => ['type' => 'text', 'text' => $text],
            ]],
        ]];
    }

    /**
     * Validate JSON-RPC tool arguments strictly against the tool schema.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $schema
     */
    private function validateSchema(array $arguments, array $schema, string $path = ''): ?string
    {
        $properties = (array) ($schema['properties'] ?? []);
        $required = (array) ($schema['required'] ?? []);

        if (($schema['additionalProperties'] ?? true) === false) {
            $unknown = array_diff(array_keys($arguments), array_keys($properties));
            if ($unknown !== []) {
                return 'Parâmetro não permitido: '.($path !== '' ? "{$path}." : '').implode(', ', $unknown);
            }
        }

        foreach ($required as $field) {
            if (! array_key_exists($field, $arguments)) {
                return 'Parâmetro obrigatório ausente: '.($path !== '' ? "{$path}.{$field}" : $field);
            }
        }

        foreach ($arguments as $key => $value) {
            if (! isset($properties[$key])) {
                continue;
            }
            $error = $this->validateValue($value, (array) $properties[$key], $path !== '' ? "{$path}.{$key}" : (string) $key);
            if ($error !== null) {
                return $error;
            }
        }

        return null;
    }

    /** @param  array<string, mixed>  $field */
    private function validateValue(mixed $value, array $field, string $path): ?string
    {
        if ($value === null) {
            return ! empty($field['nullable']) ? null : "Valor nulo inválido em {$path}.";
        }

        $type = $field['type'] ?? null;
        $valid = match ($type) {
            'string' => is_string($value),
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'array' => is_array($value) && ($value === [] || array_is_list($value)),
            'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
            default => true,
        };

        if (! $valid) {
            return "Tipo inválido em {$path}. Esperado: {$type}.";
        }

        if (isset($field['enum']) && ! in_array($value, $field['enum'], true)) {
            return "Valor inválido em {$path}.";
        }

        if ($type === 'string') {
            if (isset($field['maxLength']) && mb_strlen($value) > (int) $field['maxLength']) {
                return "Texto muito longo em {$path}.";
            }
            if (isset($field['minLength']) && mb_strlen($value) < (int) $field['minLength']) {
                return "Texto muito curto em {$path}.";
            }
            if (isset($field['pattern']) && ! preg_match('/'.$field['pattern'].'/D', $value)) {
                return "Formato inválido em {$path}.";
            }
        }

        if ($type === 'integer' || $type === 'number') {
            if (isset($field['minimum']) && $value < $field['minimum']) {
                return "Valor abaixo do mínimo em {$path}.";
            }
            if (isset($field['maximum']) && $value > $field['maximum']) {
                return "Valor acima do máximo em {$path}.";
            }
        }

        if ($type === 'array') {
            if (isset($field['minItems']) && count($value) < (int) $field['minItems']) {
                return "Lista curta demais em {$path}.";
            }
            if (isset($field['maxItems']) && count($value) > (int) $field['maxItems']) {
                return "Lista excede o limite em {$path}.";
            }
            if (isset($field['items'])) {
                foreach ($value as $idx => $item) {
                    $err = $this->validateValue($item, (array) $field['items'], "{$path}[{$idx}]");
                    if ($err !== null) {
                        return $err;
                    }
                }
            }
        }

        if ($type === 'object' && isset($field['properties'])) {
            return $this->validateSchema($value, $field, $path);
        }

        return null;
    }

    private function errorContent(string $message): array
    {
        return [
            'isError' => true,
            'content' => [[
                'type' => 'text',
                'text' => McpSanitizer::maskSensitiveText($message),
            ]],
        ];
    }
}
