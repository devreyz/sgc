<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>Enviar comprovante · SGC</title>
    <style>
        :root {
            --bg-top: #eef6f0;
            --bg-bottom: #f7faf8;
            --card: #ffffff;
            --border: #d7e5db;
            --text: #163024;
            --muted: #526b5e;
            --emerald: #1f6f4a;
            --emerald-hover: #18583b;
            --accent-bg: #e7f3ec;
            --danger-bg: #fef2f2;
            --danger-border: #fecaca;
            --danger-text: #991b1b;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, sans-serif;
            color: var(--text);
            background: linear-gradient(160deg, var(--bg-top) 0%, var(--bg-bottom) 65%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .card {
            width: 100%;
            max-width: 460px;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 28px 24px;
            box-shadow: 0 18px 42px -24px rgba(22, 48, 36, 0.25);
        }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 12px;
            font-weight: 600;
            color: var(--emerald);
            background: var(--accent-bg);
            border: 1px solid #c6e1d1;
            border-radius: 999px;
            padding: 5px 12px;
            margin-bottom: 14px;
        }
        h1 {
            font-size: 22px;
            line-height: 1.25;
            margin: 0 0 8px;
            font-weight: 700;
        }
        p {
            margin: 0 0 16px;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.5;
        }
        .meta {
            background: #f5faf7;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 12px 14px;
            margin-bottom: 18px;
            font-size: 13px;
            color: var(--text);
        }
        .meta div + div { margin-top: 6px; }
        .meta strong { color: var(--emerald); }
        .dropzone {
            display: block;
            border: 2px dashed #9fc5b0;
            border-radius: 14px;
            padding: 22px 16px;
            text-align: center;
            cursor: pointer;
            background: #fafdfb;
            transition: border-color .15s ease, background .15s ease;
            margin-bottom: 16px;
        }
        .dropzone:hover { border-color: var(--emerald); background: #f2f9f5; }
        .dropzone input[type="file"] {
            position: absolute;
            width: 1px;
            height: 1px;
            overflow: hidden;
            clip: rect(0 0 0 0);
        }
        .dropzone-title { font-weight: 600; font-size: 15px; color: var(--text); margin-bottom: 4px; }
        .dropzone-hint { font-size: 12px; color: var(--muted); }
        .preview {
            display: none;
            margin-top: 12px;
            border-radius: 10px;
            overflow: hidden;
            border: 1px solid var(--border);
            background: #fff;
        }
        .preview img { width: 100%; max-height: 220px; object-fit: contain; display: block; }
        .file-name { font-size: 13px; font-weight: 600; color: var(--emerald); margin-top: 10px; word-break: break-word; }
        .alert {
            background: var(--danger-bg);
            border: 1px solid var(--danger-border);
            color: var(--danger-text);
            border-radius: 12px;
            padding: 12px 14px;
            font-size: 13px;
            margin-bottom: 16px;
        }
        button {
            width: 100%;
            border: 0;
            border-radius: 12px;
            background: var(--emerald);
            color: #fff;
            font-size: 15px;
            font-weight: 600;
            padding: 13px 16px;
            cursor: pointer;
            transition: background .15s ease;
        }
        button:hover { background: var(--emerald-hover); }
        button:disabled { opacity: 0.65; cursor: not-allowed; }
        .success-icon {
            width: 56px;
            height: 56px;
            border-radius: 999px;
            background: var(--accent-bg);
            color: var(--emerald);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 14px;
        }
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
            <div class="success-icon">✓</div>
            <div class="badge">Envio concluído</div>
            <h1>Comprovante enviado com sucesso!</h1>
            <p>O arquivo <strong>{{ $filename ?? 'comprovante' }}</strong> foi anexado com segurança em <strong>{{ $organizationName }}</strong> ({{ $title }}).</p>
            <p>Você já pode fechar esta página e voltar para a conversa com o assistente.</p>
        @elseif ($state === 'expired' || $state === 'error')
            <div class="badge">Link indisponível</div>
            <h1>Não foi possível continuar</h1>
            <p>{{ $message }}</p>
        @else
            <div class="badge">SGC · Envio seguro</div>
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
