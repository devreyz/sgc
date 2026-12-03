<?php

namespace App\Services;

use App\Models\DocumentTemplate;
use App\Models\DocumentPresetActivation;
use App\Models\Tenant;
use Illuminate\Support\Facades\Schema;

class SystemPdfConfigurationResolver
{
    public function resolve(string $view, int $tenantId, ?string $projectType = null): array
    {
        return $this->resolveForContext($view, $tenantId, $projectType);
    }

    public function resolveForContext(string $view, int $tenantId, ?string $projectType = null, array $context = []): array
    {
        $definition = DocumentTemplate::systemDefinitionForView($view);
        if (! $definition) {
            return [];
        }

        $template = $this->templateForKey($definition['key'], $tenantId, $projectType, $context);
        $tenant = Tenant::withoutGlobalScopes()->find($tenantId);

        return $this->describe($definition, $tenant, $template);
    }

    public function describe(array $definition, ?Tenant $tenant, ?DocumentTemplate $template): array
    {
        $sections = $this->allowedSelection(
            $template?->visible_sections,
            $definition['sections'] ?? [],
            $definition['default_sections'] ?? null,
        );
        $columns = $this->allowedSelection(
            $template?->visible_columns,
            $definition['columns'] ?? [],
            $definition['default_columns'] ?? null,
        );
        $colors = $template
            ? DocumentTemplate::getThemeColors($template->color_theme ?? 'org', $tenant?->primary_color, $tenant?->accent_color)
            : ['primary' => '#374151', 'accent' => '#64748b'];

        return [
            'has_template' => $template !== null,
            'template' => $template,
            'definition' => $definition,
            'tenant' => $tenant,
            'paper' => $template?->paper_size ?: 'a4',
            'orientation' => $template?->paper_orientation ?: ($definition['paper_orientation'] ?? 'portrait'),
            'header_layout_id' => $template?->header_layout_id,
            'footer_layout_id' => $template?->footer_layout_id,
            'primary_color' => $colors['primary'] ?? '#374151',
            'accent_color' => $colors['accent'] ?? '#64748b',
            'visible_sections' => $sections,
            'visible_columns' => $columns,
            'table_scale' => $this->tableScale($template?->table_scale),
            'show_verification_qr' => $template?->show_verification_qr ?? true,
            'show_issued_date' => $template?->show_issued_date ?? true,
            'show_generation_timestamp' => $template?->show_generation_timestamp ?? true,
            'receipt_dates' => $template?->receipt_dates ?? [],
        ];
    }

    public function billingReceiptColumns(string $view, int $tenantId, ?string $projectType, array $columns, bool $useTemplateDefaults = false): array
    {
        $definition = DocumentTemplate::systemDefinitionForView($view);
        $template = $this->templateForKey($definition['key'], $tenantId, $projectType);
        $mode = $template?->receipt_dates['transaction_mode'] ?? 'original';

        if ($mode === 'hidden') {
            return array_values(array_diff($columns, ['delivery_date']));
        }
        if (in_array($mode, ['custom', 'blank'], true)
            || ($useTemplateDefaults && in_array('delivery_date', $template?->visible_columns ?? [], true))) {
            return array_values(array_unique(['delivery_date', ...$columns]));
        }

        return $columns;
    }

    public function templateForKey(string $key, int $tenantId, ?string $projectType = null, array $context = []): ?DocumentTemplate
    {
        if (! Schema::hasTable('document_templates')) {
            return null;
        }
        $allowedTypes = DocumentTemplate::getSystemTemplateDefinitions()[$key]['project_types'] ?? [];
        if (filled($projectType) && $allowedTypes !== [] && ! in_array(strtolower($projectType), $allowedTypes, true)) {
            return null;
        }

        $base = DocumentTemplate::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('template_category', 'system')
            ->where('system_template_key', $key)
            ->whereNull('deleted_at')
            ->where('is_active', true);

        if (Schema::hasColumn('document_templates', 'sales_project_id')) {
            foreach (['sales_project_id', 'customer_id', 'organization_id'] as $field) {
                $base->where(fn ($query) => $query->whereNull($field)
                    ->when(! empty($context[$field]), fn ($query) => $query->orWhere($field, (int) $context[$field])));
            }
            $local = $base->where(fn ($query) => $query->whereNull('project_type')
                ->when(filled($projectType), fn ($query) => $query->orWhere('project_type', $projectType)))
                ->latest('id')->get()->sortByDesc(fn ($template) =>
                    ($template->sales_project_id ? 8 : 0) + ($template->customer_id ? 4 : 0)
                    + ($template->organization_id ? 2 : 0) + ($template->project_type ? 1 : 0))->first();

            if ($local?->sales_project_id || $local?->customer_id || $local?->organization_id) {
                return $local;
            }

            return $this->presetFor($key, $tenantId, (int) ($context['sales_project_id'] ?? 0)) ?? $local
                ?? $this->presetFor($key, $tenantId);
        }

        $template = filled($projectType)
            ? (clone $base)->where('project_type', $projectType)->latest('id')->first()
            : null;

        return $this->presetFor($key, $tenantId, (int) ($context['sales_project_id'] ?? 0))
            ?? $template ?? (clone $base)->whereNull('project_type')->latest('id')->first()
            ?? $this->presetFor($key, $tenantId);
    }

    private function presetFor(string $key, int $tenantId, ?int $projectId = null): ?DocumentTemplate
    {
        if ($projectId === 0 || ! Schema::hasTable('document_preset_activations')) {
            return null;
        }

        $activation = DocumentPresetActivation::query()->with('preset')->where('tenant_id', $tenantId)
            ->where('type_key', $key)->where('scope', $projectId ? 'project:'.$projectId : 'organization')->first();
        $preset = $activation?->preset;

        return $preset?->published_at && $preset->type_key === $key ? $preset->templateFor($tenantId) : null;
    }

    private function allowedSelection(?array $selected, array $available, ?array $defaults): array
    {
        $keys = array_keys($available);
        $selection = $selected === null ? ($defaults ?? $keys) : $selected;

        return collect($selection)
            ->filter(fn ($key): bool => is_string($key)
                && (in_array($key, $keys, true) || str_starts_with($key, ReceiptFeeColumnService::PREFIX)))
            ->unique()
            ->values()
            ->all();
    }

    private function tableScale(mixed $scale): int
    {
        $scale = (int) ($scale ?: 100);

        return in_array($scale, [70, 80, 90, 100], true) ? $scale : 100;
    }
}
