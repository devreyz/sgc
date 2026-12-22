<?php

namespace App\Mcp;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class McpFileUploadService
{
    public const IMAGE_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public const PDF_MIME = [
        'application/pdf' => 'pdf',
    ];

    public function enforceUploadRateLimit(McpContext $context): void
    {
        $limiter = new RateLimiter(Cache::store());
        $key = 'mcp-upload:'.$context->grant->id;
        $limit = max(5, (int) config('mcp.upload_rate_limit_per_minute', 20));

        if ($limiter->tooManyAttempts($key, $limit)) {
            $wait = max(1, $limiter->availableIn($key));
            throw ValidationException::withMessages([
                'file' => "Muitos envios de arquivos em sequência. Aguarde {$wait} segundo(s) e tente novamente.",
            ]);
        }

        $limiter->hit($key, 60);
    }

    /**
     * Decode base64 (or data URL) and strictly verify size, finfo MIME, and magic bytes.
     *
     * @return array{bytes: string, mime: string, extension: string, filename: string, size_bytes: int, sha256: string}
     */
    public function decodeAndValidateBase64(string $base64OrDataUrl, ?string $filename, bool $allowPdf = true): array
    {
        $raw = trim($base64OrDataUrl);
        if ($raw === '') {
            throw ValidationException::withMessages(['file' => 'O arquivo enviado está vazio.']);
        }

        $declaredMime = null;
        if (str_starts_with(strtolower($raw), 'data:')) {
            $commaPos = strpos($raw, ',');
            if ($commaPos === false) {
                throw ValidationException::withMessages(['file' => 'Formato de imagem ou arquivo inválido.']);
            }
            $header = substr($raw, 5, $commaPos - 5);
            if (! str_contains(strtolower($header), ';base64')) {
                throw ValidationException::withMessages(['file' => 'O arquivo deve estar codificado em base64.']);
            }
            $declaredMime = strtolower(trim(explode(';', $header)[0]));
            if (in_array($declaredMime, ['image/svg+xml', 'text/html', 'application/xhtml+xml', 'text/xml', 'application/xml', 'text/x-php', 'application/javascript'], true)) {
                throw ValidationException::withMessages(['file' => 'Este tipo de arquivo não é permitido por segurança. Envie JPG, PNG, WebP'.($allowPdf ? ' ou PDF.' : '.')]);
            }
            $raw = substr($raw, $commaPos + 1);
        }

        $clean = preg_replace('/\s+/', '', $raw) ?? '';
        $bytes = base64_decode($clean, true);
        if ($bytes === false || $bytes === '') {
            throw ValidationException::withMessages(['file' => 'Não foi possível ler o arquivo enviado. Verifique se ele foi encaminhado corretamente.']);
        }

        return $this->validateBytes($bytes, $filename, $allowPdf);
    }

