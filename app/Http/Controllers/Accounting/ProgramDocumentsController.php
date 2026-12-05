<?php

namespace App\Http\Controllers\Accounting;

use App\Enums\ProjectType;
use App\Http\Controllers\Controller;
use App\Models\GeneratedDocument;
use App\Models\DocumentTemplate;
use App\Models\SalesProject;
use App\Models\Tenant;
use App\Services\Accounting\AccountingAccessService;
use App\Services\Documents\CprDeliveryImport;
use App\Services\Documents\InvoiceXmlImport;
use App\Services\Documents\ProgramDeliveryReport;
use App\Services\ProjectFinancialPolicyResolver;
use App\Services\SystemPdfConfigurationResolver;
use App\Services\TemplatedPdfService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

final class ProgramDocumentsController extends Controller
{
    private const CPR = 'paa_cpr_import';
    private const INVOICE = 'paa_invoice_import';

    public function __construct(private readonly AccountingAccessService $access, private readonly ProgramDeliveryReport $reports) {}

    public function index(Request $request, Tenant $tenant)
    {
        $projects = $this->projects($request, $tenant)->orderBy('title')->get(['id', 'title', 'type']);

        return response()->view('accounting.program-documents', [
            'tenant' => $tenant, 'projects' => $projects, 'selectedProject' => $request->integer('project'),
            'documents' => $this->records($tenant)->whereIn('documentable_id', $projects->modelKeys())
                ->latest('id')->paginate(20, ['id', 'title', 'status'])->through(fn (GeneratedDocument $record) => [
                    'id' => $record->id, 'title' => $record->title, 'status' => $record->status,
                ]),
            'canManage' => $this->access->canManage($request->user(), $tenant->id),
            'canImport' => filled(config('documents.pdftotext')),
        ], 200, $this->privateHeaders());
    }

    public function generate(Request $request, Tenant $tenant, TemplatedPdfService $pdfs, SystemPdfConfigurationResolver $configuration)
    {
        [$project, $filters] = $this->context($request, $tenant);
        if ($request->boolean('issue')) {
            $this->requireManage($request, $tenant);
        }
        $report = $this->reports->build($project, $filters);
        $isPaa = ProgramDeliveryReport::isPaa($project);
        $key = $isPaa ? ProgramDeliveryReport::KEY : ProgramDeliveryReport::PNAE_KEY;
        $context = ['sales_project_id' => $project->id];
        $selected = $configuration->templateForKey($key, $tenant->id, $project->type, $context);
        $resolved = $configuration->describe(DocumentTemplate::getSystemTemplateDefinitions()[$key], $tenant, $selected);
        $snapshot = [
            'report' => $report, 'organization' => ['name' => $tenant->name, 'cnpj' => $tenant->cnpj],
            'preset_id' => $selected?->getRelationValue('globalPreset')?->id,
            'preset_version' => $selected?->getRelationValue('globalPreset')?->version,
            'configuration' => Arr::except($resolved, ['template', 'tenant', 'definition']),
        ];
        $pdf = $pdfs->generateSystemPdf($isPaa ? ProgramDeliveryReport::VIEW : ProgramDeliveryReport::PNAE_VIEW, compact('tenant', 'report', 'project'), [
            'tenant' => $tenant, 'resolved_system_configuration' => $resolved, 'dompdf_options' => ['isRemoteEnabled' => false],
        ])->output();
        if (! $request->boolean('issue')) {
            return response($pdf, 200, $this->privateHeaders() + [
                'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="relatorio-de-fornecimento.pdf"',
            ]);
        }

        $document = $this->archive($request, $tenant, $project, $key, $pdf, $snapshot, 'issued');

        return redirect()->route('accounting.program-documents.file', [$tenant->slug, $document->id]);
    }

