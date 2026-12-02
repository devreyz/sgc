<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\SalesProject;
use App\Models\Tenant;
use App\Services\Accounting\AccountingAccessService;
use App\Services\Accounting\AnalyticalDeliveryReport;
use App\Services\SystemPdfConfigurationResolver;
use App\Services\TemplatedPdfService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class AnalyticalDeliveryReportController extends Controller
{
    public function __construct(
        private readonly AccountingAccessService $access,
        private readonly AnalyticalDeliveryReport $reports,
    ) {}

    public function index(Request $request, Tenant $tenant, SystemPdfConfigurationResolver $configuration): Response
    {
        $projects = $this->authorizedProjects($request, $tenant)->orderBy('title')->get(['id', 'title']);
        $settings = $configuration->resolve(AnalyticalDeliveryReport::VIEW, (int) $tenant->id);

        return response()->view('accounting.analytical-deliveries', [
            'tenant' => $tenant,
            'projects' => $projects,
            'options' => $this->reports->options((int) $tenant->id, $projects->modelKeys()),
            'columns' => AnalyticalDeliveryReport::COLUMNS,
            'defaultColumns' => $settings['visible_columns'],
            'today' => now('America/Sao_Paulo'),
        ], 200, ['Cache-Control' => 'no-store, private']);
    }

    public function export(Request $request, Tenant $tenant, TemplatedPdfService $pdfs): Response
    {
        $projectsQuery = $this->authorizedProjects($request, $tenant);
        $filters = $request->validate([
            'project_ids' => ['required', 'array', 'min:1'],
            'project_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'grouping' => ['required', Rule::in(['customer', 'associate'])],
            'associate_id' => ['nullable', 'integer', 'min:1'],
            'recipient' => ['nullable', 'string', 'regex:/\A(customer|organization):[1-9][0-9]{0,17}\z/'],
            'columns' => ['nullable', 'array', 'max:'.count(AnalyticalDeliveryReport::COLUMNS)],
            'columns.*' => ['required', 'string', 'distinct', Rule::in(array_keys(AnalyticalDeliveryReport::COLUMNS))],
        ]);
        $projects = $projectsQuery->whereIntegerInRaw('id', $filters['project_ids'])->orderBy('title')->get(['id', 'title']);
        if ($projects->count() !== count($filters['project_ids'])) {
            throw ValidationException::withMessages(['project_ids' => 'Um ou mais projetos selecionados não estão disponíveis para exportação.']);
        }
        if (! empty($filters['recipient'])) {
            [$kind, $id] = explode(':', $filters['recipient']);
            $filters[$kind.'_id'] = (int) $id;
        }

        $startedAt = hrtime(true);
        $report = $this->reports->build((int) $tenant->id, $projects, $filters);
        $dataReadyAt = hrtime(true);
        $title = 'Relatório Analítico de Entregas';
        $pdf = $pdfs->generateSystemPdf(AnalyticalDeliveryReport::VIEW, [
            'report' => $report,
            'tenant' => $tenant,
            'title' => $title,
            'report_columns' => $filters['columns'] ?? [],
        ], ['title' => $title]);

        $contents = $pdf->output();

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('preview') ? 'inline' : 'attachment')
                .'; filename="entregas-analitico-'.$filters['date_from'].'-a-'.$filters['date_to'].'.pdf"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-SGC-Document-Origin' => 'generated',
            'X-SGC-Document-Title' => $title,
            'X-SGC-Document-Path' => 'Relatorios/Entregas',
            'Server-Timing' => sprintf('data;dur=%.1F, pdf;dur=%.1F',
                ($dataReadyAt - $startedAt) / 1e6, (hrtime(true) - $dataReadyAt) / 1e6),
        ]);
    }

    private function authorizedProjects(Request $request, Tenant $tenant): Builder
    {
        $user = $request->user();
        abort_unless((int) $tenant->id === (int) $request->session()->get('tenant_id')
            && $user?->can('view_accounting_processes'), 403);

        return $this->access->scopeProjects(
            SalesProject::query()->where('tenant_id', $tenant->id),
            $user,
            (int) $tenant->id,
        );
    }
}
