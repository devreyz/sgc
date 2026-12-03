<?php

namespace App\Http\Controllers\Secretary;

use App\Http\Controllers\Controller;
use App\Models\DocumentPreset;
use App\Models\DocumentPresetActivation;
use App\Models\DocumentTemplate;
use App\Models\SalesProject;
use App\Models\Tenant;
use App\Services\SecretaryAccess;
use App\Services\SecretarySystemPdfSample;
use App\Services\TemplatedPdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DocumentLibraryController extends Controller
{
    public function __construct(private readonly SecretaryAccess $access) {}

    public function index(Request $request, Tenant $tenant)
    {
        $this->authorizeTenant($request, $tenant);
        $search = trim($request->validate(['q' => 'nullable|string|max:100'])['q'] ?? '');

        $projects = SalesProject::query()->where('tenant_id', $tenant->id)->orderBy('title')->get(['id', 'title']);
        $activations = DocumentPresetActivation::query()->with('preset')->where('tenant_id', $tenant->id)->get();
        $updates = DocumentPreset::available()->whereIn('code', $activations->pluck('preset.code')->unique())
            ->orderByDesc('version')->get()->groupBy(fn ($preset) => $preset->code.':'.$preset->type_key);

        return view('secretary.document-library', [
            'tenant' => $tenant,
            'search' => $search,
            'definitions' => DocumentTemplate::getSystemTemplateDefinitions(),
            'canManage' => $this->access->allows($request->user(), $tenant, 'templates'),
            'activations' => $activations, 'updates' => $updates,
            'presets' => DocumentPreset::available()->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%')->orWhere('category', 'like', '%'.$search.'%');
            }))->orderBy('name')->orderByDesc('version')->paginate(20)->withQueryString(),
            'projects' => $projects,
            'projectNames' => $projects->pluck('title', 'id'),
            'previewable' => SecretarySystemPdfSample::SUPPORTED,
        ]);
    }

    public function activate(Request $request, Tenant $tenant, int $preset)
    {
        $this->authorizeTenant($request, $tenant, 'templates');
        $projectId = $request->validate(['project_id' => 'nullable|integer|min:1'])['project_id'] ?? null;
        DB::transaction(function () use ($tenant, $preset, $request, $projectId): void {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $version = DocumentPreset::available()->lockForUpdate()->findOrFail($preset);
            $definition = DocumentTemplate::getSystemTemplateDefinitions()[$version->type_key] ?? null;
            abort_unless($definition, 422);
            if ($projectId) {
                $project = SalesProject::query()->where('tenant_id', $tenant->id)->findOrFail($projectId);
                $types = $definition['project_types'] ?? [];
                if ($types !== [] && ! in_array(strtolower((string) $project->type), $types, true)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['project_id' => 'Este modelo não é compatível com o programa do projeto.']);
                }
            }
            $activation = DocumentPresetActivation::query()->updateOrCreate([
                'tenant_id' => $tenant->id, 'type_key' => $version->type_key,
                'scope' => $projectId ? 'project:'.$projectId : 'organization',
            ], ['document_preset_id' => $version->id, 'activated_by' => $request->user()->id]);
            activity()->performedOn($activation)->causedBy($request->user())
                ->withProperties(['tenant_id' => $tenant->id, 'preset_id' => $version->id])->log('Modelo global ativado');
        });

        return back()->with('status', 'Modelo ativado.');
    }

    public function deactivate(Request $request, Tenant $tenant, int $activation)
    {
        $this->authorizeTenant($request, $tenant, 'templates');
        DB::transaction(function () use ($tenant, $activation, $request): void {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $active = DocumentPresetActivation::query()->where('tenant_id', $tenant->id)->findOrFail($activation);
            activity()->performedOn($active)->causedBy($request->user())
                ->withProperties(['tenant_id' => $tenant->id, 'preset_id' => $active->document_preset_id])->log('Modelo global desativado');
            $active->delete();
        });

        return back()->with('status', 'Modelo desativado.');
    }

    public function preview(Request $request, Tenant $tenant, int $preset, SecretarySystemPdfSample $sample, TemplatedPdfService $pdfs)
    {
        $this->authorizeTenant($request, $tenant);
        $version = DocumentPreset::available()->findOrFail($preset);
        $definition = DocumentTemplate::getSystemTemplateDefinitions()[$version->type_key] ?? null;
        abort_unless($definition && in_array($version->type_key, $sample::SUPPORTED, true), 404);
        $template = $version->templateFor($tenant->id);
        $pdf = $pdfs->generateSystemPdf($definition['blade_view'], [
            'tenant' => $tenant, 'receiptConsentTemplate' => $template, 'is_system_pdf_sample' => true,
        ] + $sample->data($version->type_key), ['tenant' => $tenant, 'footer_prefix' => 'Amostra sem valor documental'], $template);

        return $pdf->stream('amostra-documental.pdf')->header('Cache-Control', 'private, no-store');
    }

    private function authorizeTenant(Request $request, Tenant $tenant, string $action = 'view'): void
    {
        abort_unless($tenant->active && $this->access->allows($request->user(), $tenant)
            && $this->access->allows($request->user(), $tenant, $action), 403);
    }
}
