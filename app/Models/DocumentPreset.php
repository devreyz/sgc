<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class DocumentPreset extends Model
{
    protected $fillable = ['code', 'version', 'name', 'category', 'type_key', 'description', 'configuration', 'created_by'];

    protected function casts(): array
    {
        return ['configuration' => 'array', 'published_at' => 'datetime', 'retired_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $preset): void {
            if ($preset->getRawOriginal('published_at') !== null) {
                if (array_diff(array_keys($preset->getDirty()), ['retired_at', 'updated_at']) !== []) {
                    throw ValidationException::withMessages(['preset' => 'Crie uma nova versão para alterar um modelo publicado.']);
                }

                return;
            }

            $definition = DocumentTemplate::getSystemTemplateDefinitions()[$preset->type_key] ?? null;
            if (! $definition) {
                throw ValidationException::withMessages(['type_key' => 'Selecione um tipo documental disponível.']);
            }

            $configuration = $preset->configuration ?? [];
            $allowed = [
                'paper_size' => array_keys(DocumentTemplate::PAPER_SIZES),
                'paper_orientation' => array_keys(DocumentTemplate::PAPER_ORIENTATIONS),
                'color_theme' => array_keys(DocumentTemplate::COLOR_THEMES),
                'table_scale' => ['70', '80', '90', '100'],
            ];
            foreach ($configuration as $key => $value) {
                if ($value === null || $value === '') {
                    unset($configuration[$key]);
                    continue;
                }
                if (in_array($key, ['visible_sections', 'visible_columns'], true)) {
                    $entries = array_keys($definition[$key === 'visible_sections' ? 'sections' : 'columns'] ?? []);
                    if (! is_array($value) || collect($value)->contains(fn ($entry) => ! is_string($entry) || ! in_array($entry, $entries, true))) {
                        throw ValidationException::withMessages(['configuration' => 'Selecione apenas seções e colunas disponíveis para este tipo.']);
                    }
                    if ($value === []) {
                        unset($configuration[$key]);
                    } else {
                        $configuration[$key] = array_values(array_unique($value));
                    }
                    continue;
                }
                if (! is_scalar($value) || ! in_array((string) $value, $allowed[$key] ?? [], true)) {
                    throw ValidationException::withMessages(['configuration' => 'O modelo contém uma opção não permitida.']);
                }
            }
            $preset->configuration = $configuration;
        });
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->whereNull('retired_at');
    }

    public function templateFor(int $tenantId): DocumentTemplate
    {
        return (new DocumentTemplate([
            'tenant_id' => $tenantId, 'system_template_key' => $this->type_key,
            'template_category' => 'system', 'name' => $this->name,
        ] + ($this->configuration ?? [])))->setRelation('globalPreset', $this);
    }
}
