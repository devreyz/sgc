<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\GeneratedDocument;
use App\Models\PdfLayoutTemplate;
use App\Models\Tenant;
use App\Services\Services\ServiceEvidenceImageOptimizer;
use Closure;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SecretaryDocumentAssets
{
    public function __construct(
        private readonly DocumentContentSanitizer $sanitizer,
        private readonly ServiceEvidenceImageOptimizer $optimizer,
    ) {}

    public function images(Tenant $tenant)
    {
        return Document::query()->where('tenant_id', $tenant->id)
            ->where('documentable_type', $tenant->getMorphClass())->where('documentable_id', $tenant->id)
            ->where('disk', 'local')->where('path', 'like', $this->directory($tenant).'/%');
    }

    public function upload(Tenant $tenant, UploadedFile $file, int $userId): Document
    {
        $original = $file->getContent();
        $metadata = @getimagesizefromstring($original);
        $mime = $metadata['mime'] ?? null;
        if (! in_array($mime, ['image/jpeg','image/png','image/webp'], true) || $metadata[0] * $metadata[1] > 20_000_000) {
            throw ValidationException::withMessages(['image' => 'Envie uma imagem PNG, JPEG ou WebP de até 20 megapixels.']);
        }
        [$bytes, $mime, $extension] = $this->optimizer->optimize($original, $mime, 'image', preferWebp: true);
        $size = strlen($bytes);
        abort_if($size > 512 * 1024, 422, 'A imagem otimizada ultrapassa 512 KB. Reduza suas dimensões.');
        $digestPath = $this->directory($tenant).'/'.hash('sha256', $bytes).'-';
        $path = $digestPath.Str::ulid().'.'.$extension;
        $disk = Storage::disk('local');
        $wroteFile = false;
        try {
            return $this->locked($tenant, function () use ($tenant, $file, $userId, $bytes, $mime, $extension, $size, $digestPath, $path, $disk, &$wroteFile): Document {
                $existing = $this->images($tenant)->where('path', 'like', $digestPath.'%')->first();
                if ($existing) {
                    abort_unless($disk->exists($existing->path) || $disk->put($existing->path, $bytes), 507, 'Não foi possível restaurar a imagem.');

                    return $existing;
                }
                abort_if($this->usage($tenant) + $size > $this->quota(), 422, 'A biblioteca da organização atingiu o limite de armazenamento.');
                $wroteFile = $disk->put($path, $bytes);
                abort_unless($wroteFile, 507, 'Não foi possível guardar a imagem.');

                return Document::query()->forceCreate([
                    'tenant_id' => $tenant->id, 'documentable_type' => $tenant->getMorphClass(),
                    'documentable_id' => $tenant->id, 'path' => $path, 'disk' => 'local',
                    'name' => Str::limit($file->getClientOriginalName(), 180, ''),
                    'original_name' => Str::limit($file->getClientOriginalName(), 180, ''),
                    'category' => 'foto', 'mime_type' => $mime,
                    'extension' => $extension, 'size' => $size, 'uploaded_by' => $userId,
                ]);
            });
        } catch (Throwable $error) {
            if ($wroteFile) $disk->delete($path);
            throw $error;
        }
    }

    public function locked(Tenant $tenant, Closure $operation): mixed
    {
        return DB::transaction(function () use ($tenant, $operation) {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();

            return $operation();
        });
    }

    public function usage(Tenant $tenant): int
    {
        return (int) $this->images($tenant)->sum('size');
    }

    public function quota(): int
    {
        return (int) config('secretary.image_quota_bytes');
    }

    public function remove(Tenant $tenant, int $id): void
    {
        $this->locked($tenant, function () use ($tenant, $id): void {
            $image = $this->images($tenant)->findOrFail($id);
            $reference = '%/secretary/images/'.$id;
            foreach ([GeneratedDocument::class, DocumentTemplate::class, PdfLayoutTemplate::class] as $model) {
                abort_if($model::withTrashed()->where('tenant_id', $tenant->id)->where(fn ($query) => $query
                    ->where('content', 'like', $reference.'"%')->orWhere('content', 'like', $reference."'%"))->exists(),
                    409, 'Esta imagem está em uso em um documento ou modelo.');
            }
            abort_if(DB::table('generated_document_revisions as revision')
                ->join('generated_documents as document', 'document.id', '=', 'revision.generated_document_id')
                ->where('document.tenant_id', $tenant->id)->where('revision.snapshot->content', 'like', $reference.'"%')->exists(),
                409, 'Esta imagem está em uso no histórico de um documento.');
            $disk = Storage::disk('local');
            abort_if($disk->exists($image->path) && ! $disk->delete($image->path), 507, 'Não foi possível excluir a imagem.');
            $image->delete();
        });
    }

    public function url(Tenant $tenant, int $imageId): string
    {
        return route('secretary.images.show', ['tenant' => $tenant->slug, 'image' => $imageId], false);
    }

    public function clean(Tenant $tenant, ?string $html, bool $forPdf = false, ?string $previousHtml = null): string
    {
        $sources = [];
        return $this->sanitizer->sanitize($html, function (string $source) use ($tenant, $forPdf, $previousHtml, &$sources): ?string {
            if (array_key_exists($source, $sources)) {
                return $sources[$source];
            }
            if (preg_match('~^/[^/]+/secretary/images/([1-9][0-9]*)$~D', $source, $matches)) {
                $image = $this->images($tenant)->find($matches[1]);
                return $sources[$source] = $image ? ($forPdf
                    ? $this->embedded(Storage::disk('local'), $image->path)
                    : $this->url($tenant, $image->id)) : null;
            }
            $prefix = 'tenants/'.$tenant->id.'/secretary/images/';
            if (preg_match('~^/storage/('.preg_quote($prefix, '~').'[A-Za-z0-9_-]+\.(?:png|jpe?g|webp))$~iD', $source, $matches)) {
                return $sources[$source] = $forPdf ? $this->embedded(Storage::disk('public'), $matches[1]) : $source;
            }
            if ($previousHtml && str_contains($previousHtml, $source)
                && preg_match('~^data:image/(?:png|jpe?g|webp);base64,[A-Za-z0-9+/=]+$~iD', $source)) {
                return $sources[$source] = $source;
            }

            return $sources[$source] = null;
        });
    }

    public function logo(Tenant $tenant): ?string
    {
        $path = ltrim((string) $tenant->logo, '/');
        if ($path === '' || str_contains($path, '..') || str_contains($path, ':') || str_contains($path, '\\')) {
            return null;
        }

        return $this->embedded(Storage::disk('public'), $path, 240, 120);
    }

    private function embedded(FilesystemAdapter $disk, string $path, int $maxWidth = 960, int $maxHeight = 960): ?string
    {
        $bytes = $disk->get($path);
        $mime = $bytes ? (getimagesizefromstring($bytes)['mime'] ?? null) : null;
        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return null;
        }

        $optimized = app(PdfImageOptimizer::class)->optimizeBytesForPdf(
            $bytes,
            'secretary:'.$path.':'.strlen($bytes),
            $maxWidth,
            $maxHeight,
        );

        return $optimized['data_uri'] ?? 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    private function directory(Tenant $tenant): string
    {
        return 'tenants/'.$tenant->id.'/secretary/images';
    }
}
