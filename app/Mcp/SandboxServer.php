<?php

namespace App\Mcp;

use stdClass;

final class SandboxServer
{
    public const PROTOCOL_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    private const COLLECTIONS = ['producers', 'products', 'recipients', 'deliveries', 'distributions'];

    public function __construct(private readonly SandboxCatalog $catalog) {}

    public function handle(object $message): array
    {
        $params = $message->params ?? new stdClass;

        return match ($message->method) {
            'initialize' => ['result' => $this->initialize($params)],
            'ping' => ['result' => new stdClass],
            'tools/list' => ['result' => ['tools' => array_values($this->tools())]],
            'tools/call' => $this->call($params),
            default => ['error' => ['code' => -32601, 'message' => 'Method not found']],
        };
    }

    private function initialize(stdClass $params): array
    {
        $version = $params->protocolVersion ?? null;

        return [
            'protocolVersion' => in_array($version, self::PROTOCOL_VERSIONS, true) ? $version : self::PROTOCOL_VERSIONS[0],
            'capabilities' => ['tools' => new stdClass],
            'serverInfo' => ['name' => 'sgc-sandbox', 'title' => 'SGC — Ambiente de teste', 'version' => '1.0.0'],
            'instructions' => 'Todas as informações deste ambiente são fictícias. Use as referências demo para relacionar projetos, cadastros, entregas e destinos.',
        ];
    }

    private function tools(): array
    {
        $ref = ['type' => 'string', 'maxLength' => 64, 'pattern' => '^demo-[a-z0-9-]+$'];
        $project = ['project_id' => $ref];
        $definitions = [
            'list_demo_projects' => ['Lista os projetos fictícios de teste.', [], []],
            'get_demo_project_overview' => ['Consulta cadastros, entregas, distribuições e saldos por produto do projeto fictício em uma chamada.', $project, ['project_id']],
            'list_demo_records' => ['Lista uma coleção de um projeto fictício. Para distribuições, pode filtrar pela entrega de origem.', $project + [
                'collection' => ['type' => 'string', 'enum' => self::COLLECTIONS],
                'delivery_id' => $ref,
            ], ['project_id', 'collection']],
        ];

        $tools = [];
        foreach ($definitions as $name => [$description, $properties, $required]) {
            $tools[$name] = [
                'name' => $name,
                'description' => $description,
                'inputSchema' => ['type' => 'object', 'properties' => (object) $properties, 'required' => $required, 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ];
        }

        return $tools;
    }

    private function call(stdClass $params): array
    {
        $name = $params->name ?? null;
        $tool = is_string($name) ? ($this->tools()[$name] ?? null) : null;
        $arguments = $params->arguments ?? new stdClass;
        if (! $tool || ! $arguments instanceof stdClass || ! $this->validArguments((array) $arguments, $tool['inputSchema'])) {
            return ['error' => ['code' => -32602, 'message' => 'Invalid tool name or arguments']];
        }

        if ($name === 'list_demo_projects') {
            return ['result' => $this->toolResult($this->catalog->projects())];
        }

        $project = $this->catalog->project($arguments->project_id);
        if ($project === null) {
            return $this->missingReference();
        }
        if ($name === 'get_demo_project_overview') {
            return ['result' => $this->toolResult($project)];
        }

        $records = $project[$arguments->collection];
        if (isset($arguments->delivery_id)) {
            if ($arguments->collection !== 'distributions') {
                return ['error' => ['code' => -32602, 'message' => 'delivery_id is only valid for distributions']];
            }
            if (! in_array($arguments->delivery_id, array_column($project['deliveries'], 'id'), true)) {
                return $this->missingReference();
            }
            $records = array_values(array_filter($records, fn (array $row) => $row['delivery_id'] === $arguments->delivery_id));
        }

        return ['result' => $this->toolResult([
            'dataset' => 'synthetic', 'project_id' => $arguments->project_id,
            'collection' => $arguments->collection, 'records' => $records,
        ])];
    }

    private function validArguments(array $arguments, array $schema): bool
    {
        $properties = (array) $schema['properties'];
        if (array_diff_key($arguments, $properties) || array_diff($schema['required'], array_keys($arguments))) {
            return false;
        }

        foreach ($arguments as $key => $value) {
            $field = $properties[$key];
            if (! is_string($value) || (isset($field['enum']) && ! in_array($value, $field['enum'], true))) {
                return false;
            }
            if (isset($field['pattern']) && (strlen($value) > $field['maxLength'] || ! preg_match('/'.$field['pattern'].'/D', $value))) {
                return false;
            }
        }

        return true;
    }

    private function toolResult(array $data): array
    {
        return ['structuredContent' => $data, 'content' => [[
            'type' => 'text', 'text' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]]];
    }

    private function missingReference(): array
    {
        return ['result' => ['isError' => true, 'content' => [[
            'type' => 'text', 'text' => 'Referência fictícia não encontrada no contexto informado.',
        ]]]];
    }
}
