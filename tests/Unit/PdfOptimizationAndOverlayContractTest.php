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
        $opaquePng = $this->makeSyntheticPng(1000, 1000, false);
        $optimized = $optimizer->optimizeBytesForPdf($opaquePng, 'test-logo-opaque', 240, 120);

        self::assertNotNull($optimized);
        self::assertSame('image/jpeg', $optimized['mime']);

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
        self::assertLessThan(120 * 1024, strlen($output), 'PDF de 1 página com DejaVu Sans e logo otimizada deve ficar abaixo de 120 KB.');
    }

    public function test_pdf_image_optimizer_handles_opacity_transparency_cache_and_upload_webp(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $optimizer = app(PdfImageOptimizer::class);

        // Opaque raster -> JPEG
        $opaquePng = $this->makeSyntheticPng(900, 450, false);
        $optOpaque = $optimizer->optimizeBytesForPdf($opaquePng, 'opaque-test', 240, 120);
        self::assertNotNull($optOpaque);
        self::assertSame('image/jpeg', $optOpaque['mime']);
        $dimOpaque = getimagesizefromstring($optOpaque['bytes']);
        self::assertLessThanOrEqual(240, $dimOpaque[0]);
        self::assertLessThanOrEqual(120, $dimOpaque[1]);

        // Transparent raster -> compressed PNG
        $transparentPng = $this->makeSyntheticPng(600, 600, true);
        $optTrans = $optimizer->optimizeBytesForPdf($transparentPng, 'trans-test', 240, 120);
        self::assertNotNull($optTrans);
        self::assertSame('image/png', $optTrans['mime']);
        $dimTrans = getimagesizefromstring($optTrans['bytes']);
        self::assertLessThanOrEqual(240, $dimTrans[0]);
        self::assertLessThanOrEqual(120, $dimTrans[1]);

        // Second call hits cache with identical result
        $optTransCached = $optimizer->optimizeBytesForPdf($transparentPng, 'trans-test', 240, 120);
        self::assertSame($optTrans['bytes'], $optTransCached['bytes']);

        // Upload optimization converts heavy PNG to WebP <= 512px
        Storage::disk('public')->put('tenants/logos/sample.png', $opaquePng);
        $newPath = $optimizer->optimizeLogoOnUpload('tenants/logos/sample.png', 'public', 512);
        self::assertStringEndsWith('.webp', $newPath);
        self::assertTrue(Storage::disk('public')->exists($newPath));
        self::assertFalse(Storage::disk('public')->exists('tenants/logos/sample.png'));
        $webpSize = getimagesizefromstring(Storage::disk('public')->get($newPath));
        self::assertLessThanOrEqual(512, max($webpSize[0], $webpSize[1]));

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
}
