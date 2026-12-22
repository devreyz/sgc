<?php

namespace App\Mcp;

use App\Mcp\Security\McpAccessPolicy;
use App\Models\Associate;
use App\Models\McpEphemeralLink;
use App\Models\ServiceProvider;
use App\Services\SecurityAuditService;
use App\Services\TenantIdentityService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class McpArtifactService
{
    public function __construct(
        private readonly McpAccessPolicy $policy,
        private readonly SecurityAuditService $audit,
    ) {}

    /**
     * Store generated artifact bytes privately and return a short-lived signed/hashed download link.
     *
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public function issueDownloadLink(
        McpContext $context,
        string $purpose,
        string $title,
        string $filename,
        string $mimeType,
        string $bytes,
        array $metadata = [],
    ): array {
        $ext = match ($mimeType) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'bin',
        };

        $safeName = $this->sanitizeDownloadFilename($filename, $ext);
        $plainToken = 'mcpf_'.bin2hex(random_bytes(32));
        $storagePath = 'mcp-artifacts/'.(int) $context->tenant->id.'/'.Str::uuid().'.'.$ext;

        if (! Storage::disk('local')->put($storagePath, $bytes)) {
            throw new \RuntimeException('Não foi possível armazenar temporariamente o arquivo gerado.');
        }

        $ttlMinutes = max(3, min(30, (int) config('mcp.ephemeral_link_ttl_minutes', 15)));
        $maxUses = max(1, min(20, (int) config('mcp.ephemeral_download_max_uses', 5)));
        $documentPath = $this->documentPathForPurpose($purpose);
        $storedMetadata = array_merge($metadata, ['document_path' => $documentPath]);

        $link = McpEphemeralLink::query()->create([
            'public_id' => (string) Str::uuid(),
            'token_hash' => hash('sha256', $plainToken),
            'tenant_id' => $context->tenant->id,
            'user_id' => $context->user->id,
            'mcp_grant_id' => $context->grant->id,
            'kind' => 'download',
            'purpose' => $purpose,
            'title' => Str::limit($title, 191, ''),
            'filename' => $safeName,
            'mime_type' => $mimeType,
            'storage_path' => $storagePath,
            'size_bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
            'metadata' => $storedMetadata,
            'max_uses' => $maxUses,
            'uses_count' => 0,
            'expires_at' => now()->addMinutes($ttlMinutes),
        ]);

        $this->audit->record('mcp_artifact_link_issued', 'success', [
            'tenant_id' => $context->tenant->id,
            'actor_user_id' => $context->user->id,
            'context' => [
                'agent_key' => $context->client->agent_key,
                'link_id' => $link->public_id,
                'purpose' => $purpose,
                'size_bytes' => $link->size_bytes,
                'ttl_minutes' => $ttlMinutes,
            ],
        ]);

        $previewUrl = $this->absoluteUrl(route('mcp.artifacts.preview', ['token' => $plainToken], false));

        return [
            'preview_url' => $previewUrl,
            'titulo' => $link->title,
            'arquivo' => $safeName,
            'tipo_arquivo' => $mimeType === 'application/pdf' ? 'PDF' : 'Arquivo',
            'tamanho_kb' => round(strlen($bytes) / 1024, 1),
            'pasta_organizada' => $documentPath,
            'expira_em' => $link->expires_at->toIso8601String(),
            'validade_minutos' => $ttlMinutes,
            'acessos_disponiveis' => $maxUses,
            'preferencia_abertura' => 'Se o aplicativo Sinorb/SGC estiver instalado no dispositivo, o link abrirá diretamente no visualizador interno do app; caso contrário, abrirá no pré-visualizador do SGC no navegador.',
            'politica_privacidade' => 'PROIBIDO salvar, armazenar, indexar ou copiar dados pessoais ou o conteúdo deste arquivo nos servidores do agente de IA. Apenas entregue este link temporário de prévia ao usuário para visualização ou download direto no dispositivo dele.',
        ];
    }

    /**
     * Issue a single-use mobile-friendly upload link for images/PDFs when a chat channel cannot relay binaries.
     *
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public function issueUploadLink(
        McpContext $context,
        string $purpose,
        string $title,
        array $metadata,
        bool $allowPdf = true,
    ): array {
        if (! $context->canWrite) {
            throw ValidationException::withMessages([
                'authorization' => 'Esta conexão está autorizada apenas para consulta nesta organização.',
            ]);
        }

        $plainToken = 'mcpu_'.bin2hex(random_bytes(32));
        $ttlMinutes = max(3, min(30, (int) config('mcp.ephemeral_link_ttl_minutes', 15)));

        $link = McpEphemeralLink::query()->create([
            'public_id' => (string) Str::uuid(),
            'token_hash' => hash('sha256', $plainToken),
            'tenant_id' => $context->tenant->id,
            'user_id' => $context->user->id,
            'mcp_grant_id' => $context->grant->id,
            'kind' => 'upload',
            'purpose' => $purpose,
            'title' => Str::limit($title, 191, ''),
            'metadata' => array_merge($metadata, ['allow_pdf' => $allowPdf]),
            'max_uses' => 1,
            'uses_count' => 0,
            'expires_at' => now()->addMinutes($ttlMinutes),
        ]);

        $this->audit->record('mcp_upload_link_issued', 'success', [
            'tenant_id' => $context->tenant->id,
            'actor_user_id' => $context->user->id,
            'context' => [
                'agent_key' => $context->client->agent_key,
                'link_id' => $link->public_id,
                'purpose' => $purpose,
            ],
        ]);

        $uploadUrl = $this->absoluteUrl(route('mcp.artifacts.upload.form', ['token' => $plainToken], false));

        return [
            'upload_url' => $uploadUrl,
            'titulo' => $link->title,
            'expira_em' => $link->expires_at->toIso8601String(),
            'validade_minutos' => $ttlMinutes,
            'formatos_aceitos' => $allowPdf ? 'Imagem (JPG, PNG, WebP) ou PDF' : 'Imagem (JPG, PNG ou WebP)',
            'uso_unico' => true,
            'instrucao' => 'Envie este link para a pessoa abrir no celular ou computador e anexar a foto ou comprovante com segurança. Ele expira após o envio ou ao final da validade.',
        ];
    }

    /**
     * Validate a live ephemeral token against the current grant, tenant settings, and active membership.
     *
     * @return array{link: McpEphemeralLink, context: McpContext}|null
     */
    public function resolveLiveLink(string $plainToken, string $expectedKind): ?array
    {
        if (! config('mcp.enabled', true)) {
            return null;
        }

        $pattern = $expectedKind === 'upload' ? '/^mcpu_[a-f0-9]{64}$/D' : '/^mcpf_[a-f0-9]{64}$/D';
        if (preg_match($pattern, $plainToken) !== 1) {
            return null;
        }

        $link = McpEphemeralLink::query()
            ->with(['grant.client', 'tenant', 'user'])
            ->where('token_hash', hash('sha256', $plainToken))
            ->where('kind', $expectedKind)
            ->first();

        if (! $link || ! $link->isUsable()) {
            return null;
        }

        $grant = $link->grant;
        $client = $grant?->client;
        $tenant = $link->tenant;
        $user = $link->user;

        if (! $grant || $grant->isRevoked() || ! $client || ! $tenant || ! $user) {
            return null;
        }

        $auth = $this->policy->memberAuthorization($user, $tenant, $client, (array) $grant->scopes);
        if ($auth === null) {
            return null;
        }

        if ($expectedKind === 'upload' && (! $auth['can_write'] || ! in_array('mcp:services', $auth['effective_scopes'], true))) {
            return null;
        }

        $associate = Associate::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->first();

        $provider = ServiceProvider::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->where('status', true)
            ->first();

        $displayName = app(TenantIdentityService::class)->displayName((int) $tenant->id, (int) $user->id);
        if ($displayName === 'Membro nao identificado' || $displayName === 'Membro sem nome cadastrado') {
            $displayName = $associate?->nickname ?: ($user->getRawOriginal('name') ?: 'Membro');
        }

        $context = new McpContext(
            user: $user,
            tenant: $tenant,
            membership: $auth['membership'],
            grant: $grant,
            client: $client,
            scopes: $auth['effective_scopes'],
            canWrite: $auth['can_write'],
            roles: $auth['roles'],
            memberDisplayName: $displayName,
            associate: $associate,
            provider: $provider,
            today: today($tenant->timezone ?: config('app.timezone'))->toDateString(),
        );

        return ['link' => $link, 'context' => $context];
    }

    public function revokeForGrant(int $grantId): int
    {
        $links = McpEphemeralLink::query()
            ->where('mcp_grant_id', $grantId)
            ->whereNull('revoked_at')
            ->get(['id', 'storage_path']);

        foreach ($links as $link) {
            $this->deleteArtifactFile($link->storage_path);
        }

        return McpEphemeralLink::query()
            ->where('mcp_grant_id', $grantId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /**
     * @return array{deleted_links: int, deleted_files: int}
     */
    public function pruneExpired(int $retentionDays = 7, bool $deleteExpiredRecordsImmediately = false): array
    {
        $deletedFiles = 0;
        $disk = Storage::disk('local');

        $expiredWithFiles = McpEphemeralLink::query()
            ->whereNotNull('storage_path')
            ->where(function ($q): void {
                $q->where('expires_at', '<', now())
                    ->orWhereNotNull('revoked_at')
                    ->orWhere(function ($exhausted): void {
                        $exhausted->whereColumn('uses_count', '>=', 'max_uses')
                            ->where(function ($time): void {
                                $time->whereNull('last_used_at')
                                    ->orWhere('last_used_at', '<', now()->subMinutes(2));
                            });
                    });
            })
            ->get(['id', 'storage_path']);

        foreach ($expiredWithFiles as $link) {
            if ($this->deleteArtifactFile($link->storage_path)) {
                $deletedFiles++;
            }
            $link->forceFill(['storage_path' => null])->saveQuietly();
        }

        $cutoff = $deleteExpiredRecordsImmediately ? now()->subHour() : now()->subDays(max(1, $retentionDays));
        $deletedLinks = McpEphemeralLink::query()
            ->where(function ($q) use ($cutoff): void {
                $q->where('expires_at', '<', $cutoff)
                    ->orWhere('revoked_at', '<', $cutoff);
            })
            ->delete();

        // Remove orphaned staged upload temp files older than 45 minutes.
        $stagedCutoff = now()->subMinutes(45)->getTimestamp();
        if ($disk->exists('mcp-staged-uploads')) {
            foreach ($disk->allFiles('mcp-staged-uploads') as $file) {
                if ($disk->lastModified($file) < $stagedCutoff) {
                    if ($disk->delete($file)) {
                        $deletedFiles++;
                    }
                }
            }
        }

        return [
            'deleted_links' => $deletedLinks,
            'deleted_files' => $deletedFiles,
        ];
    }

    public function documentPathForPurpose(string $purpose): string
    {
        $year = now()->format('Y');
        $month = now()->format('m');

        return match ($purpose) {
            'report.delivery' => "Relatorios/Entregas/{$year}/{$month}",
            'report.associate_receipt' => "Comprovantes/{$year}/{$month}",
            'report.billing' => "Faturamentos/{$year}/{$month}",
            'report.conference' => "Conferencias/{$year}/{$month}",
            'report.service_order' => "Servicos/Ordens/{$year}/{$month}",
            'report.service_accountability' => "Servicos/Relatorios/{$year}/{$month}",
            default => "Documentos/{$year}/{$month}",
        };
    }

    private function deleteArtifactFile(?string $path): bool
    {
        if (! is_string($path) || ! str_starts_with($path, 'mcp-artifacts/') || str_contains($path, '..')) {
            return false;
        }

        $disk = Storage::disk('local');
        if ($disk->exists($path)) {
            return $disk->delete($path);
        }

        return false;
    }

    private function sanitizeDownloadFilename(string $filename, string $extension): string
    {
        $stem = pathinfo(basename(str_replace('\\', '/', $filename)), PATHINFO_FILENAME);
        $slug = Str::slug($stem, '-');
        if ($slug === '') {
            $slug = 'documento-sgc-'.now()->format('Ymd-His');
        }

        return Str::limit($slug, 100, '').'.'.$extension;
    }

    private function absoluteUrl(string $relativePath): string
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        if (config('mcp.require_https') && str_starts_with(strtolower($appUrl), 'https://')) {
            return $appUrl.$relativePath;
        }

        return url($relativePath);
    }
}
