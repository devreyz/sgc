(() => {
    const byId = id => document.getElementById(id);
    const endpoint = new URL(byId('mcp-sandbox').dataset.endpoint, window.location.origin);
    const token = byId('mcp-token');
    const projects = byId('mcp-project');
    const discover = byId('mcp-discover');
    const read = byId('mcp-read');
    const status = byId('mcp-status');
    let version;
    let requestId = 0;

    byId('mcp-url').value = endpoint.href;
    byId('mcp-copy').addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(endpoint.href);
            status.textContent = 'URL copiada.';
        } catch {
            byId('mcp-url').select();
            status.textContent = 'Selecione e copie a URL.';
        }
    });
    window.addEventListener('pagehide', () => { token.value = ''; });

    async function send(method, params, notification = false) {
        const headers = {
            'Content-Type': 'application/json',
            Accept: 'application/json, text/event-stream',
            Authorization: 'Bearer ' + token.value.trim(),
        };
        if (version) headers['MCP-Protocol-Version'] = version;
        const body = { jsonrpc: '2.0', method, params };
        if (!notification) body.id = ++requestId;
        const response = await fetch(endpoint, {
            method: 'POST', headers, body: JSON.stringify(body),
            credentials: 'omit', cache: 'no-store', redirect: 'error',
        });
        if (response.status === 401) throw new Error('Token de teste inválido.');
        if (response.status === 429) throw new Error('Limite de consultas atingido. Aguarde e tente novamente.');
        if (!response.ok) throw new Error('Falha no transporte MCP (HTTP ' + response.status + ').');
        if (notification) return;
        const result = await response.json();
        if (result.error || result.result?.isError) throw new Error('A consulta foi recusada pelo servidor.');
        return result.result;
    }

    async function run(action) {
        discover.disabled = read.disabled = true;
        status.textContent = 'Consultando…';
        try {
            byId('mcp-result').textContent = JSON.stringify(await action(), null, 2);
            byId('mcp-output').hidden = false;
            status.textContent = 'Consulta concluída.';
        } catch (error) {
            byId('mcp-output').hidden = true;
            status.textContent = error.message;
        } finally {
            discover.disabled = false;
            projects.disabled = read.disabled = projects.options.length === 0;
        }
    }

    discover.addEventListener('click', () => run(async () => {
        projects.replaceChildren();
        version = null;
        const initialized = await send('initialize', {
            protocolVersion: '2025-11-25', capabilities: {},
            clientInfo: { name: 'sgc-sandbox-panel', version: '1.0.0' },
        });
        version = initialized.protocolVersion;
        await send('notifications/initialized', {}, true);
        const { tools } = await send('tools/list', {});
        const result = await send('tools/call', { name: 'list_demo_projects', arguments: {} });
        for (const project of result.structuredContent.projects) {
            projects.add(new Option(project.name, project.id));
        }
        return { tools: tools.map(tool => tool.name), ...result.structuredContent };
    }));

    read.addEventListener('click', () => run(async () => {
        const result = await send('tools/call', {
            name: 'get_demo_project_overview', arguments: { project_id: projects.value },
        });
        return result.structuredContent;
    }));
})();
