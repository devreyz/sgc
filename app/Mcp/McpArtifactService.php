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

        $ttlMinutes = max(3, min(60, (int) config('mcp.ephemeral_link_ttl_minutes', 15)));
        $maxUses = max(1, min(20, (int) config('mcp.ephemeral_download_max_uses', 5)));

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
            'metadata' => $metadata,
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
            ],
        ]);

        $downloadUrl = $this->absoluteUrl(route('mcp.artifacts.download', ['token' => $plainToken], false));

        return [
            'download_url' => $downloadUrl,
            'titulo' => $link->title,
            'arquivo' => $safeName,
            'tipo_arquivo' => $mimeType === 'application/pdf' ? 'PDF' : 'Arquivo',
            'tamanho_kb' => round(strlen($bytes) / 1024, 1),
            'expira_em' => $link->expires_at->toIso8601String(),
            'validade_minutos' => $ttlMinutes,
            'downloads_disponiveis' => $maxUses,
            'aviso_seguranca' => 'Este é um link temporário e privado desta organização. Envie apenas ao destinatário autorizado.',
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
        $ttlMinutes = max(3, min(60, (int) config('mcp.ephemeral_link_ttl_minutes', 15)));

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
    public function pruneExpired(int $retentionDays = 7): array
    {
        $deletedFiles = 0;
        $disk = Storage::disk('local');

        $expiredWithFiles = McpEphemeralLink::query()
            ->whereNotNull('storage_path')
            ->where(function ($q): void {
                $q->where('expires_at', '<', now()->subHour())
                    ->orWhereNotNull('revoked_at')
                    ->orWhereColumn('uses_count', '>=', 'max_uses');
            })
            ->get(['id', 'storage_path']);

        foreach ($expiredWithFiles as $link) {
            if ($this->deleteArtifactFile($link->storage_path)) {
                $deletedFiles++;
            }
            $link->forceFill(['storage_path' => null])->saveQuietly();
        }

        $cutoff = now()->subDays(max(1, $retentionDays));
        $deletedLinks = McpEphemeralLink::query()
            ->where(function ($q) use ($cutoff): void {
                $q->where('expires_at', '<', $cutoff)
                    ->orWhere('revoked_at', '<', $cutoff);
            })
            ->delete();

        // Remove orphaned staged upload temp files older than 2 hours.
        $stagedCutoff = now()->subHours(2)->getTimestamp();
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
