<?php

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class McpSandboxTest extends TestCase
{
    private const ENDPOINT = '/mcp/sandbox';

    private const TOKEN = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'this-connection-must-not-exist',
            'cache.default' => 'database',
            'cache.stores.file' => ['driver' => 'array'],
            'mcp-sandbox.enabled' => true,
            'mcp-sandbox.token_sha256' => hash('sha256', self::TOKEN),
        ]);
    }

    public function test_default_off_and_invalid_configuration_hide_the_endpoint_and_panel(): void
    {
        config(['mcp-sandbox.enabled' => false]);
        $this->rpc('tools/list')->assertNotFound();
        $this->get('/integracoes/mcp-teste')->assertNotFound();

        config(['mcp-sandbox.enabled' => true, 'mcp-sandbox.token_sha256' => 'invalid']);
        $this->rpc('tools/list')->assertNotFound();
    }

    public function test_credentials_origin_and_transport_are_enforced(): void
    {
        $this->postJson(self::ENDPOINT, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer realm="SGC MCP Sandbox"');
        $this->rpc('tools/list', [], ['Origin' => 'https://other.example'])->assertForbidden();
        $this->postJson('http://different.example'.self::ENDPOINT, [], $this->tokenHeaders())->assertForbidden();
        $this->get('http://localhost'.self::ENDPOINT, $this->tokenHeaders())->assertStatus(405)->assertHeader('Allow', 'POST');

        config(['app.url' => 'https://sgc.example']);
        $this->postJson('https://wrong.example'.self::ENDPOINT, [], $this->tokenHeaders())->assertForbidden();
        $this->postJson('https://sgc.example'.self::ENDPOINT, [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list',
        ], $this->tokenHeaders())->assertOk();
        config(['mcp-sandbox.token_sha256' => hash('sha256', str_repeat('b', 64))]);
        $this->postJson('https://sgc.example'.self::ENDPOINT, [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list',
        ], $this->tokenHeaders())->assertUnauthorized();
    }

    public function test_protocol_discovers_only_read_tools_and_has_no_session_or_database(): void
    {
        $this->rpc('initialize', ['protocolVersion' => '2025-11-25', 'capabilities' => (object) [], 'clientInfo' => [
            'name' => 'test-client', 'version' => '1',
        ]])->assertOk()->assertJsonPath('result.protocolVersion', '2025-11-25')->assertHeaderMissing('Mcp-Session-Id');

        $this->postJson(self::ENDPOINT, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $this->tokenHeaders())
            ->assertStatus(202)->assertContent('');
        $this->rpc('tools/list', [], ['MCP-Protocol-Version' => '2025-11-25'])->assertOk()
            ->assertJsonCount(3, 'result.tools')
            ->assertJsonPath('result.tools.0.name', 'list_demo_projects')
            ->assertJsonPath('result.tools.0.annotations.readOnlyHint', true)
            ->assertJsonPath('result.tools.1.annotations.readOnlyHint', true)
            ->assertJsonPath('result.tools.2.annotations.readOnlyHint', true);
        $this->rpc('tools/list', [], ['MCP-Protocol-Version' => 'wrong'])->assertStatus(400);
        $this->rpc('tools/call', ['name' => 'commit_batch'])->assertJsonPath('error.code', -32602);
    }

    public function test_demo_relationships_and_balances_are_project_scoped(): void
    {
        $this->rpc('tools/call', ['name' => 'list_demo_projects'])->assertOk()
            ->assertJsonCount(2, 'result.structuredContent.projects');
        $this->rpc('tools/call', ['name' => 'get_demo_project_overview', 'arguments' => ['project_id' => 'demo-paa']])
            ->assertOk()->assertJsonPath('result.structuredContent.dataset', 'synthetic')
            ->assertJsonPath('result.structuredContent.totals.0.remaining', 5)
            ->assertJsonPath('result.structuredContent.totals.0.unit', 'kg')
            ->assertJsonPath('result.structuredContent.totals.1.remaining', 8)
            ->assertJsonPath('result.structuredContent.totals.1.unit', 'un')
            ->assertJsonMissing(['id' => 'demo-pnae']);

        $arguments = ['project_id' => 'demo-paa', 'collection' => 'distributions', 'delivery_id' => 'demo-delivery-a'];
        $this->rpc('tools/call', ['name' => 'list_demo_records', 'arguments' => $arguments])
            ->assertJsonCount(2, 'result.structuredContent.records');
        $arguments['delivery_id'] = 'demo-delivery-d';
        $this->rpc('tools/call', ['name' => 'list_demo_records', 'arguments' => $arguments])->assertJsonPath('result.isError', true);
        $arguments['cpf'] = 'forbidden';
        $this->rpc('tools/call', ['name' => 'list_demo_records', 'arguments' => $arguments])
            ->assertJsonPath('error.code', -32602)->assertDontSee('forbidden');
    }

    public function test_bad_payloads_are_rejected_and_rate_limit_has_retry_after(): void
    {
        $this->call('POST', self::ENDPOINT, [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.self::TOKEN, 'CONTENT_TYPE' => 'application/json',
        ], '{')->assertBadRequest()->assertJsonPath('error.code', -32700);
        $this->rpc('tools/call', ['bad' => str_repeat('z', 9000)])->assertStatus(413);
        for ($request = 0; $request < 58; $request++) {
            $this->rpc('ping')->assertOk();
        }
        $this->rpc('ping')->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_panel_contains_no_token_and_has_a_restrictive_csp(): void
    {
        $this->get('/integracoes/mcp-teste')->assertOk()
            ->assertSee('Ambiente de teste MCP')
            ->assertSee(self::ENDPOINT)
            ->assertDontSee(self::TOKEN)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Content-Security-Policy');
    }

    private function rpc(string $method, array $params = [], array $headers = []): TestResponse
    {
        return $this->postJson(self::ENDPOINT, [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params,
        ], $headers + $this->tokenHeaders());
    }

    private function tokenHeaders(): array
    {
        return ['Authorization' => 'Bearer '.self::TOKEN];
    }
}
