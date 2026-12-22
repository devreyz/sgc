<?php

namespace App\Http\Controllers\Mcp;

use App\Http\Controllers\Controller;
use App\Mcp\McpArtifactService;
use App\Mcp\McpFileUploadService;
use App\Mcp\Security\McpContextRunner;
use App\Mcp\Security\McpServerAllowlist;
use App\Models\Expense;
use App\Models\McpEphemeralLink;
use App\Models\ServiceExecutionResource;
use App\Models\ServiceOrder;
use App\Services\SecurityAuditService;
use App\Services\Services\ServiceEvidenceService;
use App\Services\Services\ServiceExpenseAttachmentService;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class McpArtifactController extends Controller
{
    public function __construct(
        private readonly McpArtifactService $artifacts,
        private readonly McpFileUploadService $uploads,
        private readonly McpContextRunner $runner,
        private readonly McpServerAllowlist $allowlist,
        private readonly SecurityAuditService $audit,
    ) {}

    public function preview(Request $request, string $token): Response
    {
        if (! config('mcp.enabled', true)) {
            abort(404);
        }

        if ($blocked = $this->allowlist->validateInboundRequest($request, checkIp: false, checkOrigin: false)) {
            return response()->view('mcp.artifact-preview', [
                'state' => 'expired',
                'message' => $blocked['message'],
            ], $blocked['status'], $this->previewPageHeaders());
        }

        if ($this->rateLimit($request, 'mcp-artifact-pv', 60) !== null) {
            return response()->view('mcp.artifact-preview', [
                'state' => 'expired',
                'message' => 'Muitas solicitações em sequência. Aguarde alguns segundos e tente novamente.',
            ], 429, $this->previewPageHeaders());
        }

        $resolved = $this->artifacts->resolveLiveLink($token, 'download');
        if ($resolved === null) {
            return response()->view('mcp.artifact-preview', [
                'state' => 'expired',
                'message' => 'Este link de prévia expirou, atingiu o limite de acessos ou foi revogado. Solicite um novo link ao assistente.',
            ], 410, $this->previewPageHeaders());
        }

        $link = $resolved['link'];
        $context = $resolved['context'];
        $documentPath = (string) (data_get($link->metadata, 'document_path') ?: $this->artifacts->documentPathForPurpose((string) $link->purpose));
        $previewRelative = route('mcp.artifacts.preview', ['token' => $token], false);
        $fileInlineUrl = route('mcp.artifacts.download', ['token' => $token], false).'?inline=1';
        $fileDownloadUrl = route('mcp.artifacts.download', ['token' => $token], false);
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: $request->getHost();
        $fallbackUrl = rawurlencode('https://'.$host.$previewRelative);
        $androidIntentUrl = 'intent://'.$host.$previewRelative.'#Intent;scheme=https;package=br.rzin.sgc;S.browser_fallback_url='.$fallbackUrl.';end';

        return response()->view('mcp.artifact-preview', [
            'state' => 'ready',
            'organizationName' => (string) $context->tenant->name,
            'title' => (string) $link->title,
            'filename' => (string) ($link->filename ?: 'documento-sgc.pdf'),
            'sizeKb' => round(((int) $link->size_bytes) / 1024, 1),
            'expiresAt' => $link->expires_at?->format('d/m/Y H:i'),
            'expiresIso' => $link->expires_at?->toIso8601String(),
            'remainingUses' => max(0, $link->max_uses - $link->uses_count),
            'documentPath' => $documentPath,
            'fileInlineUrl' => $fileInlineUrl,
            'fileDownloadUrl' => $fileDownloadUrl,
            'androidIntentUrl' => $androidIntentUrl,
        ], 200, $this->previewPageHeaders());
    }

    public function download(Request $request, string $token): Response
    {
        if (! config('mcp.enabled', true)) {
            abort(404);
        }

        if ($blocked = $this->allowlist->validateInboundRequest($request, checkIp: true, checkOrigin: false)) {
            return response($blocked['message'], $blocked['status'], $this->downloadHeaders('text/plain; charset=UTF-8'));
        }

        if ($limited = $this->rateLimit($request, 'mcp-artifact-dl', 60)) {
            return $limited;
        }

        $resolved = $this->artifacts->resolveLiveLink($token, 'download');
        if ($resolved === null) {
            return response('Link expirado, revogado ou indisponível.', 404, $this->downloadHeaders('text/plain; charset=UTF-8'));
        }

        $context = $resolved['context'];
        $link = DB::transaction(function () use ($resolved): ?McpEphemeralLink {
            $locked = McpEphemeralLink::query()
                ->whereKey($resolved['link']->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || ! $locked->isUsable()) {
                return null;
            }

            $locked->forceFill([
                'uses_count' => $locked->uses_count + 1,
                'last_used_at' => now(),
            ])->save();

            return $locked;
        });

        if (! $link || ! is_string($link->storage_path) || ! str_starts_with($link->storage_path, 'mcp-artifacts/') || str_contains($link->storage_path, '..')) {
            return response('Link expirado, revogado ou indisponível.', 404, $this->downloadHeaders('text/plain; charset=UTF-8'));
        }

        if (! Storage::disk('local')->exists($link->storage_path)) {
            return response('Arquivo não está mais disponível. Solicite ao assistente para gerar novamente.', 404, $this->downloadHeaders('text/plain; charset=UTF-8'));
        }

        $bytes = (string) Storage::disk('local')->get($link->storage_path);
        if (is_string($link->sha256) && $link->sha256 !== '' && ! hash_equals($link->sha256, hash('sha256', $bytes))) {
            return response('Falha na verificação de integridade do arquivo.', 500, $this->downloadHeaders('text/plain; charset=UTF-8'));
        }

        $this->audit->record('mcp_artifact_downloaded', 'success', [
            'tenant_id' => $context->tenant->id,
            'actor_user_id' => $context->user->id,
            'context' => [
                'agent_key' => $context->client->agent_key,
                'link_id' => $link->public_id,
                'purpose' => $link->purpose,
                'uses_count' => $link->uses_count,
            ],
        ], $request);

        $filename = $link->filename ?: 'documento-sgc.pdf';
        $documentPath = (string) (data_get($link->metadata, 'document_path') ?: $this->artifacts->documentPathForPurpose((string) $link->purpose));
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';
        $headers = $this->downloadHeaders($link->mime_type ?: 'application/pdf');
        $headers['Content-Disposition'] = $disposition.'; filename="'.$filename.'"';
        $headers['Content-Length'] = (string) strlen($bytes);
        $headers['X-SGC-Document-Title'] = (string) $link->title;
        $headers['X-SGC-Document-Path'] = $documentPath;
        $headers['X-SGC-Document-Origin'] = 'generated';

        return response($bytes, 200, $headers);
    }

    public function uploadForm(Request $request, string $token): Response
    {
        if (! config('mcp.enabled', true)) {
            abort(404);
        }

        if ($blocked = $this->allowlist->validateInboundRequest($request, checkIp: false, checkOrigin: false)) {
            return response()->view('mcp.ephemeral-upload', [
                'state' => 'error',
                'message' => $blocked['message'],
            ], $blocked['status'], $this->uploadPageHeaders());
        }

        $resolved = $this->artifacts->resolveLiveLink($token, 'upload');
        if ($resolved === null) {
            return response()->view('mcp.ephemeral-upload', [
                'state' => 'expired',
                'message' => 'Este link de envio expirou, já foi utilizado ou foi revogado. Solicite um novo link ao assistente.',
            ], 410, $this->uploadPageHeaders());
        }

        $link = $resolved['link'];
        $context = $resolved['context'];
        $allowPdf = (bool) data_get($link->metadata, 'allow_pdf', true);

        return response()->view('mcp.ephemeral-upload', [
            'state' => 'form',
            'organizationName' => (string) $context->tenant->name,
            'title' => (string) $link->title,
            'metadata' => (array) $link->metadata,
            'allowPdf' => $allowPdf,
            'accept' => $allowPdf ? 'image/jpeg,image/png,image/webp,application/pdf' : 'image/jpeg,image/png,image/webp',
            'maxMb' => round((int) config('mcp.max_upload_bytes', 8 * 1024 * 1024) / (1024 * 1024), 1),
            'expiresAt' => $link->expires_at?->format('d/m/Y H:i'),
            'confirmMac' => $this->confirmMac($link),
            'postUrl' => route('mcp.artifacts.upload.store', ['token' => $token], false),
            'errorMessage' => null,
        ], 200, $this->uploadPageHeaders());
    }

    public function handleUpload(Request $request, string $token): Response
    {
        if (! config('mcp.enabled', true)) {
            abort(404);
        }

        if ($limited = $this->rateLimit($request, 'mcp-artifact-ul', 20)) {
            return response()->view('mcp.ephemeral-upload', [
                'state' => 'error',
                'message' => 'Muitas tentativas em sequência. Aguarde um instante e tente novamente.',
            ], 429, $this->uploadPageHeaders());
        }

        $resolved = $this->artifacts->resolveLiveLink($token, 'upload');
        if ($resolved === null) {
            return response()->view('mcp.ephemeral-upload', [
                'state' => 'expired',
                'message' => 'Este link de envio expirou, já foi utilizado ou foi revogado. Solicite um novo link ao assistente.',
            ], 410, $this->uploadPageHeaders());
        }

        $link = $resolved['link'];
        $context = $resolved['context'];
        $allowPdf = (bool) data_get($link->metadata, 'allow_pdf', true);

        $providedMac = (string) $request->input('confirm_mac', '');
        if (! hash_equals($this->confirmMac($link), $providedMac)) {
            return response()->view('mcp.ephemeral-upload', [
                'state' => 'error',
                'message' => 'Não foi possível validar o formulário de envio. Reabra o link enviado pelo assistente.',
            ], 403, $this->uploadPageHeaders());
        }

        $file = $request->file('file');
        if (! $file) {
            return $this->formWithError($link, $context, $token, $allowPdf, 'Selecione uma foto ou arquivo antes de enviar.');
        }

        try {
            $meta = $this->uploads->validateUploadedFile($file, $allowPdf);

            $this->runner->run($context, function () use ($link, $context, $file): void {
                $tenantId = (int) $context->tenant->id;
                $canAll = $context->isAdmin()
                    || $context->user->checkPermissionTo('operate_all_service_orders_portal')
                    || $context->user->checkPermissionTo('view_service_management');

                DB::transaction(function () use ($link, $context, $file, $tenantId, $canAll): void {
                    $locked = McpEphemeralLink::query()
                        ->whereKey($link->id)
                        ->lockForUpdate()
                        ->first();

                    if (! $locked || ! $locked->isUsable()) {
                        throw ValidationException::withMessages(['file' => 'Este link de envio já foi utilizado ou expirou.']);
                    }

                    $purpose = (string) $locked->purpose;
                    $data = (array) $locked->metadata;

                    if ($purpose === 'upload.service_evidence') {
                        $order = ServiceOrder::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->with('execution')
                            ->findOrFail((int) ($data['service_order_id'] ?? 0));

                        if (! $canAll && (! $context->provider || (int) $order->service_provider_id !== (int) $context->provider->id)) {
                            throw ValidationException::withMessages(['file' => 'Você não tem permissão para enviar arquivos nesta ordem.']);
                        }

                        app(ServiceEvidenceService::class)->upload(
                            $order->execution,
                            (string) ($data['field_key'] ?? ''),
                            $file,
                            $context->user,
                        );
                    } elseif ($purpose === 'upload.service_resource_evidence') {
                        $order = ServiceOrder::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->with('execution')
                            ->findOrFail((int) ($data['service_order_id'] ?? 0));

                        if (! $canAll && (! $context->provider || (int) $order->service_provider_id !== (int) $context->provider->id)) {
                            throw ValidationException::withMessages(['file' => 'Você não tem permissão para enviar arquivos nesta ordem.']);
                        }

                        $resource = ServiceExecutionResource::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->where('service_execution_id', $order->execution->id)
                            ->findOrFail((int) ($data['service_resource_id'] ?? 0));

                        app(ServiceEvidenceService::class)->upload(
                            $order->execution,
                            $resource->evidenceKey(),
                            $file,
                            $context->user,
                            null,
                            $resource,
                        );
                    } elseif ($purpose === 'upload.service_expense_attachment') {
                        $expense = Expense::withoutGlobalScopes()
                            ->where('tenant_id', $tenantId)
                            ->where('origin_module', 'services')
                            ->findOrFail((int) ($data['service_expense_id'] ?? 0));

                        if (! $canAll && (! $context->provider || (int) $expense->service_provider_id !== (int) $context->provider->id)) {
                            throw ValidationException::withMessages(['file' => 'Você não tem permissão para enviar comprovante nesta despesa.']);
                        }

                        app(ServiceExpenseAttachmentService::class)->upload(
                            $context->tenant,
                            $expense,
                            $file,
                            $context->user,
                        );
                    } else {
                        throw ValidationException::withMessages(['file' => 'Destino de envio inválido.']);
                    }

                    $locked->forceFill([
                        'uses_count' => $locked->max_uses,
                        'last_used_at' => now(),
                        'filename' => $file->getClientOriginalName(),
                    ])->save();
                }, 3);
            });

            $this->audit->record('mcp_ephemeral_upload_completed', 'success', [
                'tenant_id' => $context->tenant->id,
                'actor_user_id' => $context->user->id,
                'context' => [
                    'agent_key' => $context->client->agent_key,
                    'link_id' => $link->public_id,
                    'purpose' => $link->purpose,
                    'size_bytes' => $meta['size_bytes'],
                    'mime_type' => $meta['mime'],
                ],
            ], $request);

            return response()->view('mcp.ephemeral-upload', [
                'state' => 'uploaded',
                'organizationName' => (string) $context->tenant->name,
                'title' => (string) $link->title,
                'filename' => $meta['filename'],
            ], 200, $this->uploadPageHeaders());
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Não foi possível anexar o arquivo.';

            return $this->formWithError($link, $context, $token, $allowPdf, $message);
        } catch (\Throwable $exception) {
            report($exception);

            return $this->formWithError($link, $context, $token, $allowPdf, 'Não foi possível salvar o arquivo agora. Tente novamente em instantes.');
        }
    }

    private function formWithError(McpEphemeralLink $link, mixed $context, string $token, bool $allowPdf, string $message): Response
    {
        return response()->view('mcp.ephemeral-upload', [
            'state' => 'form',
            'organizationName' => (string) $context->tenant->name,
            'title' => (string) $link->title,
            'metadata' => (array) $link->metadata,
            'allowPdf' => $allowPdf,
            'accept' => $allowPdf ? 'image/jpeg,image/png,image/webp,application/pdf' : 'image/jpeg,image/png,image/webp',
            'maxMb' => round((int) config('mcp.max_upload_bytes', 8 * 1024 * 1024) / (1024 * 1024), 1),
            'expiresAt' => $link->expires_at?->format('d/m/Y H:i'),
            'confirmMac' => $this->confirmMac($link),
            'postUrl' => route('mcp.artifacts.upload.store', ['token' => $token], false),
            'errorMessage' => $message,
        ], 422, $this->uploadPageHeaders());
    }

    private function confirmMac(McpEphemeralLink $link): string
    {
        return hash_hmac('sha256', $link->token_hash.'|'.$link->public_id, (string) config('app.key'));
    }

    private function rateLimit(Request $request, string $prefix, int $maxPerMinute): ?Response
    {
        $limiter = new RateLimiter(Cache::store());
        $key = $prefix.':'.hash('sha256', (string) $request->ip());
        if ($limiter->tooManyAttempts($key, $maxPerMinute)) {
            return response('Muitas solicitações. Aguarde antes de tentar novamente.', 429, $this->downloadHeaders('text/plain; charset=UTF-8') + [
                'Retry-After' => (string) max(1, $limiter->availableIn($key)),
            ]);
        }

        $limiter->hit($key, 60);

        return null;
    }

    /** @return array<string, string> */
    private function downloadHeaders(string $contentType): array
    {
        return [
            'Content-Type' => $contentType,
            'Content-Security-Policy' => "default-src 'none'; sandbox; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ];
    }

    /** @return array<string, string> */
    private function previewPageHeaders(): array
    {
        return [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ];
    }

    /** @return array<string, string> */
    private function uploadPageHeaders(): array
    {
        return [
            'Content-Security-Policy' => "default-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; frame-ancestors 'none'; form-action 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ];
    }
}
