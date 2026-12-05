<?php

namespace App\Http\Controllers;

use App\Models\Associate;
use App\Models\MemberCardCredential;
use App\Models\SecurityEvent;
use App\Models\Tenant;
use App\Services\MemberCardAccess;
use App\Services\TenantSecurityAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class MemberCardAdminController extends Controller
{
    private function associate(Request $request): Associate
    {
        $tenant = $request->route('tenant');
        abort_unless($tenant instanceof Tenant && $tenant->active && $request->user()?->status, 403);
        $associate = app(TenantSecurityAuthorization::class)->authorizeAssociate($request->user(), $tenant->id,
            $request->route('associate'), 'access-links.create');
        abort_if($associate->trashed(), 404);
        return $associate;
    }

    public function show(Request $request, MemberCardAccess $access)
    {
        $associate = $this->associate($request);
        $query = MemberCardCredential::where('tenant_id', $associate->tenant_id)->where('associate_id', $associate->id);
        $activeCredential = (clone $query)->whereNull('revoked_at')->latest('id')->first();
        $credentials = $query->with('sessions')->latest('id')->paginate(12);
        $availablePdfs = $credentials->getCollection()
            ->filter(fn (MemberCardCredential $credential) => $access->hasPdf($credential))->modelKeys();
        $events = SecurityEvent::where('tenant_id', $associate->tenant_id)->where('associate_id', $associate->id)
            ->where('event_type', 'like', 'member_card.%')->latest('created_at')->limit(30)->get();

        return response()->view('auth.member-card-admin', compact('associate', 'credentials', 'activeCredential', 'availablePdfs', 'events'))
            ->header('Cache-Control', 'no-store, private');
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

        return response($access->issuedPdf($issued))->withHeaders([
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="carteirinha-acesso.pdf"',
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
        $request->validate(['photo' => ['required', 'file', 'image', 'mimes:jpeg,png', 'max:2048', 'dimensions:width=600,height=800']]);
        $image = imagecreatefromstring($request->file('photo')->get());
        if (! $image) throw ValidationException::withMessages(['photo' => 'Imagem inválida.']);
        ob_start();
        imagejpeg($image, null, 90);
        $bytes = ob_get_clean();
        imagedestroy($image);
        $path = 'member-photos/'.$associate->tenant_id.'/'.bin2hex(random_bytes(20)).'.jpg';
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw ValidationException::withMessages(['photo' => 'Não foi possível armazenar a fotografia.']);
        }
        $old = $associate->card_photo_path;
        $associate->forceFill(['card_photo_path' => $path])->save();
        if ($old) Storage::disk('local')->delete($old);
        if ($request->expectsJson()) return response()->json(['saved' => true])->header('Cache-Control', 'no-store, private');
        return back()->with('status', 'Fotografia atualizada.');
    }
}
