@extends('layouts.campo')

@section('title', 'Meu Perfil')
@section('page-title', 'Meu Perfil')
@section('user-role', 'Configurações da Conta')

@section('content')
<div class="ca-page" data-profile-page>
    <div class="ca-loading" id="profile-loading" role="status" aria-live="polite" aria-hidden="true">
        <div class="ca-loading-card">
            <i class="ph ph-spinner-gap" aria-hidden="true"></i>
            <span id="profile-loading-label">Processando imagem...</span>
        </div>
    </div>

    <header class="ca-hero">
        <div class="ca-hero-main">
            <span class="ca-hero-icon" aria-hidden="true">
                <i class="ph-duotone ph-user-circle"></i>
            </span>
            <div class="ca-hero-copy">
                <span class="ca-hero-eyebrow">Minha conta</span>
                <h1>Meu perfil</h1>
                <p>{{ $user->name }}@if($tenant) · {{ $tenant->name }}@endif</p>
            </div>
        </div>
        <div class="ca-hero-actions">
            <a class="ca-hero-btn" href="{{ route('security.index') }}">
                <i class="ph ph-shield-check" aria-hidden="true"></i>
                Segurança e acesso
            </a>
        </div>
    </header>

    @if(session('error'))
        <div class="ca-alert is-error" role="alert">
            <i class="ph-fill ph-warning-circle" aria-hidden="true"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    @if(session('success'))
        <div class="ca-alert is-success" role="status">
            <i class="ph-fill ph-check-circle" aria-hidden="true"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    <div class="ca-alert" id="profile-status" role="status" aria-live="polite" hidden>
        <i class="ph-fill ph-info" id="profile-status-icon" aria-hidden="true"></i>
        <span id="profile-status-message"></span>
    </div>

    <div class="ca-profile-grid">
        <section class="ca-card">
            <header class="ca-card-head">
                <div class="ca-card-heading">
                    <span class="ca-card-icon" aria-hidden="true">
                        <i class="ph-duotone ph-image"></i>
                    </span>
                    <div>
                        <h2>Foto de perfil</h2>
                        <p>Imagem exibida nos menus e registros.</p>
                    </div>
                </div>
            </header>

            <div class="ca-avatar-box">
                <div class="ca-avatar-wrap">
                    @if($user->avatar)
                        <img
                            id="avatar-preview"
                            class="ca-avatar"
                            src="{{ Storage::url($user->avatar) }}"
                            alt="Foto de {{ $user->name }}"
                        >
                    @else
                        <div
                            id="avatar-preview"
                            class="ca-avatar"
                            aria-label="Iniciais de {{ $user->name }}"
                        >
                            {{ mb_strtoupper(mb_substr($user->name, 0, 2)) }}
                        </div>
                    @endif

                    <label
                        for="avatar-upload"
                        class="ca-avatar-trigger"
                        aria-label="Alterar foto de perfil"
                        title="Alterar foto"
                    >
                        <i class="ph-fill ph-camera" aria-hidden="true"></i>
                    </label>
                </div>

                <p class="ca-profile-hint">
                    Selecione uma imagem JPG, PNG, WebP ou GIF (até 12 MB). Ela será otimizada e salva automaticamente em formato WebP.
                </p>

                <div class="ca-profile-actions">
                    <label for="avatar-upload" class="ca-btn">
                        <i class="ph ph-upload-simple" aria-hidden="true"></i>
                        Escolher imagem
                    </label>

                    @if($user->avatar)
                        <button type="button" class="ca-btn ca-btn--danger" id="open-remove-avatar">
                            <i class="ph ph-trash" aria-hidden="true"></i>
                            Remover foto
                        </button>
                    @endif
                </div>
            </div>

            <form
                id="profile-form"
                action="{{ route('profile.update', ['tenant' => $tenant->slug ?? '']) }}"
                method="POST"
                enctype="multipart/form-data"
                hidden
            >
                @csrf
                <input type="hidden" name="name" value="{{ $user->name }}">
                <input type="hidden" name="email" value="{{ $user->email }}">
                <input type="file" id="avatar-upload" name="avatar_raw" accept="image/jpeg,image/png,image/webp,image/gif">
                <input type="hidden" id="avatar-compressed" name="avatar">
            </form>
        </section>

        <section class="ca-card">
            <header class="ca-card-head">
                <div class="ca-card-heading">
                    <span class="ca-card-icon" data-tone="info" aria-hidden="true">
                        <i class="ph-duotone ph-identification-card"></i>
                    </span>
                    <div>
                        <h2>Dados da conta</h2>
                        <p>Informações vinculadas ao seu acesso no Sinorb.</p>
                    </div>
                </div>
            </header>

            <div class="ca-card-body">
                <div class="ca-detail-list">
                    <article class="ca-detail">
                        <span class="ca-detail-icon" aria-hidden="true">
                            <i class="ph-duotone ph-user"></i>
                        </span>
                        <div class="ca-detail-copy">
                            <span>Nome</span>
                            <strong>{{ $user->name }}</strong>
                        </div>
                    </article>

                    <article class="ca-detail">
                        <span class="ca-detail-icon" aria-hidden="true">
                            <i class="ph-duotone ph-envelope-simple"></i>
                        </span>
                        <div class="ca-detail-copy">
                            <span>E-mail</span>
                            <strong>{{ $user->email }}</strong>
                        </div>
                    </article>

                    @if($tenant)
                        <article class="ca-detail">
                            <span class="ca-detail-icon" aria-hidden="true">
                                <i class="ph-duotone ph-buildings"></i>
                            </span>
                            <div class="ca-detail-copy">
                                <span>Organização atual</span>
                                <strong>{{ $tenant->name }}</strong>
                            </div>
                        </article>
                    @endif

                    @if($tenants->isNotEmpty())
                        <article class="ca-detail">
                            <span class="ca-detail-icon" aria-hidden="true">
                                <i class="ph-duotone ph-circles-three-plus"></i>
                            </span>
                            <div class="ca-detail-copy">
                                <span>Organizações vinculadas ({{ $tenants->count() }})</span>
                                <div class="ca-tenant-chips">
                                    @foreach($tenants as $linkedTenant)
                                        <span @class(['ca-badge', 'is-neutral' => !$tenant || $linkedTenant->id !== $tenant->id])>
                                            {{ $linkedTenant->name }}
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        </article>
                    @endif

                    <div class="ca-note">
                        <i class="ph ph-lock-key" aria-hidden="true"></i>
                        <span>Nome e e-mail são dados protegidos da conta. Alterações administrativas devem ser solicitadas à equipe autorizada da organização.</span>
                    </div>
                </div>
            </div>

            <footer class="ca-card-foot">
                <a href="{{ route('security.index') }}" class="ca-btn ca-btn--secondary">
                    <i class="ph ph-key" aria-hidden="true"></i>
                    Segurança e acesso
                </a>
                @if($tenant)
                    <a href="{{ route('wallet.show', ['tenant' => $tenant->slug]) }}" class="ca-btn ca-btn--secondary">
                        <i class="ph ph-identification-card" aria-hidden="true"></i>
                        Minha carteirinha
                    </a>
                @endif
                <a href="{{ url('/') }}" class="ca-btn">
                    <i class="ph ph-arrow-left" aria-hidden="true"></i>
                    Voltar ao sistema
                </a>
            </footer>
        </section>

        <section class="ca-card ca-prefs-card" aria-labelledby="profile-prefs-title">
            <header class="ca-card-head">
                <div class="ca-card-heading">
                    <span class="ca-card-icon" aria-hidden="true">
                        <i class="ph-duotone ph-sliders-horizontal"></i>
                    </span>
                    <div>
                        <h2 id="profile-prefs-title">Preferências do aplicativo</h2>
                        <p>Aparência, teclado, arquivos e sessão.</p>
                    </div>
                </div>
            </header>

            <div class="ca-card-body">
                <div class="ca-pref-list">
                    <div class="ca-pref-row">
                        <span class="ca-detail-icon" aria-hidden="true">
                            <i class="ph ph-moon" data-sgc-theme-icon></i>
                        </span>
                        <div class="ca-pref-copy">
                            <strong>Modo escuro</strong>
                            <span>Alterna entre a aparência clara e escura do Sinorb.</span>
                            <small class="ca-pref-state" data-sgc-theme-state>Desativado</small>
                        </div>
                        <button
                            type="button"
                            role="switch"
                            class="ca-theme-switch"
                            data-sgc-theme-toggle
                            aria-checked="false"
                            aria-pressed="false"
                            aria-label="Ativar tema escuro"
                        >
                            <span class="ca-theme-switch__thumb" aria-hidden="true"></span>
                        </button>
                    </div>

                    @if(config('sgc_keyboard.enabled'))
                        <button type="button" class="ca-pref-row is-action" data-sgc-keyboard-prefs-toggle>
                            <span class="ca-detail-icon" aria-hidden="true">
                                <i class="ph-duotone ph-keyboard"></i>
                            </span>
                            <div class="ca-pref-copy">
                                <strong>Teclado inteligente SGC</strong>
                                <span data-sgc-keyboard-mode-label>Automático · Sugestões e calculadora</span>
                            </div>
                            <i class="ph ph-caret-right ca-pref-arrow" aria-hidden="true"></i>
                        </button>
                    @endif

                    <button type="button" class="ca-pref-row is-action" data-sgc-native-files hidden>
                        <span class="ca-detail-icon" aria-hidden="true">
                            <i class="ph-duotone ph-folder-open"></i>
                        </span>
                        <div class="ca-pref-copy">
                            <strong>Meus arquivos baixados</strong>
                            <span>Relatórios, comprovantes e PDFs salvos no aparelho.</span>
                        </div>
                        <i class="ph ph-caret-right ca-pref-arrow" aria-hidden="true"></i>
                    </button>

                    <a href="{{ route('tenant.select') }}" class="ca-pref-row is-action">
                        <span class="ca-detail-icon" aria-hidden="true">
                            <i class="ph-duotone ph-arrows-left-right"></i>
                        </span>
                        <div class="ca-pref-copy">
                            <strong>Trocar organização</strong>
                            <span>Alternar entre as organizações vinculadas à sua conta.</span>
                        </div>
                        <i class="ph ph-caret-right ca-pref-arrow" aria-hidden="true"></i>
                    </a>

                    <form
                        action="{{ route('logout') }}"
                        method="POST"
                        class="ca-pref-logout"
                        onsubmit="try { localStorage.setItem('sgc-provider-offline-signed-out', '1') } catch {}"
                    >
                        @csrf
                        <button type="submit" class="ca-pref-row is-action is-danger">
                            <span class="ca-detail-icon is-danger" aria-hidden="true">
                                <i class="ph-duotone ph-sign-out"></i>
                            </span>
                            <div class="ca-pref-copy">
                                <strong>Sair</strong>
                                <span>Encerrar esta sessão neste dispositivo.</span>
                            </div>
                            <i class="ph ph-caret-right ca-pref-arrow" aria-hidden="true"></i>
                        </button>
                    </form>
                </div>
            </div>
        </section>
    </div>