    public function import(Request $request, Tenant $tenant, CprDeliveryImport $importer)
    {
        $this->requireManage($request, $tenant);
        [$project, $filters] = $this->context($request, $tenant);
        if (! ProgramDeliveryReport::isPaa($project)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['project_id' => 'A conferência CPR é exclusiva de projetos PAA.']);
        }
        $data = $request->validate([
            'file' => 'required|file|mimes:pdf|extensions:pdf|max:8192',
            'expected_cpr' => ['required', 'string', 'max:32', 'regex:/\A[A-Za-z]{2}\/\d+\/\d+\/\d+\z/'],
        ]);
        $text = $importer->extract($data['file']);
        $external = $importer->parse($text);
        $report = $this->reports->build($project, $filters);
        $comparison = $importer->compare($report, $external, $tenant->cnpj, $data['expected_cpr']);
        $snapshot = [
            'source' => 'pdftotext', 'extracted_text' => $text, 'external' => $external, 'report' => $report,
            'expected_cpr' => strtoupper($data['expected_cpr']), 'organization_cnpj' => $tenant->cnpj, 'comparison' => $comparison,
        ];
        $document = $this->archive($request, $tenant, $project, self::CPR, $data['file']->get(), $snapshot, 'review');

        return redirect()->route('accounting.program-documents.review', [$tenant->slug, $document->id]);
    }

    public function review(Request $request, Tenant $tenant, int $record)
    {
        $document = $this->authorizedRecord($request, $tenant, $record);
        abort_unless($document->status !== 'issued', 404);
        $snapshot = $document->variables_used;
        $items = collect($snapshot['comparison']);
        $differences = $items->where('status', '!=', 'matched')->count();
        $filter = $request->validate(['filter' => 'nullable|in:all,matched,differences'])['filter'] ?? 'all';
        $page = max(1, $request->integer('page', 1));
        $filtered = match ($filter) {
            'matched' => $items->where('status', 'matched'),
            'differences' => $items->where('status', '!=', 'matched'),
            default => $items->sortBy(fn ($item) => (int) ($item['status'] === 'matched')),
        };
        $results = new LengthAwarePaginator($filtered->forPage($page, 50)->values(), $filtered->count(), 50, $page, [
            'path' => $request->url(), 'query' => ['filter' => $filter],
        ]);

        return response()->view('accounting.program-document-review', [
            'tenant' => $tenant, 'document' => $document, 'snapshot' => $snapshot,
            'results' => $results, 'filter' => $filter, 'differences' => $differences, 'matched' => $items->count() - $differences,
            'canManage' => $this->access->canManage($request->user(), $tenant->id),
        ], 200, $this->privateHeaders());
    }

    public function importInvoice(Request $request, Tenant $tenant, InvoiceXmlImport $importer)
    {
        $this->requireManage($request, $tenant);
        [$project, $filters] = $this->context($request, $tenant);
        $data = $request->validate(['xml' => 'required|file|mimes:xml,txt|extensions:xml|max:2048']);
        $bytes = $data['xml']->get();
        $invoice = $importer->parse($bytes);
        $report = $this->reports->build($project, $filters);
        $document = $this->archive($request, $tenant, $project, self::INVOICE, $bytes, [
            'source' => 'xml', 'external' => $invoice, 'report' => $report, 'organization_cnpj' => $tenant->cnpj,
            'comparison' => $importer->compare($report, $invoice, $tenant->cnpj),
        ], 'review');

        return redirect()->route('accounting.program-documents.review', [$tenant->slug, $document->id]);
    }

    public function mapProduct(Request $request, Tenant $tenant, int $record, CprDeliveryImport $cpr, InvoiceXmlImport $invoice)
    {
        $this->requireManage($request, $tenant);
        $document = $this->authorizedRecord($request, $tenant, $record);
        $data = $request->validate([
            'external_row' => 'required|integer|min:0', 'product_id' => 'required|integer|min:1', 'reason' => 'required|string|max:500',
        ]);

        DB::transaction(function () use ($request, $tenant, $document, $data, $cpr, $invoice): void {
            $locked = $this->records($tenant)->lockForUpdate()->findOrFail($document->id);
            abort_unless($locked->status === 'review', 409, 'Somente conferências em revisão podem receber mapeamentos.');
            $snapshot = $locked->variables_used;
            $external = $snapshot['external'];
            $origin = $external['rows'][$data['external_row']] ?? null;
            $internal = collect($snapshot['report']['members'])->pluck('rows')->collapse()->firstWhere('product_id', $data['product_id']);
            abort_unless($origin && $internal, 422, 'Selecione itens do documento e do projeto conferidos.');

            $identifier = static fn (array $line): string => hash('sha256', ($line['code'] ?? '')."\n".$line['product']);
            $mappings = $snapshot['product_mappings'] ?? [];
            $history = $snapshot['product_mapping_history'] ?? [];
            abort_unless(count($history) < 200, 422, 'A conferência atingiu o limite de revisões de produto.');
            $mappings[$identifier($origin)] = (int) $internal['product_id'];
            $history[] = [
                'external_name' => $origin['product'], 'internal_name' => $internal['product'], 'reason' => $data['reason'],
                'user_id' => $request->user()->id, 'created_at' => now()->toIso8601String(),
            ];
            foreach ($external['rows'] as &$line) {
                $line['product_id'] = $mappings[$identifier($line)] ?? null;
            }
            unset($line);
            $snapshot['product_mappings'] = $mappings;
            $snapshot['product_mapping_history'] = $history;
            $snapshot['comparison'] = $locked->document_settings['engine'] === self::INVOICE
                ? $invoice->compare($snapshot['report'], $external, $snapshot['organization_cnpj'])
                : $cpr->compare($snapshot['report'], $external, $snapshot['organization_cnpj'], $snapshot['expected_cpr']);
            $locked->update(['variables_used' => $snapshot, 'last_edited_by' => $request->user()->id]);
            activity()->performedOn($locked)->causedBy($request->user())
                ->withProperties(['tenant_id' => $tenant->id, 'product_id' => $internal['product_id']])->log('Produto externo mapeado');
        });

        return back()->with('status', 'Produto relacionado à conferência.');
    }

    public function approve(Request $request, Tenant $tenant, int $record)
    {
        $this->requireManage($request, $tenant);
        $document = $this->authorizedRecord($request, $tenant, $record);
        abort_unless($document->status !== 'issued', 404);

        DB::transaction(function () use ($document, $tenant, $request): void {
            $locked = $this->records($tenant)->lockForUpdate()->findOrFail($document->id);
            abort_unless($locked->status === 'review' && collect($locked->variables_used['comparison'])->every(
                fn ($item) => $item['status'] === 'matched',
            ), 409, 'Revise as divergências antes de aprovar.');
            $locked->update(['status' => 'approved', 'last_edited_by' => $request->user()->id, 'document_settings' =>
                $locked->document_settings + ['approved_at' => now()->toIso8601String(), 'approved_by' => $request->user()->id]]);
            activity()->performedOn($locked)->causedBy($request->user())
                ->withProperties(['tenant_id' => $tenant->id])->log('Conferência documental aprovada');
        });

        return back()->with('status', 'Conferência aprovada.');
    }

    public function file(Request $request, Tenant $tenant, int $record)
    {
        $document = $this->authorizedRecord($request, $tenant, $record);
        $path = $document->document_settings['file'];
        $isXml = $document->document_settings['engine'] === self::INVOICE;
        abort_unless(str_starts_with($path, 'tenants/'.$tenant->id.'/program-documents/') && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $isXml ? 'nota-fiscal.xml' : 'documento-de-fornecimento.pdf', $this->privateHeaders() + [
            'Content-Type' => $isXml ? 'application/xml' : 'application/pdf',
        ], $document->status === 'issued' ? 'inline' : 'attachment');
    }

    public function cancel(Request $request, Tenant $tenant, int $record)
    {
        $this->requireManage($request, $tenant);
        $document = $this->authorizedRecord($request, $tenant, $record);
        abort_unless($document->status !== 'issued', 404);
        $reason = $request->validate(['reason' => 'required|string|max:500'])['reason'];

        DB::transaction(function () use ($document, $tenant, $request, $reason): void {
            $locked = $this->records($tenant)->lockForUpdate()->findOrFail($document->id);
            abort_unless(in_array($locked->status, ['review', 'approved'], true), 409, 'Esta conferência já está encerrada.');
            $locked->update(['status' => 'cancelled', 'last_edited_by' => $request->user()->id, 'document_settings' =>
                $locked->document_settings + ['cancelled_at' => now()->toIso8601String(), 'cancelled_by' => $request->user()->id, 'reason' => $reason]]);
            activity()->performedOn($locked)->causedBy($request->user())
                ->withProperties(['tenant_id' => $tenant->id])->log('Conferência documental cancelada');
        });

        return back()->with('status', 'Conferência cancelada.');
    }

    public function dossier(Request $request, Tenant $tenant)
    {
        $projects = $this->projects($request, $tenant);
        $data = $request->validate([
            'documents' => 'required|array|min:1|max:30', 'documents.*' => 'required|integer|min:1|distinct',
        ]);
        $records = $this->records($tenant)->whereIn('documentable_id', $projects->select('id'))
            ->whereIn('id', $data['documents'])->where('status', '!=', 'cancelled')->orderBy('id')->get();
        abort_unless($records->count() === count($data['documents']), 404);
        $scope = function (GeneratedDocument $document): array {
            $report = $document->variables_used['report'] ?? [];

            return [$document->documentable_id, $report['date_from'] ?? null, $report['date_to'] ?? null,
                hash('sha256', json_encode($report, JSON_THROW_ON_ERROR))];
        };
        [$projectId, $from, $to, $dataHash] = $reference = $scope($records->first());
        if (! $from || ! $to || ! $records->every(fn ($document) => $scope($document) === $reference)) {
            throw ValidationException::withMessages(['documents' => 'Selecione documentos do mesmo projeto, período e conjunto de distribuições.']);
        }

        $disk = Storage::disk('local');
        $entries = [];
        $manifest = [];
        $size = 0;
        foreach ($records as $record) {
            $settings = $record->document_settings;
            $path = $settings['file'];
            abort_unless(str_starts_with($path, 'tenants/'.$tenant->id.'/program-documents/') && $disk->exists($path), 404);
            $size += $disk->size($path);
            abort_if($size > 64 * 1024 * 1024, 422, 'Selecione até 64 MB de documentos por dossiê.');
            $name = $record->id.'-'.$settings['engine'].'.'.($settings['engine'] === self::INVOICE ? 'xml' : 'pdf');
            $entries[$name] = $disk->path($path);
            $manifest[] = ['arquivo' => $name, 'status' => $record->status, 'sha256' => $settings['sha256']];
        }

        abort_unless(class_exists(ZipArchive::class), 503, 'A geração de dossiês requer suporte a ZIP no servidor.');
        $temp = tempnam(sys_get_temp_dir(), 'sgc-program-');
        abort_unless($temp !== false, 507, 'Não foi possível criar o arquivo do dossiê.');
        try {
            $zip = new ZipArchive;
            abort_unless($zip->open($temp, ZipArchive::OVERWRITE) === true, 507, 'Não foi possível abrir o arquivo do dossiê.');
            try {
                foreach ($entries as $name => $path) {
                    abort_unless($zip->addFile($path, $name), 507, 'Não foi possível incluir um arquivo.');
                }
                $details = ['projeto' => $projectId, 'periodo' => [$from, $to], 'sha256_dados' => $dataHash, 'documentos' => $manifest];
                abort_unless($zip->addFromString('manifesto.json', json_encode($details, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)), 507);
            } finally {
                $closed = $zip->close();
            }
            abort_unless($closed, 507, 'Não foi possível finalizar o dossiê.');
            activity()->performedOn($records->first())->causedBy($request->user())
                ->withProperties(['tenant_id' => $tenant->id, 'document_ids' => $records->modelKeys()])->log('Dossiê de fornecimento exportado');

            return response()->download($temp, 'dossie-fornecimento.zip', $this->privateHeaders() + ['Content-Type' => 'application/zip'])
                ->deleteFileAfterSend(true);
        } catch (\Throwable $error) {
            if (is_file($temp)) {
                unlink($temp);
            }
            throw $error;
        }
    }

    private function projects(Request $request, Tenant $tenant): Builder
    {
        abort_unless($tenant->active && (int) $tenant->id === (int) $request->session()->get('tenant_id')
            && $request->user()?->can('view_accounting_processes'), 403);

        $types = [ProjectType::PAA->value, ProjectType::PNAE->value, ...app(ProjectFinancialPolicyResolver::class)->conabTypes($tenant->id)];

        return $this->access->scopeProjects(SalesProject::query()->where('tenant_id', $tenant->id)
            ->whereIn(DB::raw('LOWER(type)'), $types), $request->user(), $tenant->id);
    }

    private function context(Request $request, Tenant $tenant): array
    {
        $filters = $request->validate([
            'project_id' => 'required|integer|min:1', 'date_from' => 'required|date_format:Y-m-d',
            'date_to' => 'required|date_format:Y-m-d|after_or_equal:date_from',
        ]);

        return [$this->projects($request, $tenant)->findOrFail($filters['project_id']), $filters];
    }

    private function requireManage(Request $request, Tenant $tenant): void
    {
        $this->projects($request, $tenant);
        abort_unless($this->access->canManage($request->user(), $tenant->id), 403);
    }

    private function records(Tenant $tenant): Builder
    {
        return GeneratedDocument::query()->where('tenant_id', $tenant->id)
            ->where('documentable_type', SalesProject::class)
            ->whereIn('document_settings->engine', [ProgramDeliveryReport::KEY, ProgramDeliveryReport::PNAE_KEY, self::CPR, self::INVOICE]);
    }

    private function authorizedRecord(Request $request, Tenant $tenant, int $record): GeneratedDocument
    {
        $projects = $this->projects($request, $tenant);

        return $this->records($tenant)->whereIn('documentable_id', $projects->select('id'))->findOrFail($record);
    }

    private function archive(Request $request, Tenant $tenant, SalesProject $project, string $kind, string $bytes, array $snapshot, string $status): GeneratedDocument
    {
        $path = null;
        $checksum = hash('sha256', $bytes);
        $hash = hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR).($status === 'review' ? $checksum : ''));
        try {
            return DB::transaction(function () use ($request, $tenant, $project, $kind, $bytes, $snapshot, $status, $hash, $checksum, &$path) {
                Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
                $existing = $this->records($tenant)->where('documentable_id', $project->id)
                    ->where('status', '!=', 'cancelled')
                    ->where('document_settings->engine', $kind)->where('document_settings->hash', $hash)->first();
                if ($existing) {
                    return $existing;
                }
                $path = 'tenants/'.$tenant->id.'/program-documents/'.Str::ulid().($kind === self::INVOICE ? '.xml' : '.pdf');
                abort_unless(Storage::disk('local')->put($path, $bytes), 507, 'Não foi possível arquivar o documento.');
                $label = match ($kind) {
                    self::CPR => 'Conferência CPR', self::INVOICE => 'Conferência NF-e',
                    ProgramDeliveryReport::PNAE_KEY => 'Fornecimento PNAE', default => 'Pré-transmissão PAA',
                };
                $document = GeneratedDocument::query()->forceCreate([
                    'tenant_id' => $tenant->id, 'documentable_type' => SalesProject::class, 'documentable_id' => $project->id,
                    'title' => $label.' · '.$project->title,
                    'status' => $status, 'content' => '', 'generated_by' => $request->user()->id, 'variables_used' => $snapshot,
                    'document_settings' => ['engine' => $kind, 'schema_version' => 1, 'hash' => $hash, 'file' => $path, 'sha256' => $checksum],
                ]);
                activity()->performedOn($document)->causedBy($request->user())
                    ->withProperties(['tenant_id' => $tenant->id, 'type' => $kind])->log('Documento de fornecimento arquivado');

                return $document;
            });
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }

    private function privateHeaders(): array
    {
        return ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
    }
}
