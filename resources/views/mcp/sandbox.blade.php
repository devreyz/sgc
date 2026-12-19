<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ambiente de teste MCP · Sinorb</title>
    @if(is_file(public_path('build/manifest.json')) && ! is_file(public_path('hot')))
        @vite('resources/css/app.css')
    @endif
    <script src="{{ asset('assets/mcp-sandbox.js') }}" nonce="{{ $nonce }}" defer></script>
    @include('partials.campo-lume')
</head>
<body class="min-h-screen bg-stone-50 px-4 py-10 text-stone-900 dark:bg-stone-950 dark:text-stone-100">
    <main id="mcp-sandbox" data-endpoint="{{ route('mcp.sandbox', absolute: false) }}" class="mx-auto max-w-3xl space-y-6">
        <header>
            <p class="text-sm font-semibold text-emerald-700 dark:text-emerald-400">Sinorb · Integrações</p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight">Ambiente de teste MCP</h1>
            <p class="mt-2 text-sm text-stone-600 dark:text-stone-300">Consulte projetos, entregas e distribuições fictícias. A área funciona somente em leitura.</p>
        </header>
        <section class="space-y-4 rounded-2xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900" aria-label="Conexão MCP">
            <label for="mcp-url" class="block text-sm font-medium">URL do servidor</label>
            <div class="flex flex-wrap gap-2">
                <input id="mcp-url" readonly class="min-w-0 flex-1 rounded-lg border border-stone-300 bg-transparent p-2 text-sm">
                <button id="mcp-copy" type="button" class="rounded-lg border border-stone-300 px-3 py-2 text-sm">Copiar URL</button>
            </div>
            <label for="mcp-token" class="block text-sm font-medium">Token de teste</label>
            <input id="mcp-token" type="password" autocomplete="off" spellcheck="false" maxlength="64" class="w-full rounded-lg border border-stone-300 bg-transparent p-2">
            <div class="flex flex-wrap gap-2">
                <button id="mcp-discover" type="button" class="rounded-lg bg-emerald-800 px-4 py-2 text-sm font-semibold text-white">Testar e listar projetos</button>
                <select id="mcp-project" disabled aria-label="Projeto fictício" class="rounded-lg border border-stone-300 bg-transparent p-2 text-sm"></select>
                <button id="mcp-read" disabled type="button" class="rounded-lg border border-stone-300 px-3 py-2 text-sm disabled:opacity-50">Consultar projeto</button>
            </div>
            <p id="mcp-status" role="status" aria-live="polite" class="text-sm"></p>
        </section>
        <section id="mcp-output" hidden aria-label="Resultado da consulta" class="rounded-2xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900">
            <h2 class="text-base font-semibold">Resultado</h2>
            <pre id="mcp-result" class="mt-3 overflow-auto whitespace-pre-wrap break-words text-xs"></pre>
        </section>
    </main>
</body>
</html>
