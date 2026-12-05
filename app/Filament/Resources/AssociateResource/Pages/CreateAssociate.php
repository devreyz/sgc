<?php

namespace App\Filament\Resources\AssociateResource\Pages;

use App\Filament\Resources\AssociateResource;
use App\Models\Associate;
use App\Models\Tenant;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateAssociate extends CreateRecord
{
    protected static string $resource = AssociateResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Associate {
            $tenantId = (int) session('tenant_id');
            abort_unless($tenantId, 403);
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $data['tenant_id'] = $tenantId;
            $requested = trim((string) ($data['registration_number'] ?? ''));
            if ($requested === '') {
                $used = Associate::withoutGlobalScope('tenant')->withTrashed()->where('tenant_id', $tenantId)
                    ->whereNotNull('registration_number')->pluck('registration_number');
                $next = $used->filter(fn ($value) => preg_match('/\A[0-9]+\z/D', $value))
                    ->map(fn ($value) => (int) $value)->max() + 1;
                $requested = (string) max(1, $next);
            }
            if (Associate::withoutGlobalScope('tenant')->withTrashed()->where('tenant_id', $tenantId)
                ->where('registration_number', $requested)->exists()) {
                throw ValidationException::withMessages(['data.registration_number' => 'Esta matrícula já existe nesta organização.']);
            }
            $data['registration_number'] = $requested;

            return Associate::create($data);
        });
    }
}
