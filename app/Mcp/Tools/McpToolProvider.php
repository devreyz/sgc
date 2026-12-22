<?php

namespace App\Mcp\Tools;

use App\Mcp\McpContext;

interface McpToolProvider
{
    /**
     * Return tool definitions available for the given MCP context.
     *
     * @return list<array{
     *     name: string,
     *     description: string,
     *     scope: string,
     *     write: bool,
     *     inputSchema: array<string, mixed>,
     *     annotations: array<string, bool>
     * }>
     */
    public function definitions(McpContext $context): array;

    /**
     * Execute one tool call inside the already-isolated tenant/user context.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function execute(McpContext $context, string $tool, array $arguments): array;
}
