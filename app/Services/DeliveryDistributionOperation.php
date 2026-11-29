<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DeliveryDistributionOperation
{
    private readonly string $hash;

    public function __construct(
        private readonly int $tenantId,
        private readonly int $receptionId,
        private readonly int $userId,
        private readonly string $key,
        array $rows,
    ) {
        abort_unless(Str::isUuid($key), 422, 'Chave de operação inválida.');

        $this->hash = hash('sha256', json_encode($this->sortKeys($rows), JSON_THROW_ON_ERROR));
    }

    public function replay(): ?array
    {
        $operation = $this->query()->first();
        if (! $operation) {
            return null;
        }

        abort_unless(hash_equals($operation->payload_hash, $this->hash), 409, 'A chave de operação já foi usada com dados diferentes.');

        return json_decode($operation->result, true, 512, JSON_THROW_ON_ERROR);
    }

    public function record(array $result): void
    {
        $this->query()->insert($this->identity() + [
            'payload_hash' => $this->hash,
            'result' => json_encode($result, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }

    private function query(): Builder
    {
        return DB::table('delivery_distribution_operations')->where($this->identity());
    }

    private function identity(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'reception_id' => $this->receptionId,
            'user_id' => $this->userId,
            'operation_key' => strtolower($this->key),
        ];
    }

    private function sortKeys(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        return array_map(fn ($value) => is_array($value) ? $this->sortKeys($value) : $value, $data);
    }
}
