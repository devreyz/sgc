<?php

namespace App\Http\Controllers\Secretary;

use App\Http\Controllers\Controller;
use App\Jobs\SyncOfficialLetterToDrive;
use App\Jobs\SyncTenantStoredFileToDrive;
use App\Models\CloudDocument;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\GeneratedDocument;
use App\Models\PdfLayoutTemplate;
use App\Models\Tenant;
use App\Models\TenantCloudStorageConnection;
use App\Services\DocumentContentSanitizer;
use App\Services\OfficialLetterService;
use App\Services\SecretaryAccess;
use App\Services\SecretaryDocumentAssets;
use App\Services\TemplatedPdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SecretaryPortalController extends Controller
{
    public function __construct(
        private readonly DocumentContentSanitizer $sanitizer,
        private readonly SecretaryDocumentAssets $assets,
        private readonly OfficialLetterService $letters,
        private readonly SecretaryAccess $access,
    ) {}

    public function index(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        $tenant = $this->tenant($request);
        if ($request->query('section') === 'system') {
            return redirect()->route('secretary.system.index', ['tenant' => $tenant->slug]);
        }

        return view('secretary.index', ['tenant' => $tenant,
            'canCreate' => $this->access->allows($request->user(), $tenant, 'create'),
            'canManageTemplates' => $this->access->allows($request->user(), $tenant, 'templates'),
        ]);
    }

    public function systemIndex(Request $request): View
    {
        $tenant = $this->tenant($request);
        $definitions = DocumentTemplate::getSystemTemplateDefinitions();
        $configured = DocumentTemplate::query()->where('tenant_id', $tenant->id)
            ->where('template_category', 'system')->orderByDesc('is_active')->latest('updated_at')
            ->get()->groupBy('system_template_key');

        return view('secretary.system-index', [
            'tenant' => $tenant, 'definitions' => $definitions, 'configured' => $configured,
            'canManage' => $this->access->allows($request->user(), $tenant, 'templates'),
        ]);
    }

    public function editSystemDefault(Request $request, Tenant $routeTenant, string $key): View
    {
        $tenant = $this->tenant($request);
        $definition = $this->systemDefinition($key);
        $template = new DocumentTemplate([
            'name' => $definition['label'], 'description' => $definition['description'] ?? null,
            'type' => $definition['type'], 'template_category' => 'system', 'system_template_key' => $key,
            'paper_size' => 'a4', 'paper_orientation' => $definition['paper_orientation'] ?? 'portrait',
            'show_recipient_signature' => true, 'show_representative_signature' => true, 'is_active' => true,
        ]);

        return $this->systemEditor($tenant, $template, $definition);
    }

    public function storeSystemDefault(Request $request, Tenant $routeTenant, string $key): JsonResponse
    {
        $tenant = $this->tenant($request);
        $definition = $this->systemDefinition($key);
        $settings = $this->systemSettings($request, $tenant, $definition);
        $template = DB::transaction(function () use ($tenant, $key, $definition, $settings, $request): DocumentTemplate {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $identity = [
                'tenant_id' => $tenant->id, 'template_category' => 'system', 'system_template_key' => $key,
                'project_type' => $settings['project_type'] ?? null,
            ];
            foreach (['sales_project_id', 'customer_id', 'organization_id'] as $scope) {
                if (Schema::hasColumn('document_templates', $scope)) {
                    $identity[$scope] = $settings[$scope] ?? null;
                }
            }
            $template = DocumentTemplate::query()->where($identity)->orderByDesc('is_active')->latest('id')->first();
            abort_if($template, 409, 'Já existe uma configuração com esse contexto. Abra-a pelo catálogo.');

            return DocumentTemplate::query()->create($identity + $settings + [
                'type' => $definition['type'], 'content' => '', 'created_by' => $request->user()->id,
            ]);
        });
        $this->audit($request, $template, 'Configuração de PDF criada');

        return response()->json(['message' => 'Configuração salva.', 'redirect_url' => route('secretary.templates.edit', [
            'tenant' => $tenant->slug, 'template' => $template,
        ])], 201);
    }

    public function previewSystem(Request $request, Tenant $routeTenant, string $key, \App\Services\SecretarySystemPdfSample $sample, TemplatedPdfService $pdfs)
    {
        $tenant = $this->tenant($request);
        abort_unless(in_array($key, $sample::SUPPORTED, true), 404);
        $definition = $this->systemDefinition($key);
        $template = new DocumentTemplate([
            'tenant_id' => $tenant->id, 'system_template_key' => $key, 'template_category' => 'system',
        ] + $this->systemSettings($request, $tenant, $definition));
        $pdf = $pdfs->generateSystemPdf($definition['blade_view'], [
            'tenant' => $tenant, 'receiptConsentTemplate' => $template, 'is_system_pdf_sample' => true,
        ] + $sample->data($key), [
            'tenant' => $tenant, 'title' => $definition['label'], 'footer_prefix' => 'Amostra sem valor documental',
        ], $template);

        return $this->inlinePdf($pdf, 'amostra-'.$key.'.pdf');
    }

    private function systemDefinition(?string $key): array
    {
        $definition = DocumentTemplate::getSystemTemplateDefinitions()[$key] ?? null;
        abort_unless($definition, 404);

        return $definition;
    }

    private function systemSettings(Request $request, Tenant $tenant, array $definition): array
    {
        $settings = $this->validateTemplate($request, $tenant, true);
        if (! DocumentTemplate::supportsVerificationQr($definition['blade_view'])) {
            unset($settings['show_verification_qr']);
        }
        if (! DocumentTemplate::supportsIssuedDate($definition['blade_view'])) {
            unset($settings['show_issued_date']);
        }
        if ($definition['type'] !== 'receipt') {
            unset($settings['show_generation_timestamp'], $settings['receipt_dates']);
        }
        foreach (['consent_content_before', 'consent_content'] as $field) {
            $value = trim((string) ($settings[$field] ?? ''));
            $settings[$field] = $value === '' ? null : $this->sanitizer->sanitize($value);
        }
        foreach (['sections', 'columns'] as $kind) {
            $field = 'visible_'.$kind;
            $settings[$field] = array_values(array_intersect($settings[$field] ?? [], array_keys($definition[$kind] ?? [])));
        }
        abort_if(!empty($settings['customer_id']) && !empty($settings['organization_id']), 422, 'Selecione apenas um tipo de destinatário.');

        return $settings;
    }

    private function systemEditor(Tenant $tenant, DocumentTemplate $template, array $definition): View
    {
        $selected = array_filter([$template->header_layout_id, $template->footer_layout_id]);
        $layouts = PdfLayoutTemplate::query()->where('tenant_id', $tenant->id)
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $selected))
            ->whereIn('layout_type', ['header', 'footer', 'both'])->orderBy('name')->get(['id', 'name', 'layout_type']);
        $reportScopes = [];
        if (\App\Services\Accounting\BillingDossierReportService::isReportKey($template->system_template_key)) {
            foreach (['sales_project_id' => \App\Models\SalesProject::class, 'customer_id' => \App\Models\Customer::class, 'organization_id' => \App\Models\Organization::class] as $field => $model) {
                $reportScopes[$field] = $model::query()->where('tenant_id', $tenant->id)->pluck($field === 'sales_project_id' ? 'title' : 'name', 'id');
            }
        }
        $reportContents = collect($template->report_contents ?? [])->map(fn ($html) => $this->sanitizer->sanitize((string) $html))->all();

        return view('secretary.system-editor', compact('tenant', 'template', 'definition', 'layouts', 'reportScopes', 'reportContents') + [
            'branding' => $this->letters->branding($tenant), 'logo' => $this->assets->logo($tenant),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'kind' => ['nullable', 'in:all,documents,templates,system,layouts'],
            'page' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'in:draft,issued,cancelled'],
            'type' => ['nullable', Rule::in(array_keys(DocumentTemplate::TYPES))],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));
        $kind = $validated['kind'] ?? 'all';
        $templates = collect();
        if (! in_array($kind, ['documents', 'layouts'], true)) {
            $templates = DocumentTemplate::query()
                ->where('tenant_id', $tenant->id)
                ->whereNot(fn ($query) => $query->where('is_active', false)->where(fn ($query) => $query
                    ->where('name', OfficialLetterService::STANDARD_TEMPLATE)->orWhere('name', 'like', '% · Base SGC')))
                ->where('template_category', $kind === 'system' ? 'system' : 'custom')
                ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%");
                }))
                ->latest('updated_at')
                ->limit(60)
                ->get(['id', 'name', 'type', 'template_category', 'system_template_key', 'description', 'is_active', 'updated_at'])
                ->map(fn (DocumentTemplate $template): array => $this->templatePayload($tenant, $template));
            if (in_array($kind, ['all', 'templates'], true)) {
                $baseModels = collect(config('secretary.models'))->map(function (array $model, string $base) use ($tenant) {
                    [$type, $name, $description] = $model;
                    $params = ['tenant' => $tenant->slug, 'base' => $base];

                    return ['id' => 0, 'name' => $name, 'type' => DocumentTemplate::TYPES[$type], 'category' => 'institutional',
                        'description' => $description, 'active' => true, 'updated_at' => null,
                        'use_url' => route('secretary.documents.create', $params), 'edit_url' => route('secretary.templates.create', $params),
                        'preview_url' => route('secretary.models.preview', $params)];
                })->filter(fn ($model) => $search === '' || Str::contains(Str::lower($model['name'].' '.$model['description']), Str::lower($search)));
                $templates = $baseModels->values()->concat($templates);
            }
        }

        if ($kind === 'layouts') {
            $templates = PdfLayoutTemplate::query()->where('tenant_id', $tenant->id)
                ->when($search !== '', fn ($query) => $query->where('name', 'like', "%{$search}%"))
                ->latest('updated_at')->limit(60)->get(['id', 'name', 'layout_type', 'is_active', 'updated_at'])
                ->map(fn (PdfLayoutTemplate $layout): array => $this->layoutPayload($tenant, $layout));
        }

        $documents = null;
        $organizationDocuments = GeneratedDocument::query()->where('tenant_id', $tenant->id)->whereNull('documentable_type')
            ->whereDoesntHave('template', fn ($query) => $query->where('template_category', 'system'));
        if (! in_array($kind, ['templates', 'system', 'layouts'], true)) {
            $documents = (clone $organizationDocuments)
                ->with(['template:id,tenant_id,name,type', 'generator:id,name'])
                ->when($validated['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->when($validated['type'] ?? null, fn ($query, $type) => $query->whereHas('template', fn ($template) => $template->where('type', $type)))
                ->when($search !== '', fn ($query) => $query->where(fn ($searchQuery) => $searchQuery
                    ->where('title', 'like', "%{$search}%")
                    ->orWhere('document_settings->letter->subject', 'like', "%{$search}%")
                    ->orWhere('document_settings->letter->recipient', 'like', "%{$search}%")
                    ->orWhere('document_settings->letter->institution', 'like', "%{$search}%")
                    ->orWhere('document_settings->number', 'like', "%{$search}%")))
                ->latest('updated_at')
                ->paginate(12, ['id', 'tenant_id', 'template_id', 'title', 'status', 'signed_at', 'updated_at', 'document_settings', 'generated_by'])
                ->through(fn (GeneratedDocument $document): array => $this->documentPayload($tenant, $document));
        }

        return response()->json([
            'templates' => $templates,
            'documents' => $documents,
            'create_document_url' => route('secretary.documents.create', ['tenant' => $tenant->slug]),
            'create_template_url' => route('secretary.templates.create', ['tenant' => $tenant->slug]),
            'summary' => [
                'templates' => DocumentTemplate::query()->where('tenant_id', $tenant->id)->where('template_category', 'custom')->count(),
                'system' => DocumentTemplate::query()->where('tenant_id', $tenant->id)->where('template_category', 'system')->count(),
                'documents' => (clone $organizationDocuments)->count(),
                'signed' => (clone $organizationDocuments)
                    ->where(fn ($query) => $query->whereNotNull('signed_at')->orWhere('status', 'issued'))->count(),
                'layouts' => PdfLayoutTemplate::query()->where('tenant_id', $tenant->id)->count(),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function createTemplate(Request $request): View
    {
        $tenant = $this->tenant($request);

        $source = $request->integer('from') ? DocumentTemplate::query()->where('tenant_id', $tenant->id)
            ->where('template_category', 'custom')->findOrFail($request->integer('from')) : null;
        $base = $this->baseModel($request);

        return $this->editorView($tenant, 'template', null, [
            'name' => $source ? Str::limit($source->name, 160, '').' (cópia)' : ($base[1] ?? ''),
            'description' => $source?->description ?? $base[2] ?? '', 'type' => $source?->type ?? $base[0] ?? 'other', 'template_category' => 'custom',
            'content' => $source?->content ?? $base[3] ?? '<p><br></p>', 'paper_size' => $source?->paper_size ?? 'a4',
            'paper_orientation' => $source?->paper_orientation ?? 'portrait',
            'header_layout_id' => $source?->header_layout_id, 'footer_layout_id' => $source?->footer_layout_id, 'is_active' => true,
            'layout' => array_replace($source?->institutional_settings ?? [], ['default' => false]),
        ]);
    }

    public function editTemplate(Request $request, Tenant $routeTenant, DocumentTemplate $template): View
    {
        $tenant = $this->tenant($request);
        $this->assertTenantRecord($template, $tenant);

        if ($template->template_category === 'system') {
            return $this->systemEditor($tenant, $template, $this->systemDefinition($template->system_template_key));
        }

        return $this->editorView($tenant, 'template', $template->id, [
            'name' => $template->name, 'description' => $template->description, 'type' => $template->type,
            'content' => $template->content, 'paper_size' => $template->paper_size ?: 'a4',
            'paper_orientation' => $template->paper_orientation ?: 'portrait',
            'header_layout_id' => $template->header_layout_id, 'footer_layout_id' => $template->footer_layout_id,
            'is_active' => (bool) $template->is_active,
            'layout' => $template->institutional_settings ?? [],
        ]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $validated = $this->validateTemplate($request, $tenant, false);
        $validated['tenant_id'] = $tenant->id;
        $validated['template_category'] = 'custom';
        $validated['created_by'] = $request->user()->id;
        $template = new DocumentTemplate();
        $this->assets->locked($tenant, function () use ($tenant, $template, $validated): void {
            $validated['content'] = $this->assets->clean($tenant, $validated['content']);
            $this->letters->setDefault($template, $validated, $tenant);
        });

        $this->audit($request, $template, 'Modelo de documento criado');

        return response()->json(['message' => 'Modelo salvo.', 'id' => $template->id,
            'redirect_url' => route('secretary.templates.edit', ['tenant' => $tenant->slug, 'template' => $template])], 201);
    }

    public function updateTemplate(Request $request, Tenant $routeTenant, DocumentTemplate $template): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->assertTenantRecord($template, $tenant);
        if ($template->template_category === 'system') {
            $template->update($this->systemSettings($request, $tenant, $this->systemDefinition($template->system_template_key)));
            $this->audit($request, $template, 'Configuração de PDF atualizada');

            return response()->json(['message' => 'Configuração salva.']);
        }
        $validated = $this->validateTemplate($request, $tenant, false);
        $this->assets->locked($tenant, function () use ($tenant, $template, $validated): void {
            if ($template->template_category === 'custom') {
                $validated['content'] = $this->assets->clean($tenant, $validated['content'], previousHtml: $template->content);
                abort_if($template->type !== $validated['type'] && $template->generatedDocuments()->withTrashed()->exists(), 409, 'Duplique o modelo para alterar o tipo.');
            }
            $this->letters->setDefault($template, $validated, $tenant);
        });

        $this->audit($request, $template, 'Modelo de documento atualizado');

        return response()->json(['message' => 'Modelo atualizado.']);
    }

    public function createDocument(Request $request): View
    {
        $tenant = $this->tenant($request);
        $base = $this->baseModel($request);
        if ($sourceId = $request->integer('from_document')) {
            $source = GeneratedDocument::query()->where('tenant_id', $tenant->id)->findOrFail($sourceId);
            $this->assertSecretaryDocument($source, $tenant);
            $settings = $source->document_settings ?? [];

            return $this->editorView($tenant, 'document', null, [
                'title' => Str::limit($source->title, 200, '').' (cópia)', 'template_id' => $source->template_id,
                'content' => $source->content, 'status' => 'draft', 'type' => $source->template?->type ?? 'other',
                'letter' => array_replace($this->letters->defaults($tenant), $settings['letter'] ?? [], ['date' => now('America/Sao_Paulo')->toDateString()]),
            ] + collect($settings)->only(['layout', 'paper_size', 'paper_orientation', 'header_layout_id', 'footer_layout_id'])->all());
        }
        $template = null;
        $preferredType = $request->validate(['type' => ['nullable', Rule::in(array_keys(DocumentTemplate::TYPES))]])['type'] ?? null;
        if ($request->integer('template')) {
            $template = DocumentTemplate::query()->where('tenant_id', $tenant->id)->where('template_category', 'custom')
                ->where('is_active', true)->findOrFail($request->integer('template'));
        } elseif (! $base && ! $request->boolean('example')) {
            $template = DocumentTemplate::query()->where('tenant_id', $tenant->id)->where('type', $preferredType ?? OfficialLetterService::TYPE)->where('template_category', 'custom')
                ->where('is_active', true)->where('institutional_settings->default', true)->first();
        }
        if ($preferredType && ! $template && ! $base) {
            $base = collect(config('secretary.models'))->first(fn (array $model) => $model[0] === $preferredType);
        }
        $type = $template?->type ?? $base[0] ?? $preferredType ?? OfficialLetterService::TYPE;
        $content = $template?->content ?? $base[3] ?? '<p><br></p>';
        $letter = $this->letters->defaults($tenant);
        if ($request->boolean('example') && $tenant->slug === 'ascoppa') {
            $letter = array_replace($letter, [
                'institution' => 'CODEVASF', 'subject' => 'Avaliação e manutenção de máquinas e equipamentos',
                'salutation' => 'Prezados Senhores,', 'date' => null,
            ]);
            $content = '<p>Solicitamos apoio técnico para a avaliação e a manutenção das máquinas de costura utilizadas pela associação, incluindo o reparo de uma máquina que deixou de funcionar.</p>'
                .'<p>Solicitamos também a avaliação da folga mecânica no conjunto utilizado no gradeamento e a verificação da necessidade de troca de óleo do trator.</p>';
        }

        return $this->editorView($tenant, 'document', null, [
            'title' => $template?->name ?? $base[1] ?? DocumentTemplate::TYPES[$type], 'template_id' => $template?->id, 'content' => $content,
            'type' => $type, 'letter' => $letter, 'layout' => $template?->institutional_settings ?? [],
            'status' => 'draft', 'paper_size' => $template?->paper_size ?: 'a4',
            'paper_orientation' => $template?->paper_orientation ?: 'portrait',
            'header_layout_id' => $template?->header_layout_id, 'footer_layout_id' => $template?->footer_layout_id,
        ]);
    }

    public function editDocument(Request $request, Tenant $routeTenant, GeneratedDocument $document): View
    {
        $tenant = $this->tenant($request);
        $this->assertSecretaryDocument($document, $tenant);
        $document->load('template');
        $settings = $document->document_settings ?: [];

        return $this->editorView($tenant, 'document', $document->id, [
            'title' => $document->title, 'template_id' => $document->template_id, 'content' => $document->content,
            'status' => $document->status ?: 'draft',
            'signed' => $document->signed_at !== null || $document->status !== 'draft' || ! $this->access->allows($request->user(), $tenant, 'edit'),
            'type' => $document->template?->type ?? 'other',
            'letter' => $settings['letter'] ?? $this->letters->defaults($tenant),
            'requested_sequence' => $settings['requested_sequence'] ?? null,
            'layout' => $settings['layout'] ?? [], 'revision' => $settings['revision'] ?? 0,
            'number' => $settings['number'] ?? null, 'cancellation' => $settings['cancellation_reason'] ?? null,
            'history' => DB::table('generated_document_revisions as revisions')->leftJoin('users', 'users.id', 'revisions.user_id')
                ->where('generated_document_id', $document->id)->latest('revision')->limit(50)
                ->get(['revision', 'event', 'name', 'revisions.created_at']),
            'archived' => ! empty($settings['pdf']),
            'paper_size' => $settings['paper_size'] ?? $document->template?->paper_size ?? 'a4',
            'paper_orientation' => $settings['paper_orientation'] ?? $document->template?->paper_orientation ?? 'portrait',
            'header_layout_id' => array_key_exists('header_layout_id', $settings) ? $settings['header_layout_id'] : $document->template?->header_layout_id,
            'footer_layout_id' => array_key_exists('footer_layout_id', $settings) ? $settings['footer_layout_id'] : $document->template?->footer_layout_id,
        ]);
    }

    public function storeDocument(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $validated = $this->validateDocument($request, $tenant);
        $template = ! empty($validated['template_id'])
            ? DocumentTemplate::query()->where('tenant_id', $tenant->id)->where('template_category', 'custom')->findOrFail($validated['template_id'])
            : $this->letters->template($tenant, $request->user()->id, $validated['type'] ?? (! empty($validated['letter']) ? OfficialLetterService::TYPE : 'other'));
        $document = $this->assets->locked($tenant, function () use ($validated, $template, $tenant, $request): GeneratedDocument {
            $document = GeneratedDocument::query()->forceCreate([
                'tenant_id' => $tenant->id, 'template_id' => $template->id, 'title' => $validated['title'],
                'content' => $this->assets->clean($tenant, $validated['content']), 'status' => 'draft',
                'document_settings' => $this->documentSettings($validated, $template) + ['revision' => 1],
                'generated_by' => $request->user()->id,
                'last_edited_by' => $request->user()->id,
            ]);
            $this->letters->snapshot($document, 'created', $request->user()->id);
            return $document;
        });
        $this->audit($request, $document, 'Documento criado');

        return response()->json(['message' => 'Rascunho salvo.', 'id' => $document->id,
            'revision' => $document->document_settings['revision'] ?? null,
            'recovery_key' => 'sgc-secretary:'.$request->user()->id.':'.$tenant->id.':'.$document->id,
            'preview_url' => route('secretary.documents.preview', ['tenant' => $tenant->slug, 'document' => $document]),
            'redirect_url' => route('secretary.documents.edit', ['tenant' => $tenant->slug, 'document' => $document])], 201);
    }

    public function updateDocument(Request $request, Tenant $routeTenant, GeneratedDocument $document): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->assertSecretaryDocument($document, $tenant);
        $validated = $this->validateDocument($request, $tenant);
        $document = $this->assets->locked($tenant, function () use ($request, $document, $tenant, $validated) {
            $locked = GeneratedDocument::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($document->id);
            abort_unless($locked->status === 'draft' && $locked->signed_at === null, 409, 'Este documento está fechado para edição.');
            $revision = (int) ($locked->document_settings['revision'] ?? 0);
            if ($revision > 0 || isset($validated['revision'])) {
                $this->letters->assertRevision($locked, (int) ($validated['revision'] ?? -1));
            }
            $template = empty($validated['template_id']) ? $locked->template : DocumentTemplate::query()
                ->where('tenant_id', $tenant->id)->where('template_category', 'custom')->findOrFail($validated['template_id']);
            abort_if($locked->template?->type !== $template?->type, 422, 'Não é possível alterar o tipo de um documento existente.');
            $locked->update([
                'title' => $validated['title'], 'content' => $this->assets->clean($tenant, $validated['content'], previousHtml: $locked->content),
                'template_id' => $template?->id ?? $locked->template_id,
                'document_settings' => $this->documentSettings($validated, $template) + ['revision' => $revision + 1],
                'last_edited_by' => $request->user()->id,
            ]);
            if (empty($validated['autosave'])) {
                $this->letters->snapshot($locked, 'saved', $request->user()->id);
            }
            return $locked;
        });
        if (empty($validated['autosave'])) {
            $this->audit($request, $document, 'Documento atualizado');
        }

        return response()->json(['message' => 'Alterações salvas.', 'updated_at' => $document->updated_at?->format('H:i'), 'revision' => $document->document_settings['revision'] ?? null]);
    }

    public function destroyDocument(Request $request, Tenant $routeTenant, GeneratedDocument $document): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->assertSecretaryDocument($document, $tenant);
        DB::transaction(function () use ($request, $document, $tenant): void {
            $locked = GeneratedDocument::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($document->id);
            abort_if($locked->signed_at !== null || ($locked->status && $locked->status !== 'draft'), 409, 'Somente rascunhos podem ser excluídos.');
            $this->audit($request, $locked, 'Rascunho de documento excluído');
            $locked->delete();
        });

        return response()->json(['message' => 'Rascunho excluído.']);
    }

    public function destroyTemplate(Request $request, Tenant $routeTenant, DocumentTemplate $template): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->assertTenantRecord($template, $tenant);
        abort_if($template->template_category === 'system', 409, 'Modelos de PDF do sistema devem ser desativados, não excluídos.');
        abort_if($template->generatedDocuments()->withTrashed()->exists(), 409, 'Este modelo já possui documentos. Desative-o para preservar o histórico.');
        $this->audit($request, $template, 'Modelo de documento excluído');
        $template->delete();

        return response()->json(['message' => 'Modelo excluído.']);
    }

    public function createLayout(Request $request): View
    {
        $tenant = $this->tenant($request);
        $base = $request->query('base');
        $preset = is_string($base) ? (config('secretary.fragments')[$base] ?? null) : null;

        return $this->editorView($tenant, 'layout', null, [
            'name' => $preset[1] ?? '', 'layout_type' => $preset[0] ?? 'header',
            'content' => $preset[2] ?? '<p><strong>{{cooperativa.nome}}</strong></p>',
            'estimated_height_mm' => match (true) {
                ($preset[0] ?? 'header') === 'footer' => 14,
                $base === 'centered' => 34,
                $base === 'compact' => 14,
                default => 22,
            }, 'is_active' => true,
        ]);
    }

    public function previewLayout(Request $request)
    {
        $tenant = $this->tenant($request);
        $fields = $this->validateLayout($request);
        $sample = new GeneratedDocument([
            'title' => $fields['name'],
            'content' => '<h2>Corpo do documento</h2><p>Exemplo de conteúdo para conferir a posição e o espaço reservado ao layout.</p>',
            'document_settings' => $this->documentSettings(['type' => 'report', 'letter' => $this->letters->defaults($tenant)]),
        ]);
        $layout = new PdfLayoutTemplate($fields);

        return $this->pdfResponse($this->letters->render($tenant, $sample, 'AMOSTRA', $layout)['bytes'], 'previa-layout.pdf');
    }

    public function reportTable(Request $request, \App\Services\DeliveryReportService $reports): JsonResponse
    {
        $tenant = $this->tenant($request);
        $projects = \App\Models\SalesProject::query()->where('tenant_id', $tenant->id);
        if ($request->isMethod('get')) {
            $filters = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
            return response()->json($projects->when($filters['search'] ?? null, fn ($query, $term) => $query->where('title', 'like', '%'.$term.'%'))
                ->orderBy('title')->limit(60)->get(['id','title']))->header('Cache-Control', 'private, no-store');
        }
        $filters = $request->validate([
            'project' => ['required','integer','min:1'],
            'type' => ['required', Rule::in($reports::TYPES)],
            'date_from' => ['required','date_format:Y-m-d'],
            'date_to' => ['required','date_format:Y-m-d','after_or_equal:date_from'],
        ]);
        abort_if(\Illuminate\Support\Carbon::parse($filters['date_from'])->diffInDays($filters['date_to']) > 92, 422, 'Selecione um período de até 93 dias.');
        $project = $projects->findOrFail($filters['project']);
        $report = $reports->build($project, $filters);
        $deliveries = $report['groups']->flatMap(fn ($group) => $group['deliveries']);
        abort_if($deliveries->isEmpty(), 422, 'Nenhuma entrega foi encontrada no período.');
        abort_if($deliveries->count() > 150, 422, 'Selecione um período menor para importar até 150 linhas.');
        $subject = match ($filters['type']) { 'product' => 'product', 'customer' => 'customer', default => 'associate' };
        $columns = ['date', $subject, ...($subject === 'product' ? [] : ['product']), 'distributed_quantity', 'gross_value'];
        $headings = array_map(fn ($key) => match ($key) {
            'customer' => 'Cliente',
            'associate' => $tenant->associateTerm(),
            default => $reports::COLUMNS[$key],
        }, $columns);
        $rows = $deliveries->map(fn (array $row) => array_map(fn ($key) => match ($key) {
            'distributed_quantity' => \App\Support\PdfQuantityFormatter::format((float) $row['distributed_quantity']).' '.($row['unit'] ?? ''),
            'gross_value' => 'R$ '.number_format((float) ($row['gross'] ?? 0), 2, ',', '.'),
            default => $row[$key] ?? '',
        }, $columns))->values();

        return response()->json(['headings' => $headings, 'rows' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function editLayout(Request $request, Tenant $routeTenant, PdfLayoutTemplate $layout): View
    {
        $tenant = $this->tenant($request);
        $this->assertTenantRecord($layout, $tenant);

        return $this->editorView($tenant, 'layout', $layout->id, [
            'name' => $layout->name, 'layout_type' => $layout->layout_type, 'content' => $layout->content,
            'estimated_height_mm' => $layout->estimated_height_mm ?: 22, 'is_active' => (bool) $layout->is_active,
        ]);
    }

    public function storeLayout(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $validated = $this->validateLayout($request);
        $validated['tenant_id'] = $tenant->id;
        $validated['created_by'] = $request->user()->id;
        $layout = $this->assets->locked($tenant, function () use ($tenant, $validated): PdfLayoutTemplate {
            $validated['content'] = $this->assets->clean($tenant, $validated['content']);

            return PdfLayoutTemplate::query()->create($validated);
        });
        $this->audit($request, $layout, 'Layout de PDF criado');

        return response()->json(['message' => 'Layout salvo.', 'id' => $layout->id,
            'redirect_url' => route('secretary.layouts.edit', ['tenant' => $tenant->slug, 'layout' => $layout])], 201);
    }

    public function updateLayout(Request $request, Tenant $routeTenant, PdfLayoutTemplate $layout): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->assertTenantRecord($layout, $tenant);
        $validated = $this->validateLayout($request);
        $this->assets->locked($tenant, function () use ($tenant, $layout, $validated): void {
            $validated['content'] = $this->assets->clean($tenant, $validated['content'], previousHtml: $layout->content);
            $layout->update($validated);
        });
        $this->audit($request, $layout, 'Layout de PDF atualizado');

        return response()->json(['message' => 'Layout atualizado.']);
    }

    public function destroyLayout(Request $request, Tenant $routeTenant, PdfLayoutTemplate $layout): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->assertTenantRecord($layout, $tenant);
        $used = DocumentTemplate::query()->where('tenant_id', $tenant->id)->where(function ($query) use ($layout): void {
            $query->where('header_layout_id', $layout->id)->orWhere('footer_layout_id', $layout->id)
                ->orWhere('cover_layout_id', $layout->id)->orWhere('back_cover_layout_id', $layout->id);
        })->exists();
        $used = $used || GeneratedDocument::withTrashed()->where('tenant_id', $tenant->id)
            ->where(fn ($query) => $query->where('document_settings->header_layout_id', $layout->id)
                ->orWhere('document_settings->footer_layout_id', $layout->id))->exists();
        abort_if($used, 409, 'Este layout está em uso. Substitua-o nos modelos antes de excluir.');
        $this->audit($request, $layout, 'Layout de PDF excluído');
        $layout->delete();

        return response()->json(['message' => 'Layout excluído.']);
    }

    public function previewTemplate(Request $request, Tenant $routeTenant, DocumentTemplate $template)
    {
        $tenant = $this->tenant($request);
        $this->assertTenantRecord($template, $tenant);
        abort_unless($template->template_category === 'custom', 422, 'Use os fluxos do sistema para pré-visualizar este PDF.');

        $document = new GeneratedDocument(['title' => $template->name, 'content' => $template->content,
            'document_settings' => $this->documentSettings(['letter' => $this->letters->defaults($tenant)], $template)]);

        return $this->pdfResponse($this->letters->render($tenant, $document)['bytes'], Str::slug($template->name).'.pdf');
    }

    public function previewModel(Request $request, Tenant $routeTenant, string $base)
    {
        $tenant = $this->tenant($request);
        $model = config('secretary.models')[$base] ?? null;
        abort_unless($model, 404);
        [$type, $name, , $content] = $model;
        $letter = array_replace($this->letters->defaults($tenant), [
            'recipient' => 'Pessoa destinatária', 'institution' => 'Instituição de exemplo',
            'subject' => 'Assunto de exemplo', 'salutation' => 'Prezados Senhores,',
            'signatory' => 'Pessoa signatária', 'signatory_position' => 'Representante da organização',
        ]);
        $settings = $this->documentSettings(['type' => $type, 'letter' => $letter, 'layout' => ['footer' => 'Amostra de modelo']]);
        $document = new GeneratedDocument(['title' => $name, 'content' => $content, 'document_settings' => $settings]);

        return $this->pdfResponse($this->letters->render($tenant, $document, 'EXEMPLO')['bytes'], 'modelo-'.$base.'.pdf');
    }

    public function previewLetterContents(Request $request)
    {
        $tenant = $this->tenant($request);
        abort_unless($this->access->allows($request->user(), $tenant, 'create')
            || $this->access->allows($request->user(), $tenant, 'edit')
            || $this->access->allows($request->user(), $tenant, 'templates'), 403);
        $fields = $this->validateDocument($request, $tenant);
        $settings = $this->documentSettings($fields);
        $number = $this->letters->nextNumber($tenant, $settings);
        if ($request->boolean('number_only')) {
            return response()->json($number)->header('Cache-Control', 'private, no-store');
        }
        $document = new GeneratedDocument([
            'title' => $fields['title'], 'content' => $fields['content'],
            'document_settings' => $settings,
        ]);

        return $this->pdfResponse($this->letters->render($tenant, $document, $number['number'])['bytes'], 'previa-documento.pdf');
    }

    public function previewDocument(Request $request, Tenant $routeTenant, GeneratedDocument $document, TemplatedPdfService $pdfService)
    {
        $tenant = $this->tenant($request);
        $this->assertSecretaryDocument($document, $tenant);
        $document->load('template');
        $settings = $document->document_settings ?: [];
        if (! empty($settings['pdf']) || $this->isLetter($document) || isset($settings['type']) || $document->status === 'draft') {
            $filename = Str::slug(($settings['number'] ?? 'rascunho').' '.$document->title).'.pdf';
            $disposition = $request->boolean('download') ? 'attachment' : 'inline';
            if (! empty($settings['pdf']) || ($this->isLetter($document) && in_array($document->status, ['issued', 'cancelled'], true))) {
                $path = $settings['pdf'] ?? '';
                abort_unless(str_starts_with($path, 'tenants/'.$tenant->id.'/secretary/issued/') && Storage::disk('local')->exists($path), 404, 'PDF arquivado não encontrado.');

                return Storage::disk('local')->response($path, $filename, [
                    'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
                ], $disposition);
            }

            $document->document_settings = $settings + $this->documentSettings(['letter' => $this->letters->defaults($tenant)], $document->template);

            return $this->pdfResponse($this->letters->render($tenant, $document)['bytes'], $filename, $disposition);
        }
        abort_unless($document->template, 404);
        $template = $document->template->replicate();
        $template->content = $this->assets->clean($tenant, $document->content, true, $document->content);
        foreach (['paper_size', 'paper_orientation', 'header_layout_id', 'footer_layout_id'] as $key) {
            if (array_key_exists($key, $settings)) {
                $template->{$key} = $settings[$key];
            }
        }
        $template->name = $document->title;

        return $this->inlinePdf($pdfService->generateCustomTemplate($template), Str::slug($document->title).'.pdf');
    }

    public function issueDocument(Request $request, Tenant $routeTenant, GeneratedDocument $document): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->assertSecretaryDocument($document, $tenant);
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $document = $this->letters->issue($tenant, $document, $request->user()->id, (int) $data['revision']);
        if ($this->isLetter($document)) {
            $this->queueDriveCopy($document);
        }

        return response()->json(['message' => 'Documento emitido.', 'number' => $document->document_settings['number']]);
    }

    public function cancelDocument(Request $request, Tenant $routeTenant, GeneratedDocument $document): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->assertSecretaryDocument($document, $tenant);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'confirmation' => ['required', 'string', 'max:45'],
        ], ['confirmation.required' => 'Digite o número do documento para confirmar.']);
        DB::transaction(function () use ($document, $tenant, $data, $request): void {
            $document = GeneratedDocument::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($document->id);
            abort_unless(! empty($document->document_settings['pdf']) && $document->status === 'issued', 409, 'Somente documentos emitidos pela secretaria podem ser cancelados.');
            $settings = $document->document_settings;
            if ($data['confirmation'] !== ($settings['number'] ?? null)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['confirmation' => 'Digite o número do documento para confirmar.']);
            }
            $settings['cancellation_reason'] = $data['reason'];
            $settings['cancelled_at'] = now()->toIso8601String();
            $settings['cancelled_by'] = $request->user()->id;
            $settings['revision']++;
            $document->update(['status' => 'cancelled', 'document_settings' => $settings, 'last_edited_by' => $request->user()->id]);
            $this->letters->snapshot($document, 'cancelled', $request->user()->id);
        });

        return response()->json(['message' => 'Ofício cancelado.']);
    }

    public function previewRevision(Request $request, Tenant $routeTenant, GeneratedDocument $document, int $revision)
    {
        $tenant = $this->tenant($request);
        $this->assertSecretaryDocument($document, $tenant);
        $entry = DB::table('generated_document_revisions')->where('generated_document_id', $document->id)->where('revision', $revision)->first();
        abort_unless($entry, 404);
        if (in_array($entry->event, ['issued', 'cancelled'], true)) {
            return $this->previewDocument($request, $routeTenant, $document, app(TemplatedPdfService::class));
        }
        $snapshot = new GeneratedDocument(json_decode($entry->snapshot, true, flags: JSON_THROW_ON_ERROR));

        return $this->pdfResponse($this->letters->render($tenant, $snapshot)['bytes'], 'rascunho-revisao-'.$revision.'.pdf');
    }

    public function listImages(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $filters = $request->validate(['page' => ['nullable','integer','min:1'], 'search' => ['nullable','string','max:100']]);
        $images = $this->assets->images($tenant)
            ->when($filters['search'] ?? null, fn ($query, $name) => $query->where('name', 'like', '%'.$name.'%'))
            ->latest('id')->paginate(15, ['id','name','size']);
        $drive = Schema::hasTable('cloud_documents') ? CloudDocument::query()->where('tenant_id', $tenant->id)
            ->where('provider', 'google_drive')->where('document_type', 'secretary_image')
            ->whereIn('documentable_id', $images->getCollection()->modelKeys())->pluck('status', 'documentable_id') : collect();

        return response()->json([
            'images' => $images->through(fn (Document $image) => ['name' => $image->name, 'url' => $this->assets->url($tenant, $image->id),
                'size' => $image->size, 'drive' => $drive[$image->id] ?? null]),
            'used' => $this->assets->usage($tenant),
            'quota' => $this->assets->quota(),
            'can_remove' => $this->access->allows($request->user(), $tenant, 'templates'),
        ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function showImage(Request $request, Tenant $routeTenant, int $image)
    {
        $tenant = $this->tenant($request);
        $image = $this->assets->images($tenant)->findOrFail($image);
        abort_unless(Storage::disk('local')->exists($image->path), 404);

        return Storage::disk('local')->response($image->path, null, [
            'Content-Type' => $image->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function uploadImage(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $validated = $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $image = $this->assets->upload($tenant, $validated['image'], $request->user()->id);
        if (Schema::hasTable('tenant_cloud_storage_connections') && TenantCloudStorageConnection::query()
            ->where('tenant_id', $tenant->id)->where('provider', 'google_drive')->where('status', 'active')->exists()) {
            try {
                if (config('queue.default') === 'sync') {
                    SyncTenantStoredFileToDrive::dispatch(Document::class, $image->id)->afterResponse();
                } else {
                    SyncTenantStoredFileToDrive::dispatch(Document::class, $image->id);
                }
            } catch (\Throwable $error) {
                report($error);
            }
        }

        return response()->json(['url' => $this->assets->url($tenant, $image->id), 'name' => $image->name], 201);
    }

    public function removeImage(Request $request, Tenant $routeTenant, int $image): JsonResponse
    {
        $tenant = $this->tenant($request);
        abort_unless($this->access->allows($request->user(), $tenant, 'templates'), 403);
        $this->assets->remove($tenant, $image);

        return response()->json(['message' => 'Imagem removida da biblioteca.']);
    }

    public function importMarkdown(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['markdown' => ['required', 'string', 'max:100000']]);
        $html = Str::markdown($data['markdown'], ['html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]);

        return response()->json(['html' => $this->assets->clean($tenant, $html)])->header('Cache-Control', 'private, no-store');
    }

    public function storeSnippet(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        abort_unless($this->access->allows($request->user(), $tenant, 'templates'), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'text' => ['required', 'string', 'max:4000']]);
        abort_if(array_key_exists($data['name'], config('secretary.snippets')), 422, 'Escolha outro nome para o trecho.');
        DB::transaction(function () use ($tenant, $data): void {
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $settings = $locked->document_settings ?? [];
            $snippets = $settings['secretary_snippets'] ?? [];
            abort_if(count($snippets) >= 100 && ! array_key_exists($data['name'], $snippets), 422, 'A organização atingiu o limite de 100 trechos.');
            $snippets[$data['name']] = $data['text'];
            $settings['secretary_snippets'] = $snippets;
            $locked->update(['document_settings' => $settings]);
        });

        return response()->json($data, 201)->header('Cache-Control', 'private, no-store');
    }

    public function layoutFragment(Request $request, Tenant $routeTenant, PdfLayoutTemplate $layout): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->assertTenantRecord($layout, $tenant);
        abort_unless(in_array($layout->layout_type, ['header', 'footer', 'both'], true), 404);

        return response()->json([
            'html' => $this->assets->clean($tenant, $layout->content, previousHtml: $layout->content),
            'height' => $layout->estimated_height_mm,
        ])
            ->header('Cache-Control', 'private, no-store');
    }

    private function validateTemplate(Request $request, Tenant $tenant, bool $system): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:180'], 'description' => ['nullable', 'string', 'max:500'],
            'paper_size' => ['required', Rule::in(array_keys(DocumentTemplate::PAPER_SIZES))],
            'paper_orientation' => ['required', Rule::in(array_keys(DocumentTemplate::PAPER_ORIENTATIONS))],
            'header_layout_id' => ['nullable', 'integer'], 'footer_layout_id' => ['nullable', 'integer'],
            'is_active' => ['required', 'boolean'],
        ];
        if ($system) {
            $rules += ['visible_sections' => ['array'], 'visible_sections.*' => ['string'], 'visible_columns' => ['array'],
                'visible_columns.*' => ['string'], 'table_scale' => ['required', Rule::in([70, 80, 90, 100])],
                'consent_enabled' => ['required', 'boolean'], 'consent_position' => ['required', Rule::in(['before', 'after', 'both'])],
                'consent_content_before' => ['nullable', 'string', 'max:100000'], 'consent_content' => ['nullable', 'string', 'max:100000'],
                'show_recipient_signature' => ['required', 'boolean'], 'show_representative_signature' => ['required', 'boolean'],
                'show_verification_qr' => ['sometimes', 'boolean'],
                'show_issued_date' => ['sometimes', 'boolean'],
                'show_generation_timestamp' => ['sometimes', 'boolean'],
                'receipt_dates' => ['sometimes', 'array:transaction_mode,transaction_date,issued_date'],
                'receipt_dates.transaction_mode' => ['sometimes', Rule::in(array_keys(\App\Services\ReceiptDatePresentation::MODES))],
                'receipt_dates.transaction_date' => ['required_if:receipt_dates.transaction_mode,custom', 'nullable', 'date_format:Y-m-d'],
                'receipt_dates.issued_date' => ['nullable', 'date_format:Y-m-d'],
                'color_theme' => ['required', Rule::in(array_keys(DocumentTemplate::COLOR_THEMES))]];
            $rules['project_type'] = ['nullable', 'string', 'max:80'];
            if (Schema::hasColumn('document_templates', 'report_contents')) {
                $rules += ['report_contents' => ['nullable', 'array'], 'report_contents.*' => ['nullable', 'string', 'max:100000'],
                    'section_order' => ['nullable', 'array', 'max:30'], 'section_order.*' => ['string', 'max:60']];
                foreach (['sales_project_id' => 'sales_projects', 'customer_id' => 'customers', 'organization_id' => 'organizations'] as $field => $table) {
                    $rules[$field] = ['nullable', 'integer', Rule::exists($table, 'id')->where('tenant_id', $tenant->id)->whereNull('deleted_at')];
                }
            }
        } else {
            $rules += ['type' => ['required', Rule::in(array_keys(DocumentTemplate::TYPES))], 'content' => ['required', 'string', 'max:1500000']] + $this->letters->rules();
        }
        $validated = $request->validate($rules);
        $this->validateLayouts($tenant, $validated);

        if (! $system) {
            $validated['institutional_settings'] = $this->letters->layoutFor($validated['type'], $validated['layout'] ?? []);
        }
        unset($validated['layout'], $validated['letter']);

        return $validated;
    }

    private function validateDocument(Request $request, Tenant $tenant): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:220'], 'content' => ['required', 'string', 'max:1500000'],
            'template_id' => ['nullable', 'integer'], 'paper_size' => ['required', Rule::in(array_keys(DocumentTemplate::PAPER_SIZES))],
            'paper_orientation' => ['required', Rule::in(array_keys(DocumentTemplate::PAPER_ORIENTATIONS))],
            'header_layout_id' => ['nullable', 'integer'], 'footer_layout_id' => ['nullable', 'integer'],
            'revision' => ['nullable', 'integer', 'min:0'], 'autosave' => ['nullable', 'boolean'],
            'type' => ['nullable', Rule::in(array_keys(DocumentTemplate::TYPES))],
            'requested_sequence' => ['nullable', 'integer', 'between:1,999999999'],
        ] + $this->letters->rules());
        $this->validateLayouts($tenant, $validated);

        return $validated;
    }

    private function validateLayout(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'layout_type' => ['required', Rule::in(array_keys(PdfLayoutTemplate::LAYOUT_TYPES))],
            'content' => ['required', 'string', 'max:500000'],
            'estimated_height_mm' => ['required', 'integer', 'min:8', 'max:100'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    private function validateLayouts(Tenant $tenant, array $data): void
    {
        foreach (['header_layout_id', 'footer_layout_id'] as $key) {
            if (! empty($data[$key])) {
                abort_unless(PdfLayoutTemplate::query()->where('tenant_id', $tenant->id)->whereIn('layout_type', [Str::before($key, '_'), 'both'])->whereKey($data[$key])->exists(), 422, 'Layout inválido para esta organização.');
            }
        }
    }

    private function baseModel(Request $request): ?array
    {
        $key = $request->query('base', $request->boolean('standard') ? 'correspondence' : null);
        abort_if($key !== null && (! is_string($key) || ! array_key_exists($key, config('secretary.models'))), 404);

        return $key === null ? null : config('secretary.models')[$key];
    }

    private function documentSettings(array $data, ?DocumentTemplate $template = null): array
    {
        $type = $template?->type ?? $data['type'] ?? OfficialLetterService::TYPE;

        return collect($data)->only(['paper_size', 'paper_orientation', 'header_layout_id', 'footer_layout_id', 'requested_sequence'])->all() + [
            'type' => $type,
            'paper_size' => $template?->paper_size ?: 'a4', 'paper_orientation' => $template?->paper_orientation ?: 'portrait',
            'header_layout_id' => $template?->header_layout_id, 'footer_layout_id' => $template?->footer_layout_id,
            'letter' => $data['letter'] ?? [],
            'layout' => $this->letters->layoutFor($type, array_replace($template?->institutional_settings ?? [], $data['layout'] ?? [])),
        ];
    }

    private function editorView(Tenant $tenant, string $mode, ?int $recordId, array $record): View
    {
        if ($mode !== 'layout') {
            $record['layout'] = $this->letters->layoutFor($record['type'] ?? 'other', $record['layout'] ?? []);
        }
        if (! empty($record['content'])) {
            $content = (string) $record['content'];
            $record['content'] = $this->assets->clean($tenant, $content, previousHtml: $recordId ? $content : null);
        }
        $layoutIds = array_filter([$record['header_layout_id'] ?? null, $record['footer_layout_id'] ?? null]);
        $layouts = PdfLayoutTemplate::query()->where('tenant_id', $tenant->id)
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $layoutIds))
            ->orderBy('name')->get(['id', 'name', 'layout_type'])->groupBy('layout_type');
        foreach (['header', 'footer'] as $kind) {
            $layouts[$kind] = ($layouts[$kind] ?? collect())->concat($layouts['both'] ?? []);
        }
        $sourceTemplate = ! empty($record['template_id']) ? DocumentTemplate::query()
            ->where('tenant_id', $tenant->id)->where('template_category', 'custom')->find($record['template_id'], ['id', 'name']) : null;
        $variables = [
            'Organização, datas e documento' => array_filter(PdfLayoutTemplate::getAvailableVariables(), fn ($token) =>
                Str::startsWith($token, ['{{cooperativa.', '{{data.']) || $token === '{{documento.titulo}}', ARRAY_FILTER_USE_KEY),
            'Dados do expediente' => [
                '{{document.title}}' => 'Título do documento', '{{document.number}}' => 'Número do documento',
                '{{document.city}}' => 'Local do documento',
                '{{document.date_long}}' => 'Data do documento por extenso', '{{document.subject}}' => 'Assunto',
                '{{recipient.name}}' => 'Destinatário', '{{recipient.position}}' => 'Cargo do destinatário',
                '{{recipient.institution}}' => 'Instituição do destinatário', '{{signatory.name}}' => 'Signatário',
                '{{signatory.position}}' => 'Cargo do signatário',
            ],
            'Identidade do timbre' => [
                '{{organization.name}}' => 'Nome definido no timbre', '{{organization.acronym}}' => 'Sigla da organização',
                '{{organization.logo}}' => 'Logotipo do timbre', '{{organization.address}}' => 'Endereço institucional',
                '{{organization.document_number}}' => 'CNPJ da organização',
            ],
        ];
        if ($mode === 'document' && empty($record['number'])) {
            $record['next_number'] = $this->letters->nextNumber($tenant, $record)['number'];
        }
        return view('secretary.editor', compact('tenant', 'mode', 'recordId', 'record', 'layouts', 'sourceTemplate') + [
            'variables' => $variables,
            'branding' => $this->letters->branding($tenant),
            'letterLogo' => $mode === 'layout' ? null : $this->assets->logo($tenant),
            'defaultFields' => $this->letters->defaults($tenant),
            'canImportReports' => request()->user()->hasRoleInTenant('registrador_entregas', $tenant->id),
            'snippets' => config('secretary.snippets') + (data_get($tenant->document_settings, 'secretary_snippets') ?? []),
            'abilities' => collect(array_keys(SecretaryAccess::PERMISSIONS))->mapWithKeys(fn ($action) => [$action => $this->access->allows(request()->user(), $tenant, $action)])->all(),
        ]);
    }

    private function templatePayload(Tenant $tenant, DocumentTemplate $template): array
    {
        return ['id' => (int) $template->id, 'name' => $template->name,
            'type' => DocumentTemplate::TYPES[$template->type] ?? 'Documento', 'category' => $template->template_category,
            'description' => $template->description, 'active' => (bool) $template->is_active,
            'updated_at' => $template->updated_at?->format('d/m/Y'),
            'edit_url' => route('secretary.templates.edit', ['tenant' => $tenant->slug, 'template' => $template]),
            'preview_url' => $template->template_category === 'custom'
                ? route('secretary.templates.preview', ['tenant' => $tenant->slug, 'template' => $template]) : null,
            'use_url' => $template->template_category === 'custom'
                ? route('secretary.documents.create', ['tenant' => $tenant->slug, 'template' => $template]) : null];
    }

    private function documentPayload(Tenant $tenant, GeneratedDocument $document): array
    {
        return ['id' => (int) $document->id, 'title' => $document->title, 'template' => $document->template?->name,
            'type' => DocumentTemplate::TYPES[$document->template?->type] ?? 'Documento',
            'signed' => $document->signed_at !== null, 'status' => $document->status ?: 'draft',
            'number' => $document->document_settings['number'] ?? null,
            'recipient' => data_get($document->document_settings, 'letter.recipient') ?: data_get($document->document_settings, 'letter.institution'),
            'subject' => data_get($document->document_settings, 'letter.subject'),
            'date' => data_get($document->document_settings, 'letter.date'),
            'author' => $document->generator?->name,
            'updated_at' => $document->updated_at?->format('d/m/Y H:i'),
            'edit_url' => route('secretary.documents.edit', ['tenant' => $tenant->slug, 'document' => $document]),
            'preview_url' => route('secretary.documents.preview', ['tenant' => $tenant->slug, 'document' => $document])];
    }

    private function layoutPayload(Tenant $tenant, PdfLayoutTemplate $layout): array
    {
        return ['id' => (int) $layout->id, 'name' => $layout->name,
            'type' => PdfLayoutTemplate::LAYOUT_TYPES[$layout->layout_type] ?? 'Layout', 'category' => 'layout',
            'description' => $layout->is_active ? 'Ativo' : 'Inativo', 'active' => (bool) $layout->is_active,
            'updated_at' => $layout->updated_at?->format('d/m/Y'), 'use_url' => null,
            'edit_url' => route('secretary.layouts.edit', ['tenant' => $tenant->slug, 'layout' => $layout])];
    }

    private function inlinePdf($pdf, string $filename)
    {
        return $this->pdfResponse($pdf->output(), $filename);
    }

    private function pdfResponse(string $bytes, string $filename, string $disposition = 'inline')
    {
        return response($bytes, 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"', 'Cache-Control' => 'no-store, private']);
    }

    private function queueDriveCopy(GeneratedDocument $document): void
    {
        if (! Schema::hasTable('tenant_cloud_storage_connections') || ! TenantCloudStorageConnection::query()
            ->where('tenant_id', $document->tenant_id)->where('provider', 'google_drive')->where('status', 'active')->exists()) {
            return;
        }
        try {
            if (config('queue.default') === 'sync') {
                dispatch(new SyncOfficialLetterToDrive($document->tenant_id, $document->id))->afterResponse();
            } else {
                SyncOfficialLetterToDrive::dispatch($document->tenant_id, $document->id);
            }
        } catch (\Throwable $error) {
            report($error);
        }
    }

    private function isLetter(GeneratedDocument $document): bool
    {
        return $document->template?->type === OfficialLetterService::TYPE;
    }

    private function assertSecretaryDocument(GeneratedDocument $document, Tenant $tenant): void
    {
        $this->assertTenantRecord($document, $tenant);
        abort_unless($document->documentable_type === null && $document->template?->template_category !== 'system', 404);
    }

    private function assertTenantRecord($record, Tenant $tenant): void
    {
        abort_unless((int) $record->tenant_id === (int) $tenant->id, 404);
    }

    private function audit(Request $request, $record, string $message): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        activity()
            ->performedOn($record)
            ->causedBy($request->user())
            ->withProperties(['tenant_id' => $record->tenant_id])
            ->log($message);
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->route('tenant');
        abort_unless($tenant instanceof Tenant, 404);
        $user = $request->user();
        abort_unless($user && $this->access->allows($user, $tenant), 403);
        $action = match (true) {
            $request->routeIs('secretary.templates.preview', 'secretary.layouts.fragment') => 'view',
            $request->routeIs('secretary.templates.*', 'secretary.layouts.*', 'secretary.system.edit', 'secretary.system.store', 'secretary.system.preview') => 'templates',
            $request->routeIs('secretary.documents.create', 'secretary.documents.store') => 'create',
            $request->routeIs('secretary.documents.update', 'secretary.documents.destroy') => 'edit',
            $request->routeIs('secretary.documents.issue') => 'issue',
            $request->routeIs('secretary.documents.cancel') => 'cancel',
            default => 'view',
        };
        abort_unless($action === 'view' || $this->access->allows($user, $tenant, $action), 403);
        if ($request->routeIs('secretary.images.store', 'secretary.markdown')) {
            abort_unless(collect(['create', 'edit', 'templates'])->contains(fn ($ability) => $this->access->allows($user, $tenant, $ability)), 403);
        }

        return $tenant;
    }
}
