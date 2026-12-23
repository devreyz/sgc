<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>Enviar comprovante · Sinorb</title>
    @include('components.campo-public-theme')
    @include('components.campo-public-style')
    <style>
        :root {
            --bg: #f4f6f1;
            --card: #fffefb;
            --soft: #eff5f0;
            --border: #dce5dd;
            --text: #14261e;
            --muted: #53685e;
            --emerald-a: #165b42;
            --emerald-b: #0f3f2e;
            --emerald-hover: #1b6c4f;
            --accent-border: #b8d8c6;
            --ring: rgb(22 121 86 / .26);
            --danger-bg: #fef2f1;
            --danger-border: #f0c2be;
            --danger-text: #8f2a24;
            --shadow: 0 24px 60px rgb(15 41 31 / .085), 0 2px 8px rgb(15 41 31 / .03);
        }
        html[data-theme="dark"] {
            color-scheme: dark;
            --bg: #0f1514;
            --card: #161f1e;
            --soft: #1d2926;
            --border: #2a3a35;
            --text: #eef5f1;
            --muted: #9eb3aa;
            --emerald-a: #1f7a57;
            --emerald-b: #14563d;
            --emerald-hover: #258d65;
            --accent-border: #2d5547;
            --ring: rgb(74 202 146 / .32);
            --danger-bg: #2f1b19;
            --danger-border: #6b3430;
            --danger-text: #f4b7b2;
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
            max-width: 460px;
            background: var(--card);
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
            color: var(--emerald-a);
            background: var(--soft);
            border: 1px solid var(--accent-border);
            border-radius: 999px;
            padding: 5px 12px;
        }
        html[data-theme="dark"] .badge { color: #8dd0a3; }
        h1 {
            font-size: 22px;
            line-height: 1.25;
            margin: 0 0 8px;
            font-weight: 740;
        }
        p {
            margin: 0 0 16px;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.5;
        }
        .meta {
            background: var(--soft);
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 13px 14px;
            margin-bottom: 18px;
            font-size: 13px;
            color: var(--text);
        }
        .meta div + div { margin-top: 6px; }
        .meta strong { color: var(--emerald-a); }
        html[data-theme="dark"] .meta strong { color: #cfe866; }
        .dropzone {
            display: block;
            border: 2px dashed var(--accent-border);
            border-radius: 16px;
            padding: 22px 16px;
            text-align: center;
            cursor: pointer;
            background: var(--soft);
            transition: border-color .15s ease, background .15s ease;
            margin-bottom: 16px;
        }
        .dropzone:hover { border-color: var(--emerald-a); }
        .dropzone input[type="file"] {
            position: absolute;
            width: 1px;
            height: 1px;
            overflow: hidden;
            clip: rect(0 0 0 0);
        }
        .dropzone-title { font-weight: 680; font-size: 15px; color: var(--text); margin-bottom: 4px; }
        .dropzone-hint { font-size: 12px; color: var(--muted); }
        .preview {
            display: none;
            margin-top: 12px;
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid var(--border);
            background: var(--card);
        }
        .preview img { width: 100%; max-height: 220px; object-fit: contain; display: block; }
        .file-name { font-size: 13px; font-weight: 600; color: var(--emerald-a); margin-top: 10px; word-break: break-word; }
        html[data-theme="dark"] .file-name { color: #8dd0a3; }
        .alert {
            background: var(--danger-bg);
            border: 1px solid var(--danger-border);
            color: var(--danger-text);
            border-radius: 14px;
            padding: 12px 14px;
            font-size: 13px;
            margin-bottom: 16px;
        }
        button {
            width: 100%;
            min-height: 48px;
            border: 0;
            border-radius: 14px;
            background: linear-gradient(135deg, var(--emerald-a) 0%, var(--emerald-b) 100%);
            color: #fff;
            font-size: 15px;
            font-weight: 700;
            padding: 13px 16px;
            cursor: pointer;
            box-shadow: 0 10px 24px rgb(15 63 46 / .2);
            transition: background .15s ease, transform .15s ease;
        }
        button:hover { background: linear-gradient(135deg, var(--emerald-hover) 0%, var(--emerald-a) 100%); transform: translateY(-1px); }
        button:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
        button:disabled { opacity: 0.65; cursor: not-allowed; transform: none; }
        .success-icon {
            width: 56px;
            height: 56px;
            border-radius: 999px;
            background: var(--soft);
            border: 1px solid var(--accent-border);
            color: var(--emerald-a);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 14px;
        }
        html[data-theme="dark"] .success-icon { color: #8dd0a3; }
        .footer-note {
            margin-top: 16px;
            font-size: 12px;
            color: var(--muted);
            text-align: center;
        }
    </style>
</head>
<body>
    <main class="card">
        @if ($state === 'uploaded')
            <div class="brand-row">
                <x-sinorb-wordmark width="98" />
                <div class="badge">Envio concluído</div>
            </div>
            <div class="success-icon">✓</div>
            <h1>Comprovante enviado com sucesso!</h1>
            <p>O arquivo <strong>{{ $filename ?? 'comprovante' }}</strong> foi anexado com segurança em <strong>{{ $organizationName }}</strong> ({{ $title }}).</p>
            <p>Você já pode fechar esta página e voltar para a conversa com o assistente.</p>
        @elseif ($state === 'expired' || $state === 'error')
            <div class="brand-row">
                <x-sinorb-wordmark width="98" />
                <div class="badge">Link indisponível</div>
            </div>
            <h1>Não foi possível continuar</h1>
            <p>{{ $message }}</p>
        @else
            <div class="brand-row">
                <x-sinorb-wordmark width="98" />
                <div class="badge">Envio seguro</div>
            </div>
            <h1>Enviar comprovante</h1>
            <p>Selecione uma foto ou documento para anexar em <strong>{{ $organizationName }}</strong>.</p>

            <div class="meta">
                <div><strong>Destino:</strong> {{ $title }}</div>
                @if (! empty($metadata['order_number']))
                    <div><strong>Ordem de serviço:</strong> {{ $metadata['order_number'] }}</div>
                @endif
                @if (! empty($metadata['field_label']))
                    <div><strong>Campo:</strong> {{ $metadata['field_label'] }}</div>
                @endif
                @if (! empty($expiresAt))
                    <div><strong>Válido até:</strong> {{ $expiresAt }}</div>
                @endif
            </div>

            @if (! empty($errorMessage))
                <div class="alert">{{ $errorMessage }}</div>
            @endif

            <form method="POST" action="{{ $postUrl }}" enctype="multipart/form-data" id="uploadForm">
                @csrf
                <input type="hidden" name="confirm_mac" value="{{ $confirmMac }}">

                <label class="dropzone" for="fileInput">
                    <input type="file" id="fileInput" name="file" accept="{{ $accept }}" capture="environment" required>
                    <div class="dropzone-title">Toque para tirar foto ou escolher arquivo</div>
                    <div class="dropzone-hint">
                        {{ $allowPdf ? 'JPG, PNG, WebP ou PDF' : 'JPG, PNG ou WebP' }} · até {{ $maxMb }} MB · link de uso único
                    </div>
                    <div class="file-name" id="fileName"></div>
                    <div class="preview" id="previewBox"><img id="previewImg" alt="Prévia da foto"></div>
                </label>

                <button type="submit" id="submitBtn">Enviar comprovante</button>
            </form>

            <div class="footer-note">Este link é privado e será invalidado automaticamente após o envio.</div>
        @endif
    </main>

    @if ($state === 'form')
    <script>
        (function () {
            var input = document.getElementById('fileInput');
            var fileName = document.getElementById('fileName');
            var previewBox = document.getElementById('previewBox');
            var previewImg = document.getElementById('previewImg');
            var form = document.getElementById('uploadForm');
            var btn = document.getElementById('submitBtn');

            input.addEventListener('change', function () {
                var file = input.files && input.files[0];
                if (!file) {
                    fileName.textContent = '';
                    previewBox.style.display = 'none';
                    return;
                }
                fileName.textContent = file.name;
                if (file.type && file.type.indexOf('image/') === 0) {
                    var reader = new FileReader();
                    reader.onload = function (ev) {
                        previewImg.src = ev.target.result;
                        previewBox.style.display = 'block';
                    };
                    reader.readAsDataURL(file);
                } else {
                    previewBox.style.display = 'none';
                }
            });

            form.addEventListener('submit', function () {
                btn.disabled = true;
                btn.textContent = 'Enviando...';
            });
        })();
    </script>
    @endif
</body>
</html>
