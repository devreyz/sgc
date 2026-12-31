<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

final class PdfImageOptimizer
{
    private const CACHE_DIR = 'pdf-image-cache';

    /**
     * Optimize a local image file for crisp, compact embedding inside DomPDF documents.
     * Leaves PNG/JPEG images untouched when already within dimension and byte limits.
     * When optimization is needed, preserves lossless PNG (level 9) for PNG/transparent
     * logos and only uses high-quality JPEG (q=92) for JPEG sources or oversized opaque images.
     * SVGs are returned as-is.
     *
     * @return array{mime: string, bytes: string, data_uri: string}|null
     */
    public function optimizeForPdf(
        string $filePath,
        int $maxWidth = 600,
        int $maxHeight = 400,
        int $jpegQuality = 92,
        int $maxByteSize = 184320,
    ): ?array {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            return null;
        }

        $bytes = @file_get_contents($filePath);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mtime = @filemtime($filePath) ?: 0;
        $cacheKey = "file:{$filePath}:{$mtime}:".strlen($bytes).":{$extension}";

        return $this->optimizeBytesForPdf($bytes, $cacheKey, $maxWidth, $maxHeight, $jpegQuality, $extension, $maxByteSize);
    }

    /**
     * Optimize raw image bytes for crisp, compact embedding inside DomPDF documents.
     *
     * @return array{mime: string, bytes: string, data_uri: string}|null
     */
    public function optimizeBytesForPdf(
        string $bytes,
        string $cacheKey,
        int $maxWidth = 600,
        int $maxHeight = 400,
        int $jpegQuality = 92,
        ?string $extensionHint = null,
        int $maxByteSize = 184320,
    ): ?array {
        if ($bytes === '') {
            return null;
        }

        if ($this->looksLikeSvg($bytes, $extensionHint)) {
            return [
                'mime' => 'image/svg+xml',
                'bytes' => $bytes,
                'data_uri' => 'data:image/svg+xml;base64,'.base64_encode($bytes),
            ];
        }

        $info = @getimagesizefromstring($bytes);
        $sourceMime = is_array($info) ? ($info['mime'] ?? null) : null;
        if (! $sourceMime || ! in_array($sourceMime, ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
            return null;
        }

        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);

        // Lossless pass-through when already PDF-native (PNG/JPEG), sharp, and within limits
        if (in_array($sourceMime, ['image/png', 'image/jpeg'], true)
            && $width > 0
            && $height > 0
            && $width <= $maxWidth
            && $height <= $maxHeight
            && strlen($bytes) <= $maxByteSize) {
            return [
                'mime' => $sourceMime,
                'bytes' => $bytes,
                'data_uri' => 'data:'.$sourceMime.';base64,'.base64_encode($bytes),
            ];
        }

        $hash = sha1($cacheKey.'|'.sha1($bytes).'|'.$maxWidth.'x'.$maxHeight.'|q'.$jpegQuality.'|b'.$maxByteSize.'|v2');
        $cached = $this->readCache($hash);
        if ($cached !== null) {
            return $cached;
        }

        $optimized = $this->transcodeForPdf($bytes, $sourceMime, $maxWidth, $maxHeight, $jpegQuality, $maxByteSize);
        if ($optimized === null) {
            return [
                'mime' => $sourceMime,
                'bytes' => $bytes,
                'data_uri' => 'data:'.$sourceMime.';base64,'.base64_encode($bytes),
            ];
        }

        $this->writeCache($hash, $optimized['mime'], $optimized['bytes']);

        return $optimized;
    }

    /**
     * Optimize an uploaded tenant logo on disk only when it exceeds dimension or size limits.
     * Preserves SVG files and already-compact PNG/JPEG/WebP logos in their original quality.
     */
    public function optimizeLogoOnUpload(
        string $relativePath,
        string $disk = 'public',
        int $maxDimension = 1024,
        int $webpQuality = 92,
        int $maxByteSize = 358400,
    ): string {
        $clean = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            return $relativePath;
        }

        $extension = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
        if ($extension === 'svg') {
            return $relativePath;
        }

        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            return $relativePath;
        }

        try {
            $storage = Storage::disk($disk);
            if (! $storage->exists($clean)) {
                return $relativePath;
            }

            $bytes = $storage->get($clean);
            if (! is_string($bytes) || $bytes === '') {
                return $relativePath;
            }

            $info = @getimagesizefromstring($bytes);
            if (! is_array($info)) {
                return $relativePath;
            }

            $width = (int) $info[0];
            $height = (int) $info[1];
            $mime = (string) ($info['mime'] ?? '');

            if ($width <= 0 || $height <= 0 || ! in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
                return $relativePath;
            }

            // Preserve original quality when already within size and dimension limits
            if (max($width, $height) <= $maxDimension && strlen($bytes) <= $maxByteSize) {
                return $relativePath;
            }

            $source = @imagecreatefromstring($bytes);
            if (! $source) {
                return $relativePath;
            }

            [$targetW, $targetH] = $this->fitDimensions($width, $height, $maxDimension, $maxDimension);
            $canvas = $this->resampleWithAlpha($source, $width, $height, $targetW, $targetH);
            imagedestroy($source);

            if (! $canvas) {
                return $relativePath;
            }

            ob_start();
            $ok = @imagewebp($canvas, null, max(50, min(95, $webpQuality)));
            $webpBytes = ob_get_clean();
            imagedestroy($canvas);

            if (! $ok || ! is_string($webpBytes) || $webpBytes === '') {
                return $relativePath;
            }

            // Keep original if WebP ended up larger than a same-sized original
            if ($targetW === $width && $targetH === $height && strlen($webpBytes) >= strlen($bytes)) {
                return $relativePath;
            }

            $dir = trim(dirname($clean), '.');
            $base = pathinfo($clean, PATHINFO_FILENAME);
            $newPath = ($dir !== '' ? $dir.'/' : '').$base.'.webp';

            if ($newPath === $clean) {
                $storage->put($newPath, $webpBytes, 'public');

                return $newPath;
            }

            if ($storage->exists($newPath)) {
                $newPath = ($dir !== '' ? $dir.'/' : '').$base.'-'.substr(sha1($webpBytes), 0, 8).'.webp';
            }

            $storage->put($newPath, $webpBytes, 'public');
            $storage->delete($clean);

            return $newPath;
        } catch (\Throwable) {
            return $relativePath;
        }
    }

    /**
     * @return array{mime: string, bytes: string, data_uri: string}|null
     */
    private function transcodeForPdf(
        string $bytes,
        string $sourceMime,
        int $maxWidth,
        int $maxHeight,
        int $jpegQuality,
        int $maxByteSize = 184320,
    ): ?array {
        if (! extension_loaded('gd')) {
            return null;
        }

        try {
            $source = @imagecreatefromstring($bytes);
            if (! $source) {
                return null;
            }

            $width = imagesx($source);
            $height = imagesy($source);
            if ($width <= 0 || $height <= 0) {
                imagedestroy($source);

                return null;
            }

            [$targetW, $targetH] = $this->fitDimensions($width, $height, $maxWidth, $maxHeight);
            $canvas = $this->resampleWithAlpha($source, $width, $height, $targetW, $targetH);
            imagedestroy($source);

            if (! $canvas) {
                return null;
            }

            $hasTransparency = $this->hasRealTransparency($canvas, $targetW, $targetH);
            $preferJpeg = $sourceMime === 'image/jpeg';

            $encodePng = function () use ($canvas): ?string {
                ob_start();
                $ok = @imagepng($canvas, null, 9);
                $data = ob_get_clean();

                return ($ok && is_string($data) && $data !== '') ? $data : null;
            };

            $encodeJpeg = function () use ($canvas, $targetW, $targetH, $jpegQuality): ?string {
                $opaque = imagecreatetruecolor($targetW, $targetH);
                $white = imagecolorallocate($opaque, 255, 255, 255);
                imagefill($opaque, 0, 0, $white);
                imagealphablending($opaque, true);
                imagecopy($opaque, $canvas, 0, 0, 0, 0, $targetW, $targetH);
                ob_start();
                $ok = @imagejpeg($opaque, null, max(50, min(95, $jpegQuality)));
                $data = ob_get_clean();
                imagedestroy($opaque);

                return ($ok && is_string($data) && $data !== '') ? $data : null;
            };

            $outBytes = null;
            $outMime = null;

            if ($hasTransparency) {
                $outBytes = $encodePng();
                $outMime = 'image/png';
            } elseif ($preferJpeg) {
                $outBytes = $encodeJpeg();
                $outMime = 'image/jpeg';
            } else {
                // Keep lossless PNG first (crisp logos/text), fall back to high-quality JPEG only if oversized
                $pngBytes = $encodePng();
                if ($pngBytes !== null && strlen($pngBytes) <= $maxByteSize) {
                    $outBytes = $pngBytes;
                    $outMime = 'image/png';
                } else {
                    $jpegBytes = $encodeJpeg();
                    if ($jpegBytes !== null && ($pngBytes === null || strlen($jpegBytes) < strlen($pngBytes))) {
                        $outBytes = $jpegBytes;
                        $outMime = 'image/jpeg';
                    } else {
                        $outBytes = $pngBytes;
                        $outMime = 'image/png';
                    }
                }
            }

            imagedestroy($canvas);

            if ($outBytes === null || $outMime === null) {
                return null;
            }

            // If source is already a smaller JPEG/PNG (never WebP, which DomPDF re-encodes as raw PNG)
            if ($sourceMime !== 'image/webp'
                && $sourceMime !== 'image/gif'
                && strlen($outBytes) >= strlen($bytes)
                && $targetW === $width
                && $targetH === $height) {
                return [
                    'mime' => $sourceMime,
                    'bytes' => $bytes,
                    'data_uri' => 'data:'.$sourceMime.';base64,'.base64_encode($bytes),
                ];
            }

            return [
                'mime' => $outMime,
                'bytes' => $outBytes,
                'data_uri' => 'data:'.$outMime.';base64,'.base64_encode($outBytes),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function fitDimensions(int $width, int $height, int $maxWidth, int $maxHeight): array
    {
        if ($width <= $maxWidth && $height <= $maxHeight) {
            return [$width, $height];
        }

        $scale = min($maxWidth / $width, $maxHeight / $height);

        return [
            max(1, (int) round($width * $scale)),
            max(1, (int) round($height * $scale)),
        ];
    }

    /**
     * @param  \GdImage  $source
     * @return \GdImage|false
     */
    private function resampleWithAlpha($source, int $srcW, int $srcH, int $dstW, int $dstH)
    {
        $canvas = imagecreatetruecolor($dstW, $dstH);
        if (! $canvas) {
            return false;
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        return $canvas;
    }

    /**
     * Detect whether an image contains any pixel with meaningful transparency.
     *
     * @param  \GdImage  $image
     */
    private function hasRealTransparency($image, int $width, int $height): bool
    {
        $stepX = max(1, (int) floor($width / 64));
        $stepY = max(1, (int) floor($height / 64));

        for ($y = 0; $y < $height; $y += $stepY) {
            for ($x = 0; $x < $width; $x += $stepX) {
                $rgba = imagecolorat($image, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;
                if ($alpha > 1) {
                    return true;
                }
            }
        }

        return false;
    }

    private function looksLikeSvg(string $bytes, ?string $extensionHint): bool
    {
        if ($extensionHint === 'svg') {
            return true;
        }

        $head = ltrim(substr($bytes, 0, 512));

        return str_starts_with($head, '<svg')
            || (str_starts_with($head, '<?xml') && str_contains(strtolower($head), '<svg'));
    }

    /**
     * @return array{mime: string, bytes: string, data_uri: string}|null
     */
    private function readCache(string $hash): ?array
    {
        try {
            $disk = Storage::disk('local');
            $metaPath = self::CACHE_DIR.'/'.$hash.'.json';
            if (! $disk->exists($metaPath)) {
                return null;
            }

            $meta = json_decode($disk->get($metaPath), true);
            $mime = is_array($meta) ? ($meta['mime'] ?? null) : null;
            $ext = is_array($meta) ? ($meta['ext'] ?? null) : null;
            if (! is_string($mime) || ! is_string($ext)) {
                return null;
            }

            $binPath = self::CACHE_DIR.'/'.$hash.'.'.$ext;
            if (! $disk->exists($binPath)) {
                return null;
            }

            $bytes = $disk->get($binPath);
            if (! is_string($bytes) || $bytes === '') {
                return null;
            }

            return [
                'mime' => $mime,
                'bytes' => $bytes,
                'data_uri' => 'data:'.$mime.';base64,'.base64_encode($bytes),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    private function writeCache(string $hash, string $mime, string $bytes): void
    {
        try {
            $ext = $mime === 'image/png' ? 'png' : 'jpg';
            $disk = Storage::disk('local');
            $disk->put(self::CACHE_DIR.'/'.$hash.'.'.$ext, $bytes);
            $disk->put(self::CACHE_DIR.'/'.$hash.'.json', json_encode([
                'mime' => $mime,
                'ext' => $ext,
                'size' => strlen($bytes),
            ]));
        } catch (\Throwable) {
            // Cache write failures must never break PDF rendering
        }
    }
}
