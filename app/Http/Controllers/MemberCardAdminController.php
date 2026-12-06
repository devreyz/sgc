<?php

namespace App\Http\Controllers;

use App\Models\Associate;
use App\Models\MemberCardCredential;
use App\Models\SecurityEvent;
use App\Models\Tenant;
use App\Services\MemberCardAccess;
use App\Services\MemberCardPdf;
use App\Services\TenantSecurityAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class MemberCardAdminController extends Controller
{
    public function index(Request $request, TenantSecurityAuthorization $authorization)
    {
        $tenant = $request->route('tenant');
        abort_unless($tenant instanceof Tenant && $tenant->active && $request->user()?->status, 403);
        $authorization->authorize($request->user(), $tenant->id, 'access-links.create');
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:active,pending']);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? null;
        $active = MemberCardCredential::query()->whereColumn('tenant_id', 'associates.tenant_id')
            ->whereColumn('associate_id', 'associates.id')->whereNull('revoked_at');

        $associates = Associate::withoutGlobalScope('tenant')->where('associates.tenant_id', $tenant->id)
            ->leftJoin('tenant_user as card_membership', function ($join) {
                $join->on('card_membership.tenant_id', '=', 'associates.tenant_id')
                    ->on('card_membership.user_id', '=', 'associates.user_id');
            })
            ->select('associates.*', 'card_membership.tenant_name as card_member_name')
            ->selectSub((clone $active)->select('id')->latest('id')->limit(1), 'active_card_id')
            ->when($status, fn ($query) => $query->whereExists((clone $active)->selectRaw('1')->toBase(), 'and', $status === 'pending'))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($matches) use ($search) {
                    foreach (['associates.nickname', 'card_membership.tenant_name', 'associates.member_code', 'associates.registration_number'] as $column) {
                        $matches->orWhere($column, 'like', '%'.$search.'%');
                    }
                    if (ctype_digit($search)) {
                        $matches->orWhere('associates.id', ltrim($search, '0') ?: '0');
                    }
                });
            })
            ->orderByRaw("coalesce(nullif(card_membership.tenant_name, ''), associates.nickname)")
            ->orderBy('associates.id')->paginate(24)->withQueryString();

        return response()->view('member-card.index', compact('tenant', 'associates', 'search', 'status'));
    }

    private function associate(Request $request): Associate
    {
        $tenant = $request->route('tenant');
        abort_unless($tenant instanceof Tenant && $tenant->active && $request->user()?->status, 403);
        $associate = app(TenantSecurityAuthorization::class)->authorizeAssociate($request->user(), $tenant->id,
            $request->route('associate'), 'access-links.create');
        abort_if($associate->trashed(), 404);
        return $associate;
    }

    public function show(Request $request, MemberCardAccess $access, MemberCardPdf $pdf)
    {
        $associate = $this->associate($request);
        $query = MemberCardCredential::where('tenant_id', $associate->tenant_id)->where('associate_id', $associate->id);
        $activeCredential = (clone $query)->whereNull('revoked_at')->latest('id')->first();
        $activePdfAvailable = $activeCredential && $access->hasPdf($activeCredential);
        $tab = $request->query('tab');
        $credentials = $query->when($tab === 'security', fn ($query) => $query->with('sessions'))
            ->latest('id')->paginate(12)->withQueryString();
        $photo = $tab === 'edit' ? $pdf->photo($associate, $associate->user) : null;
        $availablePdfs = $tab === 'versions' ? $credentials->getCollection()
            ->filter(fn (MemberCardCredential $credential) => $access->hasPdf($credential))->modelKeys() : [];
        $events = $tab === 'security' ? SecurityEvent::where('tenant_id', $associate->tenant_id)->where('associate_id', $associate->id)
            ->where('event_type', 'like', 'member_card.%')->latest('created_at')->limit(30)->get()
            : collect();

        return response()->view('auth.member-card-admin', compact('associate', 'credentials', 'activeCredential', 'activePdfAvailable', 'availablePdfs', 'events', 'photo'))
            ->header('Cache-Control', 'no-store, private');
    }

    private function editUrl(Request $request, Associate $associate): string
    {
        return route('member-card.admin', [
            'tenant' => $request->route('tenant')->slug,
            'associate' => $associate->id,
            'tab' => 'edit',
        ]);
    }

    public function update(Request $request)
    {
        $associate = $this->associate($request);
        $editUrl = $this->editUrl($request, $associate);
        $validator = Validator::make($request->all(), [
            'member_code' => ['nullable', 'string', 'max:50', Rule::unique('associates', 'member_code')->ignore($associate->id)],
            'admission_date' => 'nullable|date_format:Y-m-d',
            'birth_date' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'address' => 'nullable|string|max:255',
            'district' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'state' => 'nullable|string|size:2',
            'zip_code' => 'nullable|regex:/^\d{5}-?\d{3}$/',
        ]);
        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo($editUrl);
        }
        $associate->update($validator->validated());

        return redirect()->to($editUrl)->with('status', 'Dados da carteira atualizados.');
    }

    public function preview(Request $request, MemberCardPdf $pdf)
    {
        $associate = $this->associate($request);
        $bytes = $pdf->render($request->route('tenant'), $associate, $associate->user, true, preview: true);

        return $this->pdfResponse($bytes, 'previa-carteirinha.pdf');
    }

    public function booklet(Request $request, MemberCardPdf $pdf)
    {
        $associate = $this->associate($request);
        $data = $request->validate(['year' => 'required|integer|between:2000,2099', 'all_months' => 'nullable|boolean']);
        $bytes = $pdf->booklet($request->route('tenant'), $associate, (int) $data['year'], $request->boolean('all_months'));

        return $this->pdfResponse($bytes, 'encarte-mensalidades.pdf');
    }

    public function issue(Request $request, MemberCardAccess $access)
    {
        $associate = $this->associate($request);
        $data = $request->validate([
            'year' => 'nullable|integer|between:2000,2099',
            'replace_credential_id' => 'nullable|integer|min:1',
        ]);
        $bytes = $access->issuePdf($request->route('tenant'), $associate, $request->user()->id,
            isset($data['year']) ? (int) $data['year'] : null,
            isset($data['replace_credential_id']) ? (int) $data['replace_credential_id'] : null);

        if (! $request->boolean('preview')) {
            return redirect()->route('member-card.admin', [
                'tenant' => $request->route('tenant')->slug, 'associate' => $associate->id,
            ])->with('status', 'A carteira ativa está disponível para abrir ou imprimir.');
        }

        return response($bytes)->withHeaders(['Content-Type' => 'application/pdf', 'Cache-Control' => 'no-store, private',
            'Content-Disposition' => 'attachment; filename="carteirinha-acesso.pdf"', 'Referrer-Policy' => 'no-referrer']);
    }

    public function pdf(Request $request, MemberCardAccess $access)
    {
        $associate = $this->associate($request);
        $issued = MemberCardCredential::where('tenant_id', $associate->tenant_id)
            ->where('associate_id', $associate->id)->findOrFail($request->route('credential'));

        return $this->pdfResponse($access->issuedPdf($issued), 'carteirinha-acesso.pdf');
    }

    private function pdfResponse(string $bytes, string $filename)
    {
        return response($bytes)->withHeaders([
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function revoke(Request $request, MemberCardAccess $access)
    {
        $associate = $this->associate($request);
        app(TenantSecurityAuthorization::class)->authorize($request->user(), $associate->tenant_id, 'access-links.revoke');
        $credential = MemberCardCredential::where('tenant_id', $associate->tenant_id)->where('associate_id', $associate->id)
            ->findOrFail($request->input('credential_id'));
        if ($request->filled('session_id')) {
            $credential->sessions()->whereKey($request->input('session_id'))->firstOrFail()->update(['revoked_at' => now()]);
            app(\App\Services\SecurityAuditService::class)->record('member_card.session_revoked', 'success', [
                'tenant_id' => $associate->tenant_id, 'associate_id' => $associate->id,
            ]);
        } else {
            $access->revoke($credential);
        }
        return back();
    }

    public function photo(Request $request)
    {
        $associate = $this->associate($request);
        $editUrl = $this->editUrl($request, $associate);
        $validator = Validator::make($request->all(), [
            'photo' => ['required', 'file', 'image', 'mimes:jpeg,png', 'max:2048', 'dimensions:width=600,height=800'],
        ]);
        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo($editUrl);
        }
        $image = imagecreatefromstring($request->file('photo')->get());
        if (! $image) throw ValidationException::withMessages(['photo' => 'Imagem inválida.'])->redirectTo($editUrl);
        ob_start();
        imagejpeg($image, null, 90);
        $bytes = ob_get_clean();
        imagedestroy($image);
        $path = 'member-photos/'.$associate->tenant_id.'/'.bin2hex(random_bytes(20)).'.jpg';
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw ValidationException::withMessages(['photo' => 'Não foi possível armazenar a fotografia.'])->redirectTo($editUrl);
        }
        $old = $associate->card_photo_path;
        $associate->forceFill(['card_photo_path' => $path])->save();
        if ($old) Storage::disk('local')->delete($old);
        if ($request->expectsJson()) return response()->json(['saved' => true])->header('Cache-Control', 'no-store, private');
        return redirect()->to($editUrl)->with('status', 'Fotografia atualizada.');
    }
}