</div>

@if($user->avatar)
    <dialog class="ca-dialog" id="remove-avatar-dialog" aria-labelledby="remove-avatar-title">
        <div class="ca-dialog-panel is-danger">
            <header class="ca-dialog-head">
                <span class="ca-dialog-icon" aria-hidden="true">
                    <i class="ph-duotone ph-trash"></i>
                </span>
                <div>
                    <h2 id="remove-avatar-title">Remover foto</h2>
                    <p>Confirme a remoção da foto atual.</p>
                </div>
                <button type="button" class="ca-dialog-close" id="close-remove-avatar" data-back-close aria-label="Fechar">
                    <i class="ph ph-x" aria-hidden="true"></i>
                </button>
            </header>
            <div class="ca-dialog-body">
                A foto será removida do seu perfil e suas iniciais voltarão a ser exibidas. Esta ação não altera os demais dados da conta.
            </div>
            <footer class="ca-dialog-actions">
                <button type="button" class="ca-btn ca-btn--secondary" id="cancel-remove-avatar">Cancelar</button>
                <form action="{{ route('profile.remove-avatar', ['tenant' => $tenant->slug ?? '']) }}" method="POST" id="remove-avatar-form">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="ca-btn ca-btn--danger-solid">
                        <i class="ph ph-trash" aria-hidden="true"></i>
                        Remover foto
                    </button>
                </form>
            </footer>
        </div>
    </dialog>
