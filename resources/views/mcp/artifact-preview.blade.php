<!DOCTYPE html>
<html lang="pt-BR" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="theme-color" content="#173c2e">
    <title>{{ $state === 'ready' ? $title : 'Prévia indisponível' }} · Sinorb</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/regular/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/duotone/style.css">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        :root {
            --bg: #f4f4ef;
            --surface: #fffefb;
            --soft: #eef4f0;
            --border: #d9e0d7;
            --text: #163024;
            --muted: #526b5e;
            --primary: #173c2e;
            --primary-hover: #214d3a;
            --accent: #d9f172;
            --accent-text: #1d2d1d;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100dvh;
            font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: var(--text);
            background: radial-gradient(circle at top right, #e5efe7 0%, var(--bg) 52%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .card {
            width: 100%;
            max-width: 520px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 28px 24px;
            box-shadow: 0 20px 44px -26px rgba(23, 60, 46, 0.28);
        }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            font-weight: 700;
            color: var(--primary);
            background: var(--soft);
            border: 1px solid #c7d9cc;
            border-radius: 999px;
            padding: 5px 12px;
            margin-bottom: 14px;
        }
        h1 { margin: 0 0 8px; font-size: 21px; line-height: 1.25; }
        p { margin: 0 0 14px; color: var(--muted); font-size: 14px; line-height: 1.5; }
        .meta {
            background: #f6faf7;
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 14px;
            margin: 16px 0;
            font-size: 13px;
            display: grid;
            gap: 6px;
        }
        .meta strong { color: var(--primary); }
        .privacy {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            background: #eef6f0;
            border: 1px solid #c8dfd0;
            border-radius: 12px;
            padding: 12px;
            font-size: 12.5px;
            line-height: 1.45;
            color: #1f4d37;
            margin-bottom: 16px;
        }
        .privacy i { font-size: 18px; flex: none; margin-top: 1px; }
        .actions { display: grid; gap: 10px; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            min-height: 46px;
            border-radius: 12px;
            border: 1px solid var(--border);
            padding: 12px 16px;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            background: var(--soft);
            color: var(--primary);
            transition: background .15s ease, transform .12s ease;
        }
        .btn:hover { background: #e3eee6; }
        .btn-primary {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
        }
        .btn-primary:hover { background: var(--primary-hover); }
        .btn-app {
            background: var(--accent);
            border-color: #c5de5e;
            color: var(--accent-text);
        }
        .status {
            font-size: 13px;
            color: var(--muted);
            text-align: center;
            margin-top: 12px;
        }
        [hidden] { display: none !important; }
    </style>
</head>
<body>
    <main class="card">
        @if ($state === 'expired')
            <div class="badge"><i class="ph-duotone ph-clock-countdown" aria-hidden="true"></i> Link indisponível</div>
            <h1>Prévia expirada ou revogada</h1>
            <p>{{ $message }}</p>
            <p style="font-size:12.5px;">Por segurança, links temporários expiram rapidamente e os arquivos são removidos automaticamente do servidor.</p>
        @else
            <div class="badge"><i class="ph-duotone ph-shield-check" aria-hidden="true"></i> {{ $organizationName }}</div>
            <h1>{{ $title }}</h1>
            <p>Prévia temporária gerada para acesso seguro diretamente no seu dispositivo.</p>

            <div class="meta">
                <div><strong>Arquivo:</strong> {{ $filename }} ({{ number_format($sizeKb, 1, ',', '.') }} KB)</div>
                <div><strong>Pasta no app:</strong> SGC/{{ $documentPath }}</div>
                <div><strong>Expira em:</strong> {{ $expiresAt }} <span id="countdown"></span></div>
                <div><strong>Acessos restantes:</strong> {{ $remainingUses }}</div>
            </div>

            <div class="privacy">
                <i class="ph-duotone ph-lock-key" aria-hidden="true"></i>
                <span>Este documento não fica salvo nos servidores de agentes de IA. Ele é exibido diretamente no pré-visualizador do SGC e só é salvo se você optar por baixar no seu aparelho.</span>
            </div>

            <div class="actions">
                <a class="btn btn-app" id="openInAppBtn" href="{{ $androidIntentUrl }}" hidden data-sgc-pdf-browser data-sgc-no-navigation-loading>
                    <i class="ph-duotone ph-device-mobile" aria-hidden="true"></i> Abrir no aplicativo Sinorb
                </a>
                <button type="button" class="btn btn-primary" id="openPreviewBtn">
                    <i class="ph-duotone ph-eye" aria-hidden="true"></i> Abrir prévia do documento
                </button>
                <a class="btn" id="downloadBtn" href="{{ $fileDownloadUrl }}" download="{{ $filename }}" data-sgc-direct-download="true" data-sgc-pdf-browser data-sgc-no-navigation-loading>
                    <i class="ph-duotone ph-download-simple" aria-hidden="true"></i> Baixar PDF no dispositivo
                </a>
                <button type="button" class="btn" id="openFilesBtn" hidden data-sgc-native-files>
                    <i class="ph-duotone ph-folder-open" aria-hidden="true"></i> Meus arquivos baixados
                </button>
            </div>

            <p class="status" id="previewStatus">Preparando o pré-visualizador…</p>
        @endif
    </main>

    @if ($state === 'ready')
    <script>
        (function () {
            const config = {
                inlineUrl: @json($fileInlineUrl),
                downloadUrl: @json($fileDownloadUrl),
                fileName: @json($filename),
                title: @json($title),
                documentPath: @json($documentPath),
                expiresIso: @json($expiresIso),
            };

            const statusEl = document.getElementById('previewStatus');
            const openBtn = document.getElementById('openPreviewBtn');
            const openInAppBtn = document.getElementById('openInAppBtn');
            const openFilesBtn = document.getElementById('openFilesBtn');
            const downloadBtn = document.getElementById('downloadBtn');
            const countdownEl = document.getElementById('countdown');

            function syncPlatformButtons() {
                const isNative = Boolean(window.SgcPlatform?.nativeAndroid);
                const isAndroidBrowser = /Android/i.test(navigator.userAgent || '') && !isNative;
                if (openInAppBtn) openInAppBtn.hidden = !isAndroidBrowser;
                if (openFilesBtn) openFilesBtn.hidden = !isNative;
            }
            syncPlatformButtons();
            document.addEventListener('DOMContentLoaded', syncPlatformButtons);

            let cachedPdf = null;
            let opening = false;

            async function openPreview() {
                if (opening) return;
                opening = true;
                openBtn.disabled = true;
                statusEl.textContent = 'Carregando prévia segura…';
                try {
                    if (!window.SgcDocuments?.fetchPdf || !window.SgcDocuments?.openPdf) {
                        statusEl.textContent = 'Toque em "Baixar PDF no dispositivo" para abrir o arquivo.';
                        return;
                    }
                    if (!cachedPdf) {
                        cachedPdf = await window.SgcDocuments.fetchPdf(config.inlineUrl, config.title);
                    }
                    if (!cachedPdf) {
                        statusEl.textContent = 'Este link expirou ou atingiu o limite de acessos.';
                        return;
                    }
                    statusEl.textContent = 'Prévia pronta. Você pode baixar, imprimir ou compartilhar pelo visualizador.';
                    await window.SgcDocuments.openPdf(cachedPdf.blob, cachedPdf.fileName || config.fileName, cachedPdf.title || config.title, {
                        relativePath: cachedPdf.relativePath || config.documentPath,
                        origin: cachedPdf.origin || 'generated',
                    });
                } catch (err) {
                    statusEl.textContent = err?.message || 'Não foi possível abrir a prévia. Tente baixar diretamente no dispositivo.';
                } finally {
                    opening = false;
                    openBtn.disabled = false;
                }
            }

            openBtn.addEventListener('click', openPreview);

            if (downloadBtn) {
                downloadBtn.addEventListener('click', async function (event) {
                    if (!window.SgcPlatform?.nativeAndroid) return;
                    event.preventDefault();
                    statusEl.textContent = 'Salvando no dispositivo…';
                    try {
                        if (!cachedPdf) {
                            cachedPdf = await window.SgcDocuments.fetchPdf(config.inlineUrl, config.title);
                        }
                        if (!cachedPdf) throw new Error('Link expirado ou indisponível.');
                        await window.SgcDocuments.downloadPdf(cachedPdf.blob, cachedPdf.fileName || config.fileName, {
                            title: cachedPdf.title || config.title,
                            relativePath: cachedPdf.relativePath || config.documentPath,
                        });
                        statusEl.textContent = 'Salvo em SGC/' + (cachedPdf.relativePath || config.documentPath) + '. Confira a notificação para abrir.';
                    } catch (err) {
                        statusEl.textContent = err?.message || 'Falha ao salvar o arquivo.';
                    }
                });
            }

            function updateCountdown() {
                if (!config.expiresIso || !countdownEl) return;
                const diffSec = Math.max(0, Math.floor((new Date(config.expiresIso).getTime() - Date.now()) / 1000));
                if (diffSec <= 0) {
                    countdownEl.textContent = '(expirado)';
                    return;
                }
                const m = Math.floor(diffSec / 60);
                const s = String(diffSec % 60).padStart(2, '0');
                countdownEl.textContent = '(' + m + ':' + s + ' restantes)';
            }
            updateCountdown();
            setInterval(updateCountdown, 1000);

            window.addEventListener('load', () => {
                setTimeout(openPreview, 120);
            });
        })();
    </script>
    @endif
</body>
</html>
