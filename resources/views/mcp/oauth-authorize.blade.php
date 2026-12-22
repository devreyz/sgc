@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false, 'campoAuthFlow' => 'mcp-oauth'])
@section('title', 'Autorizar agente de IA')
@section('brand-description', 'Integração MCP · OAuth 2.1')
@section('heading')
    <h1>Conectar {{ $agentLabel }} ao SGC</h1>
    <p>Escolha a organização e revise os acessos antes de autorizar esta integração com o SGC.</p>
@endsection
@section('content')
    @if(session('error'))
        <p class="campo-auth-notice is-error" role="alert">{{ session('error') }}</p>
    @endif

    <p class="campo-auth-notice">
        <strong>Proteção de dados:</strong> CPF, CNPJ, RG, e-mail, telefone, endereço e dados bancários ou PIX nunca são enviados ao agente de IA.
    </p>

    @if($eligible->isEmpty())
        <p class="campo-auth-notice is-error" role="alert">
            Nenhuma organização liberou o agente <strong>{{ $agentLabel }}</strong> para o seu acesso neste momento. Peça ao administrador da organização para ativar a integração MCP em <em>Sistema → Integrações MCP</em>.
        </p>
        <div class="campo-auth-actions">
            <a href="{{ route('home') }}">Voltar ao SGC</a>
        </div>
    @else
        <form method="POST" action="{{ route('mcp.oauth.authorize.store') }}" class="mcp-oauth-form" id="mcp-oauth-form">
            @csrf
            <input type="hidden" name="client_id" value="{{ $client->client_id }}">
            <input type="hidden" name="redirect_uri" value="{{ $redirectUri }}">
            <input type="hidden" name="response_type" value="code">
            <input type="hidden" name="code_challenge" value="{{ $codeChallenge }}">
            <input type="hidden" name="code_challenge_method" value="{{ $codeChallengeMethod }}">
            @if($state)
                <input type="hidden" name="state" value="{{ $state }}">
            @endif
            @if($resource)
                <input type="hidden" name="resource" value="{{ $resource }}">
            @endif
            @if(!empty($requestedScopes))
                <input type="hidden" name="scope" value="{{ implode(' ', $requestedScopes) }}">
            @endif

            <div>
                <label for="mcp-tenant-select">Organização para conectar</label>
                <select name="tenant_id" id="mcp-tenant-select" required>
                    @foreach($eligible as $entry)
                        <option value="{{ $entry['tenant']->id }}"
                            data-scopes='@json($entry['authorization']['effective_scopes'])'
                            data-can-write="{{ $entry['authorization']['can_write'] ? '1' : '0' }}"
                            data-roles='@json($entry['authorization']['roles'])'>
                            {{ $entry['tenant']->name }} ({{ $entry['authorization']['can_write'] ? 'leitura e gravação' : 'somente leitura' }})
                        </option>
                    @endforeach
                </select>
                <small style="display:block;margin-top:.35rem;font-size:.73rem;line-height:1.4;color:var(--security-text-secondary);">
                    Mostrando apenas as organizações em que sua conta e o agente <strong>{{ $agentLabel }}</strong> estão autorizados. Cada organização aplica suas próprias regras, papéis e permissões.
                </small>
            </div>

            <div>
                <label>Permissões que serão concedidas nesta organização</label>
                <div class="mcp-scope-list" id="mcp-scope-list">
                    @foreach($scopeCatalog as $scopeKey => $scopeMeta)
                        <label class="mcp-scope-item" data-scope-row="{{ $scopeKey }}">
                            <input type="checkbox" name="scopes[]" value="{{ $scopeKey }}" checked>
                            <span>
                                <strong>{{ $scopeMeta['label'] }}</strong>
                                <small>{{ $scopeMeta['description'] }}</small>
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <p class="campo-auth-notice" id="mcp-role-note"></p>

            <div class="mcp-oauth-buttons">
                <button type="submit" name="decision" value="approve" class="btn">
                    Autorizar conexão
                </button>
                <button type="submit" name="decision" value="deny" class="btn secondary">
                    Cancelar
                </button>
            </div>
        </form>
    @endif
@endsection

@push('head')
<style>
    .mcp-oauth-form { display: grid; gap: .95rem; }
    .mcp-scope-list { display: grid; gap: .45rem; }
    .mcp-scope-item {
        display: flex !important;
        align-items: flex-start;
        gap: .6rem;
        margin: 0 !important;
        padding: .62rem .72rem;
        border: 1px solid var(--security-border);
        border-radius: 10px;
        background: var(--security-surface-soft);
        cursor: pointer;
    }
    .mcp-scope-item[hidden] { display: none !important; }
    .mcp-scope-item input { margin-top: .18rem; flex: 0 0 auto; }
    .mcp-scope-item strong { display: block; color: var(--security-text); font-size: .82rem; font-weight: 760; }
    .mcp-scope-item small { display: block; color: var(--security-text-secondary); font-size: .72rem; line-height: 1.4; margin-top: .1rem; font-weight: 500; }
    .mcp-oauth-buttons { display: grid; gap: .45rem; }
    .mcp-oauth-buttons .btn { margin-top: 0; }
</style>
@endpush

@push('scripts')
<script>
(() => {
    const select = document.getElementById('mcp-tenant-select');
    const roleNote = document.getElementById('mcp-role-note');
    if (!select) return;
    const requested = @json($requestedScopes);

    function sync() {
        const option = select.selectedOptions[0];
        if (!option) return;
        const allowed = JSON.parse(option.dataset.scopes || '[]');
        const roles = JSON.parse(option.dataset.roles || '[]');
        const canWrite = option.dataset.canWrite === '1';
        document.querySelectorAll('[data-scope-row]').forEach(row => {
            const key = row.dataset.scopeRow;
            const visible = allowed.includes(key);
            row.hidden = !visible;
            const input = row.querySelector('input');
            if (input) {
                input.disabled = !visible;
                input.checked = visible && (requested.length === 0 || requested.includes(key));
            }
        });
        if (roleNote) {
            roleNote.textContent = `Acesso isolado para ${option.textContent.split('(')[0].trim()} · Papéis: ${roles.join(', ') || 'membro'} · Modo: ${canWrite ? 'leitura e gravação com confirmação' : 'somente leitura'}.`;
        }
    }

    select.addEventListener('change', sync);
    sync();
})();
</script>
@endpush