    /**
     * Validate an HTTP UploadedFile strictly by real contents (magic bytes + finfo), never trusting client headers.
     *
     * @return array{mime: string, extension: string, filename: string, size_bytes: int, sha256: string}
     */
    public function validateUploadedFile(UploadedFile $file, bool $allowPdf = true): array
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages(['file' => 'O envio do arquivo falhou. Tente novamente.']);
        }

        $path = $file->getRealPath();
        if (! is_string($path) || $path === '' || ! is_file($path)) {
            throw ValidationException::withMessages(['file' => 'Não foi possível acessar o arquivo enviado.']);
        }

        $maxBytes = max(1024, (int) config('mcp.max_upload_bytes', 8 * 1024 * 1024));
        $size = (int) filesize($path);
        if ($size <= 0 || $size > $maxBytes) {
            $maxMb = round($maxBytes / (1024 * 1024), 1);
            throw ValidationException::withMessages(['file' => "O arquivo deve ter entre 1 byte e {$maxMb} MB."]);
        }

        $bytes = file_get_contents($path);
        if (! is_string($bytes) || $bytes === '') {
            throw ValidationException::withMessages(['file' => 'Não foi possível ler o conteúdo do arquivo.']);
        }

        $validated = $this->validateBytes($bytes, $file->getClientOriginalName(), $allowPdf);
        unset($validated['bytes']);

        return $validated;
    }

    /**
     * @return array{bytes: string, mime: string, extension: string, filename: string, size_bytes: int, sha256: string}
     */
    private function validateBytes(string $bytes, ?string $filename, bool $allowPdf): array
    {
        $maxBytes = max(1024, (int) config('mcp.max_upload_bytes', 8 * 1024 * 1024));
        $size = strlen($bytes);
        if ($size === 0 || $size > $maxBytes) {
            $maxMb = round($maxBytes / (1024 * 1024), 1);
            throw ValidationException::withMessages(['file' => "O arquivo deve ter no máximo {$maxMb} MB."]);
        }

        // Explicitly block dangerous text/markup payloads even if disguised.
        $head = ltrim(substr($bytes, 0, 512));
        $headLower = strtolower($head);
        if (
            str_starts_with($headLower, '<svg')
            || str_starts_with($headLower, '<?xml')
            || str_starts_with($headLower, '<!doctype html')
            || str_starts_with($headLower, '<html')
            || str_starts_with($headLower, '<script')
            || str_starts_with($headLower, '<?php')
        ) {
            throw ValidationException::withMessages(['file' => 'Arquivo recusado por segurança. Envie apenas imagem JPG, PNG, WebP'.($allowPdf ? ' ou PDF.' : '.')]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = strtolower((string) $finfo->buffer($bytes));
        $magicMime = $this->detectMagicMime($bytes);

        $allowed = $allowPdf ? (self::IMAGE_MIMES + self::PDF_MIME) : self::IMAGE_MIMES;
        if ($magicMime === null || ! isset($allowed[$magicMime])) {
            $msg = $allowPdf
                ? 'Formato não aceito. Envie uma imagem JPG, PNG, WebP ou documento PDF válido.'
                : 'Este campo aceita apenas imagens JPG, PNG ou WebP.';
            throw ValidationException::withMessages(['file' => $msg]);
        }

        if ($detectedMime !== $magicMime && ! ($magicMime === 'image/webp' && in_array($detectedMime, ['application/octet-stream', 'image/webp'], true))) {
            throw ValidationException::withMessages(['file' => 'O conteúdo real do arquivo não corresponde a uma imagem ou PDF válido.']);
        }

        $ext = $allowed[$magicMime];
        $safeFilename = $this->sanitizeFilename($filename, $ext);

        return [
            'bytes' => $bytes,
            'mime' => $magicMime,
            'extension' => $ext,
            'filename' => $safeFilename,
            'size_bytes' => $size,
            'sha256' => hash('sha256', $bytes),
        ];
    }

    /**
     * Stage validated base64 bytes on the private local disk and return lightweight metadata only.
     *
     * @return array{staged_path: string, filename: string, mime_type: string, extension: string, size_bytes: int, sha256: string}
     */
    public function stageBase64(McpContext $context, string $base64OrDataUrl, ?string $filename, bool $allowPdf = true): array
    {
        $this->enforceUploadRateLimit($context);
        $decoded = $this->decodeAndValidateBase64($base64OrDataUrl, $filename, $allowPdf);
        $stagedPath = 'mcp-staged-uploads/'.(int) $context->tenant->id.'/'.Str::uuid().'.'.$decoded['extension'];

        if (! Storage::disk('local')->put($stagedPath, $decoded['bytes'])) {
            throw new \RuntimeException('Não foi possível armazenar temporariamente o comprovante.');
        }

        return [
            'staged_path' => $stagedPath,
            'filename' => $decoded['filename'],
            'mime_type' => $decoded['mime'],
            'extension' => $decoded['extension'],
            'size_bytes' => $decoded['size_bytes'],
            'sha256' => $decoded['sha256'],
        ];
    }

    /**
     * @template T
     * @param  callable(UploadedFile): T  $callback
     * @return T
     */
    public function withUploadedFileFromBytes(string $bytes, string $filename, string $mime, callable $callback): mixed
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'sgc_mcp_');
        if ($tmpPath === false) {
            throw new \RuntimeException('Não foi possível processar o arquivo temporário.');
        }

        try {
            if (file_put_contents($tmpPath, $bytes) === false) {
                throw new \RuntimeException('Não foi possível gravar o arquivo temporário.');
            }

            $uploaded = new UploadedFile($tmpPath, $filename, $mime, null, true);

            return $callback($uploaded);
        } finally {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    /**
     * @template T
     * @param  array{staged_path: string, filename: string, mime_type: string, sha256: string}  $stagedMeta
     * @param  callable(UploadedFile): T  $callback
     * @return T
     */
    public function withUploadedFileFromStaged(array $stagedMeta, callable $callback): mixed
    {
        $path = (string) ($stagedMeta['staged_path'] ?? '');
        if (! $this->isSafeStagedPath($path)) {
            throw ValidationException::withMessages(['file' => 'Caminho temporário de comprovante inválido.']);
        }

        if (! Storage::disk('local')->exists($path)) {
            throw ValidationException::withMessages(['file' => 'O comprovante anexado anteriormente expirou. Envie a foto/PDF novamente.']);
        }

        $bytes = (string) Storage::disk('local')->get($path);
        $expectedHash = (string) ($stagedMeta['sha256'] ?? '');
        if ($expectedHash !== '' && ! hash_equals($expectedHash, hash('sha256', $bytes))) {
            throw ValidationException::withMessages(['file' => 'A integridade do comprovante não pôde ser confirmada. Envie novamente.']);
        }

        return $this->withUploadedFileFromBytes(
            $bytes,
            (string) ($stagedMeta['filename'] ?? 'comprovante'),
            (string) ($stagedMeta['mime_type'] ?? 'application/octet-stream'),
            $callback,
        );
    }

    public function deleteStagedFile(?string $stagedPath): void
    {
        if (! is_string($stagedPath) || ! $this->isSafeStagedPath($stagedPath)) {
            return;
        }

        if (Storage::disk('local')->exists($stagedPath)) {
            Storage::disk('local')->delete($stagedPath);
        }
    }

    public function isSafeStagedPath(string $path): bool
    {
        return str_starts_with($path, 'mcp-staged-uploads/')
            && ! str_contains($path, '..')
            && ! str_contains($path, '\\')
            && preg_match('#^mcp-staged-uploads/\d+/[a-f0-9\-]{36}\.(jpg|png|webp|pdf)$#D', $path) === 1;
    }

    private function detectMagicMime(string $bytes): ?string
    {
        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }

        if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            return 'image/png';
        }

        if (strlen($bytes) >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') {
            return 'image/webp';
        }

        if (str_starts_with($bytes, '%PDF-')) {
            return 'application/pdf';
        }

        return null;
    }

    private function sanitizeFilename(?string $filename, string $extension): string
    {
        $base = basename(str_replace('\\', '/', trim((string) $filename)));
        $stem = pathinfo($base, PATHINFO_FILENAME);
        $slug = Str::slug($stem, '-');
        if ($slug === '') {
            $slug = 'comprovante-'.now()->format('Ymd-His');
        }

        return Str::limit($slug, 80, '').'.'.$extension;
    }
}
