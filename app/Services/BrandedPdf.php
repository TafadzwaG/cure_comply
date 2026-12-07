<?php

namespace App\Services;

use App\Models\Tenant;
use App\Support\TenantBranding;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Dompdf;

/**
 * Renders a report view as a PDF in the workspace's branding (logo, colors) and
 * stamps "Page X of Y" in the footer. Views get the branding as $brand and lay
 * themselves out with the pdf.partials.* header, footer and styles.
 */
class BrandedPdf
{
    /** Page margins in points, shared by pdf.partials.styles and the page-number stamp. */
    public const MARGIN_TOP = 80;

    public const MARGIN_SIDE = 36;

    public const MARGIN_BOTTOM = 50;

    public function render(string $view, array $data, ?Tenant $tenant, string $paper = 'a4', string $orientation = 'portrait'): string
    {
        $brand = TenantBranding::forDocuments($tenant);

        $dompdf = Pdf::loadView($view, $data + ['brand' => $brand])
            ->setPaper($paper, $orientation)
            ->getDomPDF();

        $dompdf->render();
        $this->stampPageNumbers($dompdf);

        return $dompdf->output();
    }

    /**
     * dompdf has no CSS page total, so draw the page numbers onto the canvas after
     * layout, right-aligned on the footer line drawn by pdf.partials.footer.
     */
    protected function stampPageNumbers(Dompdf $dompdf): void
    {
        $canvas = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $font = $metrics->getFont('DejaVu Sans');
        $size = 7;
        $width = $metrics->getTextWidth('Page 00 of 00', $font, $size);

        $canvas->page_text(
            $canvas->get_width() - self::MARGIN_SIDE - $width,
            $canvas->get_height() - self::MARGIN_BOTTOM + 23,
            'Page {PAGE_NUM} of {PAGE_COUNT}',
            $font,
            $size,
            [0.39, 0.45, 0.55],
        );
    }
}
