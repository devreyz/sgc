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
    @include('components.campo-public-theme')
    @include('components.campo-public-style')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        :root {
            --bg: #f4f6f1;
            --surface: #fffefb;
            --soft: #eff5f0;
            --border: #dce5dd;
            --text: #14261e;
            --muted: #53685e;
            --primary-a: #165b42;
            --primary-b: #0f3f2e;
            --primary-hover: #1b6c4f;
            --accent-border: #b8d8c6;
            --ring: rgb(22 121 86 / .26);
            --shadow: 0 24px 60px rgb(15 41 31 / .085), 0 2px 8px rgb(15 41 31 / .03);
        }
        html[data-theme="dark"] {
            color-scheme: dark;
            --bg: #0f1514;
            --surface: #161f1e;
            --soft: #1d2926;
            --border: #2a3a35;
            --text: #eef5f1;
            --muted: #9eb3aa;
            --primary-a: #1f7a57;
            --primary-b: #14563d;
            --primary-hover: #258d65;
            --accent-border: #2d5547;
            --ring: rgb(74 202 146 / .32);
            --shadow: 0 26px 64px rgb(0 0 0 / .42);
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100dvh;
            font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: var(--text);
            background: radial-gradient(circle at 0% 0%, rgb(121 184 153 / .2), transparent 45%), radial-gradient(circle at 100% 100%, rgb(207 232 102 / .12), transparent 45%), var(--bg);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .card {
            position: relative;
            overflow: hidden;
            width: 100%;
            max-width: 520px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 24px;
            padding: 28px 24px;
            box-shadow: var(--shadow);
        }
        .card::before {
            position: absolute;
            top: 0;
            right: 0;
            left: 0;
            height: 3px;
            background: linear-gradient(90deg, #173c2e 0%, #165b42 62%, #cfe866 100%);
            content: "";
        }
        .brand-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 11.5px;
            font-weight: 700;
            color: var(--primary-a);
            background: var(--soft);
            border: 1px solid var(--accent-border);
            border-radius: 999px;
            padding: 5px 12px;
        }
        html[data-theme="dark"] .badge { color: #8dd0a3; }
        h1 { margin: 0 0 8px; font-size: 21px; line-height: 1.25; }
        p { margin: 0 0 14px; color: var(--muted); font-size: 14px; line-height: 1.5; }
        .meta {
            background: var(--soft);
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 14px;
            margin: 16px 0;
            font-size: 13px;
            display: grid;
            gap: 6px;
        }
        .meta strong { color: var(--primary-a); }
        html[data-theme="dark"] .meta strong { color: #cfe866; }
        .privacy {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            background: var(--soft);
            border: 1px solid var(--accent-border);
            border-radius: 14px;
            padding: 12px;
            font-size: 12.5px;
            line-height: 1.45;
            color: var(--text);
            margin-bottom: 16px;
        }
        .privacy i { font-size: 18px; flex: none; margin-top: 1px; color: var(--primary-a); }
        html[data-theme="dark"] .privacy i { color: #65d49c; }
        .actions { display: grid; gap: 10px; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            min-height: 48px;
            border-radius: 14px;
            border: 1px solid var(--border);
            padding: 12px 16px;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            background: var(--soft);
            color: var(--text);
            transition: background .15s ease, border-color .15s ease, transform .15s ease, box-shadow .15s ease;
        }
        .btn:hover { border-color: var(--accent-border); transform: translateY(-1px); }
        .btn:focus-visible { outline: none !important; box-shadow: 0 0 0 3px var(--ring); }
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-a) 0%, var(--primary-b) 100%);
            border-color: transparent;
            color: #fff;
            box-shadow: 0 10px 24px rgb(15 63 46 / .2);
        }
        .btn-primary:hover { background: linear-gradient(135deg, var(--primary-hover) 0%, var(--primary-a) 100%); border-color: transparent; }
        .btn-app {
            background: #cfe866;
            border-color: #bfd958;
            color: #173c2e;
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
            <div class="brand-row">
                <x-sinorb-wordmark width="98" />
                <div class="badge"><i class="ph-duotone ph-clock-countdown" aria-hidden="true"></i> Link indisponível</div>
            </div>
            <h1>Prévia expirada ou revogada</h1>
            <p>{{ $message }}</p>
            <p style="font-size:12.5px;">Por segurança, links temporários expiram rapidamente e os arquivos são removidos automaticamente do servidor.</p>
        @else
            <div class="brand-row">
                <x-sinorb-wordmark width="98" />
                <div class="badge"><i class="ph-duotone ph-shield-check" aria-hidden="true"></i> {{ $organizationName }}</div>
            </div>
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
