<x-filament-panels::page>
    <div class="space-y-6">
        @if(! empty($isSuperAdmin) && $availableTenants->count() > 1)
            <x-filament::section>
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <div class="text-sm font-semibold">Organização gerenciada (Super Admin)</div>
                        <p class="text-xs text-gray-500">Selecione qual organização deseja configurar para o servidor MCP.</p>
                    </div>
                    <select wire:model.live="activeTenantId" class="rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900">
                        @foreach($availableTenants as $t)
                            <option value="{{ $t->id }}">{{ $t->name }} ({{ $t->slug }})</option>
                        @endforeach
                    </select>
                </div>
            </x-filament::section>
        @endif

        @if(! empty($tablesMissing))
            <x-filament::section>
                <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200">
                    <div class="font-semibold">Banco de dados aguardando migrations do MCP</div>
                    <p class="mt-1">As tabelas <code>mcp_*</code> ainda não foram criadas neste banco. Execute:</p>
                    <pre class="mt-2 overflow-x-auto rounded bg-amber-100 p-2 text-xs dark:bg-amber-900/60">php artisan migrate</pre>
                    <p class="mt-2 text-xs">Depois recarregue esta página para ativar o servidor MCP e conectar Google Gemini, ChatGPT, Meta Muse ou Claude.</p>
                </div>
            </x-filament::section>
        @else
        <x-filament::section>
            <x-slot name="heading">Conexão OAuth 2.1 para Agentes de IA</x-slot>
            <x-slot name="description">
                Conecte o <strong>Google Gemini</strong>, <strong>ChatGPT (OpenAI)</strong>, <strong>Meta Muse</strong> ou <strong>Claude (Anthropic)</strong> sem criar tokens manuais. Basta informar a URL do servidor MCP abaixo no plugin do agente e entrar com sua conta Sinorb.
            </x-slot>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">URL do Servidor MCP</div>
                    <div class="mt-1 flex items-center justify-between gap-2">
                        <code class="break-all text-sm font-semibold text-emerald-700 dark:text-emerald-300">{{ $mcpUrl }}</code>
                        <x-filament::button size="xs" color="gray" x-on:click="navigator.clipboard.writeText(@js($mcpUrl))">
                            Copiar
                        </x-filament::button>
                    </div>
                </div>
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Discovery OAuth (RFC 9728)</div>
                    <code class="mt-1 block break-all text-sm text-gray-700 dark:text-gray-300">{{ $discoveryUrl }}</code>
                </div>
            </div>

            <div class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
                <strong>Proteção de dados ativa:</strong> CPF, CNPJ, RG, DAP/CAF, e-mail, telefone, endereço, dados bancários e PIX são removidos automaticamente de todas as respostas enviadas aos agentes de IA. Cada conexão é isolada exclusivamente para <strong>{{ $tenant?->name }}</strong>.
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">1. Política da Organização e Agentes Permitidos</x-slot>
            <x-slot name="description">
                Somente administradores desta organização podem ativar o MCP e escolher quais agentes e módulos ficam disponíveis.
            </x-slot>

            <form wire:submit="saveSettings" class="space-y-5">
                <label class="flex items-center gap-3 text-sm font-semibold">
                    <input type="checkbox" wire:model="enabled" class="h-4 w-4 rounded border-gray-300 text-emerald-700">
                    Ativar servidor MCP para {{ $tenant?->name }}
                </label>

                <div>
                    <div class="mb-2 text-sm font-semibold">Agentes de IA autorizados</div>
                    <div class="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
                        @foreach($agentsCatalog as $agentKey => $meta)
                            <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                                <input type="checkbox" wire:model="allowedAgents" value="{{ $agentKey }}" class="mt-1 h-4 w-4 rounded border-gray-300 text-emerald-700">
                                <span>
                                    <span class="block text-sm font-semibold">{{ $meta['label'] }}</span>
                                    <span class="block text-xs text-gray-500">{{ $meta['description'] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div>
                    <div class="mb-2 text-sm font-semibold">Módulos / Escopos liberados</div>
                    <div class="grid gap-3 md:grid-cols-2">
                        @foreach($scopesCatalog as $scopeKey => $meta)
                            <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                                <input type="checkbox" wire:model="allowedScopes" value="{{ $scopeKey }}" @disabled($scopeKey === 'mcp:read') class="mt-1 h-4 w-4 rounded border-gray-300 text-emerald-700">
                                <span>
                                    <span class="block text-sm font-semibold">{{ $meta['label'] }} <code class="text-xs font-normal text-gray-400">({{ $scopeKey }})</code></span>
                                    <span class="block text-xs text-gray-500">{{ $meta['description'] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                    <label class="flex items-center gap-3 text-sm font-semibold">
                        <input type="checkbox" wire:model="allowMemberSelfConnect" class="h-4 w-4 rounded border-gray-300 text-emerald-700">
                        Permitir autoconexão OAuth para membros com os papéis abaixo
                    </label>
                    <p class="mt-1 text-xs text-gray-500">Se desmarcado, apenas administradores e membros explicitamente autorizados na seção 2 poderão conectar um agente.</p>
                    <div class="mt-3 flex flex-wrap gap-3">
                        @foreach($availableRoles as $roleName)
                            <label class="inline-flex items-center gap-2 rounded-md border border-gray-200 px-3 py-1.5 text-xs font-medium dark:border-gray-700">
                                <input type="checkbox" wire:model="allowedRoles" value="{{ $roleName }}" class="h-3.5 w-3.5 rounded border-gray-300 text-emerald-700">
                                {{ $roleName }}
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                        <label class="mb-1 block text-xs font-semibold uppercase text-gray-500">Allowlist extra de servidores/agentes desta org (1 host por linha)</label>
                        <textarea wire:model="tenantAllowedServerHostsText" rows="3" placeholder="agente.minhacooperativa.com.br&#10;*.parceiro.exemplo.com.br" class="w-full rounded-lg border-gray-300 font-mono text-xs dark:border-gray-700 dark:bg-gray-900"></textarea>
                        <p class="mt-1 text-xs text-gray-500">Exclusivo de {{ $tenant?->name }}. Aceita host exato ou curinga <code>*.dominio.com</code> (nunca <code>*</code>). Ative também o agente "Servidores MCP Autorizados".</p>
                    </div>
                    <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                        <label class="mb-1 block text-xs font-semibold uppercase text-gray-500">Origens (CORS Origin) extras desta org (1 host por linha)</label>
                        <textarea wire:model="tenantAllowedOriginsText" rows="3" placeholder="painel.minhacooperativa.com.br" class="w-full rounded-lg border-gray-300 font-mono text-xs dark:border-gray-700 dark:bg-gray-900"></textarea>
                        <p class="mt-1 text-xs text-gray-500">Opcional: para front-ends web autorizados a chamar o endpoint MCP desta organização.</p>
                    </div>
                </div>

                <div class="flex justify-end">
                    <x-filament::button type="submit">Salvar configurações MCP</x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">2. Autorização por Membro</x-slot>
            <x-slot name="description">
                Libere ou restrinja o acesso MCP de um membro específico nesta organização (sem afetar outras organizações das quais ele participe).
            </x-slot>

            <form wire:submit="saveMemberAuthorization" class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-semibold uppercase text-gray-500">Membro ativo</label>
                    <select wire:model="selectedUserId" class="w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900">
                        <option value="">Selecione um membro...</option>
                        @foreach($members as $m)
                            <option value="{{ $m->user_id }}">{{ $m->tenant_name ?: $m->user?->getRawOriginal('name') ?: 'Membro #'.$m->user_id }} ({{ implode(', ', (array) $m->roles) ?: ($m->is_admin ? 'admin' : 'membro') }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold uppercase text-gray-500">Observação interna</label>
                    <input type="text" wire:model="memberNotes" maxlength="255" placeholder="Ex.: Liberado para fechamento mensal" class="w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900">
                </div>
                <div>
                    <div class="mb-1 text-xs font-semibold uppercase text-gray-500">Agentes permitidos (vazio = todos os da org)</div>
                    <div class="flex flex-wrap gap-2">
                        @foreach($agentsCatalog as $agentKey => $meta)
                            <label class="inline-flex items-center gap-1.5 rounded border border-gray-200 px-2.5 py-1 text-xs dark:border-gray-700">
                                <input type="checkbox" wire:model="memberAllowedAgents" value="{{ $agentKey }}" class="rounded border-gray-300 text-emerald-700">
                                {{ $meta['label'] }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <div>
                    <div class="mb-1 text-xs font-semibold uppercase text-gray-500">Escopos permitidos (vazio = conforme papel)</div>
                    <div class="flex flex-wrap gap-2">
                        @foreach($scopesCatalog as $scopeKey => $meta)
                            <label class="inline-flex items-center gap-1.5 rounded border border-gray-200 px-2.5 py-1 text-xs dark:border-gray-700">
                                <input type="checkbox" wire:model="memberAllowedScopes" value="{{ $scopeKey }}" class="rounded border-gray-300 text-emerald-700">
                                {{ $meta['label'] }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="md:col-span-2 flex flex-wrap items-center justify-between gap-4">
                    <label class="inline-flex items-center gap-2 text-sm font-medium">
                        <input type="checkbox" wire:model="memberAllowWrites" class="h-4 w-4 rounded border-gray-300 text-emerald-700">
                        Permitir gravações (sempre em 2 etapas com confirmação)
                    </label>
                    <x-filament::button type="submit" size="sm">Autorizar membro</x-filament::button>
                </div>
            </form>

            @if($authorizations->isNotEmpty())
                <div class="mt-6 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b text-xs uppercase text-gray-500 dark:border-gray-700">
                            <tr>
                                <th class="py-2 pr-3">Membro</th>
                                <th class="py-2 pr-3">Status</th>
                                <th class="py-2 pr-3">Gravação</th>
                                <th class="py-2 pr-3">Agentes</th>
                                <th class="py-2 text-right">Ação</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y dark:divide-gray-700">
                            @foreach($authorizations as $auth)
                                <tr>
                                    <td class="py-2 pr-3 font-medium">{{ $auth->user?->getRawOriginal('name') ?? 'Usuário #'.$auth->user_id }}</td>
                                    <td class="py-2 pr-3">
                                        @if($auth->isActive())
                                            <span class="rounded bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200">Autorizado</span>
                                        @else
                                            <span class="rounded bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800 dark:bg-red-900 dark:text-red-200">Revogado</span>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-3 text-xs">{{ $auth->allow_writes ? 'Permitida' : 'Somente leitura' }}</td>
                                    <td class="py-2 pr-3 text-xs">{{ $auth->allowed_agents ? implode(', ', $auth->allowed_agents) : 'Todos da org' }}</td>
                                    <td class="py-2 text-right">
                                        @if($auth->isActive())
                                            <x-filament::button size="xs" color="danger" wire:click="revokeMemberAuthorization({{ $auth->id }})">
                                                Revogar
                                            </x-filament::button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">3. Aplicações Customizadas (Opcional)</x-slot>
            <x-slot name="description">
                Para agentes internos ou clientes MCP fora da lista oficial, cadastre um cliente OAuth exclusivo desta organização.
            </x-slot>

            <form wire:submit="createCustomClient" class="grid gap-4 md:grid-cols-3">
                <input type="text" wire:model="customClientName" placeholder="Nome da aplicação" class="rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900">
                <input type="url" wire:model="customRedirectUri" placeholder="https://sua-app.exemplo/callback" class="rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900">
                <x-filament::button type="submit" size="sm">Criar cliente OAuth</x-filament::button>
            </form>

            @if($issuedClientId && $issuedClientSecret)
                <div class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200">
                    <div class="font-semibold">Credenciais geradas (exibidas uma única vez):</div>
                    <div class="mt-1"><code>client_id: {{ $issuedClientId }}</code></div>
                    <div class="mt-1"><code>client_secret: {{ $issuedClientSecret }}</code></div>
                </div>
            @endif

            @if($customClients->isNotEmpty())
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b text-xs uppercase text-gray-500 dark:border-gray-700">
                            <tr>
                                <th class="py-2 pr-3">Nome</th>
                                <th class="py-2 pr-3">Client ID</th>
                                <th class="py-2 pr-3">Status</th>
                                <th class="py-2 text-right">Ação</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y dark:divide-gray-700">
                            @foreach($customClients as $client)
                                <tr>
                                    <td class="py-2 pr-3 font-medium">{{ $client->name }}</td>
                                    <td class="py-2 pr-3 text-xs"><code>{{ $client->client_id }}</code></td>
                                    <td class="py-2 pr-3 text-xs">{{ $client->is_active ? 'Ativo' : 'Desativado' }}</td>
                                    <td class="py-2 text-right">
                                        <x-filament::button size="xs" color="{{ $client->is_active ? 'danger' : 'success' }}" wire:click="toggleCustomClient({{ $client->id }})">
                                            {{ $client->is_active ? 'Desativar' : 'Reativar' }}
                                        </x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">4. Conexões Ativas</x-slot>
            <x-slot name="description">
                Tokens OAuth ativos para esta organização. Revogue qualquer conexão imediatamente quando necessário.
            </x-slot>

            @if($activeGrants->isEmpty())
                <p class="text-sm text-gray-500">Nenhuma conexão MCP ativa nesta organização.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b text-xs uppercase text-gray-500 dark:border-gray-700">
                            <tr>
                                <th class="py-2 pr-3">Membro</th>
                                <th class="py-2 pr-3">Agente</th>
                                <th class="py-2 pr-3">Escopos</th>
                                <th class="py-2 pr-3">Último uso</th>
                                <th class="py-2 text-right">Ação</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y dark:divide-gray-700">
                            @foreach($activeGrants as $grant)
                                <tr>
                                    <td class="py-2 pr-3 font-medium">{{ $grant->user?->getRawOriginal('name') ?? 'Usuário #'.$grant->user_id }}</td>
                                    <td class="py-2 pr-3 text-xs">{{ $agentsCatalog[$grant->agent_key]['label'] ?? $grant->agent_key }}</td>
                                    <td class="py-2 pr-3 text-xs">{{ implode(', ', (array) $grant->scopes) }}</td>
                                    <td class="py-2 pr-3 text-xs">{{ $grant->last_used_at?->diffForHumans() ?? 'Agora' }}</td>
                                    <td class="py-2 text-right">
                                        <x-filament::button size="xs" color="danger" wire:click="revokeGrant({{ $grant->id }})">
                                            Revogar
                                        </x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">5. Allowlist Global de Servidores Autorizados</x-slot>
            <x-slot name="description">
                Status das travas de segurança definidas no ambiente (<code>.env</code>). Execute <code>php artisan mcp:doctor</code> no servidor para validar produção.
            </x-slot>
            <div class="grid gap-3 text-xs md:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                    <div class="font-semibold uppercase text-gray-500">HTTPS obrigatório</div>
                    <div class="mt-1 font-bold">{{ $allowlistSummary['require_https'] ? 'Sim' : 'Não (local/teste)' }}</div>
                </div>
                <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                    <div class="font-semibold uppercase text-gray-500">DCR dinâmico</div>
                    <div class="mt-1 font-bold">{{ $allowlistSummary['dcr_enabled'] ? 'Ativo (allowlist)' : 'Desativado' }}</div>
                </div>
                <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                    <div class="font-semibold uppercase text-gray-500">Janela Undo (agente)</div>
                    <div class="mt-1 font-bold">{{ $allowlistSummary['undo_window_hours'] }} horas</div>
                </div>
                <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                    <div class="font-semibold uppercase text-gray-500">IPs / CIDRs restritos</div>
                    <div class="mt-1 font-bold">{{ $allowlistSummary['allowed_ips_count'] > 0 ? $allowlistSummary['allowed_ips_count'].' regra(s)' : 'Sem restrição' }}</div>
                </div>
            </div>
            <div class="mt-3 grid gap-3 text-xs md:grid-cols-3">
                <div class="rounded-lg bg-gray-50 p-3 dark:bg-gray-900">
                    <div class="font-semibold text-gray-600 dark:text-gray-300">Hosts do servidor (Host)</div>
                    <div class="mt-1 font-mono text-gray-700 dark:text-gray-400">{{ $allowlistSummary['allowed_server_hosts'] ? implode(', ', $allowlistSummary['allowed_server_hosts']) : 'Qualquer host (configure em produção)' }}</div>
                </div>
                <div class="rounded-lg bg-gray-50 p-3 dark:bg-gray-900">
                    <div class="font-semibold text-gray-600 dark:text-gray-300">Servidores clientes autorizados</div>
                    <div class="mt-1 font-mono text-gray-700 dark:text-gray-400">{{ $allowlistSummary['allowed_client_hosts'] ? implode(', ', $allowlistSummary['allowed_client_hosts']) : 'Apenas agentes oficiais + org' }}</div>
                </div>
                <div class="rounded-lg bg-gray-50 p-3 dark:bg-gray-900">
                    <div class="font-semibold text-gray-600 dark:text-gray-300">Origens CORS extras</div>
                    <div class="mt-1 font-mono text-gray-700 dark:text-gray-400">{{ $allowlistSummary['allowed_origins'] ? implode(', ', $allowlistSummary['allowed_origins']) : 'Padrão (APP_URL + oficiais)' }}</div>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">6. Ações Recentes dos Agentes (Desfazer)</x-slot>
            <x-slot name="description">
                Histórico auditável das últimas operações gravadas por agentes de IA. Reversões validam invariantes financeiras e operacionais antes de executar.
            </x-slot>
            @if($recentActions->isEmpty())
                <p class="text-sm text-gray-500">Nenhuma ação gravada por agentes MCP nesta organização.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b uppercase text-gray-500 dark:border-gray-700">
                            <tr>
                                <th class="py-2 pr-3">Data</th>
                                <th class="py-2 pr-3">Membro / Agente</th>
                                <th class="py-2 pr-3">Operação</th>
                                <th class="py-2 pr-3">Projeto</th>
                                <th class="py-2 pr-3">Status</th>
                                <th class="py-2 text-right">Reverter</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y dark:divide-gray-700">
                            @foreach($recentActions as $entry)
                                @php($op = $entry['op'])
                                @php($undo = $entry['undo'])
                                <tr>
                                    <td class="py-2 pr-3 whitespace-nowrap">{{ $op->committed_at?->format('d/m/Y H:i') }}</td>
                                    <td class="py-2 pr-3">
                                        <span class="font-semibold">{{ $op->user?->getRawOriginal('name') ?? 'Usuário #'.$op->user_id }}</span>
                                        <span class="block text-gray-500">{{ $agentsCatalog[$op->grant?->agent_key ?? '']['label'] ?? ($op->grant?->agent_key ?? '—') }}</span>
                                    </td>
                                    <td class="py-2 pr-3 font-mono">{{ $op->operation_type }}</td>
                                    <td class="py-2 pr-3">{{ $op->salesProject?->title ?? '—' }}</td>
                                    <td class="py-2 pr-3">
                                        @if($op->isUndone())
                                            <span class="rounded bg-amber-100 px-2 py-0.5 font-semibold text-amber-800 dark:bg-amber-900 dark:text-amber-200">Desfeita</span>
                                        @elseif($undo['can_undo'])
                                            <span class="rounded bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200">Reversível</span>
                                        @else
                                            <span class="text-gray-500" title="{{ $undo['reason'] }}">Bloqueada: {{ \Illuminate\Support\Str::limit($undo['reason'], 48) }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2 text-right">
                                        @if($undo['can_undo'])
                                            <x-filament::button
                                                size="xs"
                                                color="warning"
                                                wire:click="undoAgentAction('{{ $op->public_id }}')"
                                                wire:confirm="Desfazer esta ação? {{ $undo['action_summary'] }}"
                                            >
                                                Desfazer
                                            </x-filament::button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section collapsible collapsed>
            <x-slot name="heading">7. Auditoria Recente (Eventos MCP)</x-slot>
            @if($auditEvents->isEmpty())
                <p class="text-sm text-gray-500">Nenhum evento registrado ainda.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b uppercase text-gray-500 dark:border-gray-700">
                            <tr>
                                <th class="py-2 pr-3">Data</th>
                                <th class="py-2 pr-3">Evento</th>
                                <th class="py-2 pr-3">Resultado</th>
                                <th class="py-2">Detalhes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y dark:divide-gray-700">
                            @foreach($auditEvents as $ev)
                                <tr>
                                    <td class="py-2 pr-3 whitespace-nowrap">{{ $ev->created_at?->format('d/m/Y H:i:s') }}</td>
                                    <td class="py-2 pr-3 font-mono">{{ $ev->event_type }}</td>
                                    <td class="py-2 pr-3">{{ $ev->result }}</td>
                                    <td class="py-2 font-mono text-gray-500">{{ json_encode($ev->context, JSON_UNESCAPED_UNICODE) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