@endif
@endsection

@push('scripts')
<script>
(() => {
    const avatarUpload = document.getElementById('avatar-upload');
    let avatarPreview = document.getElementById('avatar-preview');
    const avatarCompressed = document.getElementById('avatar-compressed');
    const profileForm = document.getElementById('profile-form');
    const loading = document.getElementById('profile-loading');
    const loadingLabel = document.getElementById('profile-loading-label');
    const statusBox = document.getElementById('profile-status');
    const statusIcon = document.getElementById('profile-status-icon');
    const statusMessage = document.getElementById('profile-status-message');
    const removeDialog = document.getElementById('remove-avatar-dialog');

    function busy(value, label = 'Processando imagem...') {
        loading?.classList.toggle('show', value);
        loading?.setAttribute('aria-hidden', value ? 'false' : 'true');
        if (loadingLabel) loadingLabel.textContent = label;
    }

    function showStatus(message, type = 'error') {
        if (!statusBox || !statusMessage || !statusIcon) return;
        statusBox.hidden = false;
        statusBox.className = `ca-alert ${type === 'success' ? 'is-success' : 'is-error'}`;
        statusIcon.className = type === 'success' ? 'ph-fill ph-check-circle' : 'ph-fill ph-warning-circle';
        statusMessage.textContent = message || 'Não foi possível concluir a operação.';
        statusBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function setPreviewProcessing(value) {
        avatarPreview?.classList.toggle('is-processing', value);
    }

    function validateImage(file) {
        const acceptedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!acceptedTypes.includes(file.type)) {
            throw new Error('Selecione uma imagem JPG, PNG, WebP ou GIF.');
        }
        if (file.size > 12 * 1024 * 1024) {
            throw new Error('A imagem deve ter no máximo 12 MB.');
        }
    }

    function loadImage(file) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.addEventListener('load', (event) => {
                const image = new Image();
                image.addEventListener('load', () => resolve(image), { once: true });
                image.addEventListener('error', () => reject(new Error('Não foi possível abrir a imagem.')), { once: true });
                image.src = event.target.result;
            }, { once: true });
            reader.addEventListener('error', () => reject(new Error('Não foi possível ler o arquivo.')), { once: true });
            reader.readAsDataURL(file);
        });
    }

    async function compressImageToWebP(file) {
        const image = await loadImage(file);
        const maxSize = 800;
        let width = image.naturalWidth;
        let height = image.naturalHeight;
        if (!width || !height) throw new Error('A imagem selecionada não possui dimensões válidas.');

        const ratio = Math.min(1, maxSize / Math.max(width, height));
        width = Math.max(1, Math.round(width * ratio));
        height = Math.max(1, Math.round(height * ratio));

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const context = canvas.getContext('2d', { alpha: false });
        if (!context) throw new Error('O navegador não conseguiu processar a imagem.');

        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, width, height);
        context.drawImage(image, 0, 0, width, height);

        return new Promise((resolve, reject) => {
            canvas.toBlob(
                (blob) => blob ? resolve(blob) : reject(new Error('Não foi possível converter a imagem.')),
                'image/webp',
                .84
            );
        });
    }

    function blobToDataUrl(blob) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.addEventListener('load', () => resolve(reader.result), { once: true });
            reader.addEventListener('error', () => reject(new Error('Não foi possível preparar a imagem.')), { once: true });
            reader.readAsDataURL(blob);
        });
    }

    function updateAvatarPreview(dataUrl) {
        if (!avatarPreview) return;
        if (avatarPreview.tagName === 'IMG') {
            avatarPreview.src = dataUrl;
            avatarPreview.classList.remove('is-processing');
            return;
        }
        const newImage = document.createElement('img');
        newImage.id = 'avatar-preview';
        newImage.className = 'ca-avatar';
        newImage.src = dataUrl;
        newImage.alt = @json('Foto de ' . $user->name);
        avatarPreview.replaceWith(newImage);
        avatarPreview = newImage;
    }

    avatarUpload?.addEventListener('change', async (event) => {
        const file = event.target.files?.[0];
        if (!file) return;
        busy(true);
        setPreviewProcessing(true);
        try {
            validateImage(file);
            const compressedBlob = await compressImageToWebP(file);
            const dataUrl = await blobToDataUrl(compressedBlob);
            updateAvatarPreview(dataUrl);
            avatarCompressed.value = dataUrl;
            busy(true, 'Salvando foto de perfil...');
            if (typeof profileForm.requestSubmit === 'function') profileForm.requestSubmit();
            else profileForm.submit();
        } catch (error) {
            busy(false);
            setPreviewProcessing(false);
            avatarUpload.value = '';
            showStatus(error.message || 'Não foi possível processar a imagem.', 'error');
        }
    });

    document.getElementById('open-remove-avatar')?.addEventListener('click', () => removeDialog?.showModal());
    document.getElementById('close-remove-avatar')?.addEventListener('click', () => removeDialog?.close());
    document.getElementById('cancel-remove-avatar')?.addEventListener('click', () => removeDialog?.close());
    removeDialog?.addEventListener('click', (event) => {
        if (event.target === removeDialog) removeDialog.close();
    });
    document.getElementById('remove-avatar-form')?.addEventListener('submit', () => {
        busy(true, 'Removendo foto de perfil...');
    });
})();
</script>
@endpush
