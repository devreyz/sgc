@php
    $messages = [
        401 => ['Entre para continuar', 'O acesso a esta página exige uma sessão ativa.'],
        402 => ['Acesso condicionado a pagamento', 'Verifique a situação da sua organização para continuar.'],
        403 => ['Acesso restrito', 'Sua conta não tem permissão para acessar esta página.'],
        404 => ['Página não encontrada', 'O endereço pode ter mudado ou a página pode ter sido removida.'],
        405 => ['Operação indisponível neste endereço', 'Volte à página de origem e use a ação indicada na tela.'],
        408 => ['A solicitação demorou demais', 'Reabra a página e tente novamente.'],
        409 => ['Os dados mudaram', 'Abra novamente o registro para conferir a versão mais recente.'],
        410 => ['Esta página foi removida', 'Volte ao início para encontrar as opções disponíveis.'],
        413 => ['O arquivo ou envio é muito grande', 'Reduza o tamanho do envio e tente novamente.'],
        415 => ['Formato não aceito', 'Confira os formatos permitidos na página de origem.'],
        419 => ['Sua sessão expirou', 'Abra uma nova sessão antes de continuar.'],
        422 => ['Confira os dados informados', 'Revise as informações na página de origem antes de enviar novamente.'],
        423 => ['Acesso temporariamente bloqueado', 'Volte à página de origem e confira se há uma confirmação pendente.'],
        429 => ['Muitas solicitações seguidas', 'Espere um momento antes de tentar novamente.'],
        451 => ['Conteúdo indisponível', 'O acesso a este conteúdo está restrito por exigência legal.'],
        500 => ['Ocorreu um erro no servidor', 'Não conseguimos concluir a operação. Se você estava salvando algo, confira o registro antes de tentar novamente.'],
        502 => ['O serviço não respondeu corretamente', 'Aguarde um momento antes de voltar ao Sinorb.'],
        503 => ['Serviço temporariamente indisponível', 'O Sinorb pode estar em manutenção. Tente acessar novamente em alguns instantes.'],
        504 => ['O serviço demorou a responder', 'Se você estava salvando algo, confira o registro antes de tentar novamente.'],
    ];
    [$defaultHeading, $defaultDescription] = $messages[$status] ?? ($status >= 500
        ? $messages[500]
        : ['Não foi possível abrir esta página', 'Volte ao início ou confira o endereço informado.']);
    $exceptionMessage = (isset($exception) && in_array($status, [403, 409, 422, 423, 429], true))
        ? trim((string) $exception->getMessage())
        : '';
    $heading ??= $defaultHeading;
    $description ??= ($exceptionMessage !== '' ? $exceptionMessage : $defaultDescription);
    $needsLogin = in_array($status, [401, 419], true);
@endphp
<!doctype html>
<html lang="pt-BR" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#173c2e">
    <title>{{ $heading }} · Sinorb</title>
    <link rel="icon" href="/assets/favicon.ico">
    <link rel="stylesheet" href="/assets/campo-errors.css?v=2">
    @include('components.campo-public-theme')
</head>
<body class="campo-error-page">
    <main class="campo-error-layout" aria-labelledby="campo-error-title">
        <div class="campo-error-art" aria-hidden="true">
            <div class="campo-error-brand">
                <x-sinorb variant="noturno" width="112" />
            </div>
            <div class="campo-error-lines"></div>
            <span class="campo-error-number">{{ $status }}</span>
        </div>
        <section class="campo-error-copy">
            <div class="campo-error-top">
                <p class="campo-error-code">Erro {{ $status }}</p>
                @include('components.campo-public-toggle')
            </div>
            <h1 id="campo-error-title">{{ $heading }}</h1>
            <p class="campo-error-description">{{ $description }}</p>
            <div class="campo-error-actions">
                @if ($needsLogin)
                    <a class="campo-error-button" href="/login">Entrar no Sinorb</a>
                    <a class="campo-error-secondary" href="/">Ir para o início</a>
                @else
                    <a class="campo-error-button" href="/">Voltar ao início</a>
                @endif
            </div>
        </section>
    </main>
</body>
</html>
