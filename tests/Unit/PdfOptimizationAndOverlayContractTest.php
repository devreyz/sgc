<?php

namespace Tests\Unit;

use App\Services\PdfImageOptimizer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PdfOptimizationAndOverlayContractTest extends TestCase
{
    public function test_dompdf_font_subsetting_is_enabled_and_produces_compact_pdf(): void
    {
        self::assertTrue((bool) config('dompdf.options.enable_font_subsetting'));
        self::assertFalse((bool) config('dompdf.options.enable_php'));
        self::assertFalse((bool) config('dompdf.options.enable_remote'));

        $optimizer = app(PdfImageOptimizer::class);
        $opaquePng = $this->makeSyntheticPng(1400, 1400, false);
        $optimized = $optimizer->optimizeBytesForPdf($opaquePng, 'test-logo-opaque', 600, 400);

        self::assertNotNull($optimized);
        self::assertSame('image/png', $optimized['mime']);

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{font-family:"DejaVu Sans",sans-serif;font-size:10px}</style></head>'
            .'<body><img src="'.$optimized['data_uri'].'" style="max-height:50px"><h1>Comprovante 0051/2026</h1>'
            .'<p>Associação Comunitária — Valor R$ 1.234,56</p></body></html>';

        $pdf = Pdf::loadHTML($html)->setPaper('a4');
        $pdf->render();
        $canvas = $pdf->getDomPDF()->getCanvas();
        $font = $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $canvas->page_text(43, $canvas->get_height() - 24, 'Gerado em 31/12/2026 09:10:00 (Brasília)', $font, 7, [0.4, 0.44, 0.46]);
        $canvas->page_script(function (int $page, int $total, \Dompdf\Canvas $cv) use ($font): void {
            $cv->text(500, $cv->get_height() - 24, "Página {$page} de {$total}", $font, 7, [0.4, 0.44, 0.46]);
        });
        $output = $pdf->output();

        self::assertStringStartsWith('%PDF-', $output);
        self::assertLessThan(150 * 1024, strlen($output), 'PDF de 1 página com DejaVu Sans e logo nítida otimizada deve ficar abaixo de 150 KB.');
    }

    public function test_pdf_image_optimizer_preserves_sharp_logos_and_optimizes_only_when_needed(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $optimizer = app(PdfImageOptimizer::class);

        // Lossless pass-through for PNG already within 600x400 and <= 180 KB
        $smallPng = $this->makeSyntheticPng(320, 200, false);
        $passThrough = $optimizer->optimizeBytesForPdf($smallPng, 'small-png', 600, 400);
        self::assertNotNull($passThrough);
        self::assertSame('image/png', $passThrough['mime']);
        self::assertSame($smallPng, $passThrough['bytes']);

        // Oversized opaque PNG -> resized to <= 600x400, preserved as crisp PNG when compact
        $largePng = $this->makeSyntheticPng(1400, 700, false);
        $optOpaque = $optimizer->optimizeBytesForPdf($largePng, 'opaque-test', 600, 400);
        self::assertNotNull($optOpaque);
        self::assertSame('image/png', $optOpaque['mime']);
        $dimOpaque = getimagesizefromstring($optOpaque['bytes']);
        self::assertLessThanOrEqual(600, $dimOpaque[0]);
        self::assertLessThanOrEqual(400, $dimOpaque[1]);

        // JPEG source > limit -> resized as high-quality JPEG (q=92)
        $largeJpg = $this->makeSyntheticJpeg(1400, 700);
        $optJpg = $optimizer->optimizeBytesForPdf($largeJpg, 'jpg-test', 600, 400);
        self::assertNotNull($optJpg);
        self::assertSame('image/jpeg', $optJpg['mime']);
        $dimJpg = getimagesizefromstring($optJpg['bytes']);
        self::assertLessThanOrEqual(600, $dimJpg[0]);
        self::assertLessThanOrEqual(400, $dimJpg[1]);

        // Complex opaque PNG with tiny maxByteSize -> falls back to high-quality JPEG when smaller
        $complexPng = $this->makeComplexOpaquePng(600, 400);
        $optFallback = $optimizer->optimizeBytesForPdf($complexPng, 'opaque-fallback', 600, 400, 92, 'png', 1024);
        self::assertNotNull($optFallback);
        self::assertSame('image/jpeg', $optFallback['mime']);

        // Transparent raster -> compressed PNG preserving alpha + cache hit
        $transparentPng = $this->makeSyntheticPng(1200, 1200, true);
        $optTrans = $optimizer->optimizeBytesForPdf($transparentPng, 'trans-test', 600, 400);
        self::assertNotNull($optTrans);
        self::assertSame('image/png', $optTrans['mime']);
        $dimTrans = getimagesizefromstring($optTrans['bytes']);
        self::assertLessThanOrEqual(600, $dimTrans[0]);
        self::assertLessThanOrEqual(400, $dimTrans[1]);

        $optTransCached = $optimizer->optimizeBytesForPdf($transparentPng, 'trans-test', 600, 400);
        self::assertSame($optTrans['bytes'], $optTransCached['bytes']);

        // Upload optimization preserves light PNG <= 1024px and <= 350 KB
        Storage::disk('public')->put('tenants/logos/light.png', $smallPng);
        self::assertSame('tenants/logos/light.png', $optimizer->optimizeLogoOnUpload('tenants/logos/light.png', 'public', 1024));
        self::assertTrue(Storage::disk('public')->exists('tenants/logos/light.png'));

        // Upload optimization converts oversized PNG (> 1024px) to WebP <= 1024px
        Storage::disk('public')->put('tenants/logos/sample.png', $largePng);
        $newPath = $optimizer->optimizeLogoOnUpload('tenants/logos/sample.png', 'public', 1024);
        self::assertStringEndsWith('.webp', $newPath);
        self::assertTrue(Storage::disk('public')->exists($newPath));
        self::assertFalse(Storage::disk('public')->exists('tenants/logos/sample.png'));
        $webpSize = getimagesizefromstring(Storage::disk('public')->get($newPath));
        self::assertLessThanOrEqual(1024, max($webpSize[0], $webpSize[1]));

        // Preserves SVG untouched
        Storage::disk('public')->put('tenants/logos/mark.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"></svg>');
        self::assertSame('tenants/logos/mark.svg', $optimizer->optimizeLogoOnUpload('tenants/logos/mark.svg', 'public'));

        // Returns missing path untouched without throwing
        self::assertSame('tenants/logos/nonexistent.png', $optimizer->optimizeLogoOnUpload('tenants/logos/nonexistent.png', 'public'));
    }

    public function test_overlay_manager_excludes_filament_modals_and_non_overlay_elements(): void
    {
        $js = File::get(resource_path('js/campo-overlay-manager.js'));

        self::assertStringContainsString(':not(.fi-modal):not([data-fi-modal-id])', $js);
        self::assertStringContainsString("el.classList?.contains('fi-modal')", $js);
        self::assertStringContainsString("el.hasAttribute?.('data-fi-modal-id')", $js);
        self::assertStringContainsString("el.hasAttribute?.('x-cloak')", $js);
        self::assertStringContainsString("cs.position === 'static' || cs.position === 'relative'", $js);
        self::assertStringContainsString("livewire:navigated", $js);
    }

    private function makeSyntheticPng(int $width, int $height, bool $withTransparency): string
    {
        $im = imagecreatetruecolor($width, $height);
        if ($withTransparency) {
            imagesavealpha($im, true);
            $bg = imagecolorallocatealpha($im, 0, 0, 0, 127);
            imagefill($im, 0, 0, $bg);
        } else {
            $bg = imagecolorallocate($im, 255, 255, 255);
            imagefill($im, 0, 0, $bg);
        }

        $green = imagecolorallocate($im, 23, 60, 46);
        imagefilledellipse($im, (int) ($width / 2), (int) ($height / 2), (int) ($width * 0.7), (int) ($height * 0.7), $green);

        ob_start();
        imagepng($im, null, 6);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    private function makeComplexOpaquePng(int $width, int $height): string
    {
        $im = imagecreatetruecolor($width, $height);
        mt_srand(42);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $r = (int) min(255, max(0, ($x * 255 / $width) + mt_rand(-12, 12)));
                $g = (int) min(255, max(0, ($y * 255 / $height) + mt_rand(-12, 12)));
                $b = (int) min(255, max(0, (($x + $y) * 127 / ($width + $height)) + mt_rand(-12, 12)));
                imagesetpixel($im, $x, $y, ($r << 16) | ($g << 8) | $b);
            }
        }

        ob_start();
        imagepng($im, null, 6);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    private function makeSyntheticJpeg(int $width, int $height): string
    {
        $im = imagecreatetruecolor($width, $height);
        $bg = imagecolorallocate($im, 255, 255, 255);
        imagefill($im, 0, 0, $bg);
        $green = imagecolorallocate($im, 23, 60, 46);
        imagefilledellipse($im, (int) ($width / 2), (int) ($height / 2), (int) ($width * 0.7), (int) ($height * 0.7), $green);

        ob_start();
        imagejpeg($im, null, 92);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }
}
