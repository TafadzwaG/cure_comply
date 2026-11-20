<?php

namespace App\Services;

use App\Models\PotrazAssessment;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Renders a POTRAZ Annexure A assessment in the layout of the published checklist.
 */
class PotrazAssessmentPdf
{
    public function __construct(private PotrazAssessmentService $assessments) {}

    public function render(PotrazAssessment $assessment): string
    {
        $score = $this->assessments->score($assessment->answers ?? []);

        $dompdf = Pdf::loadView('pdf.potraz-assessment', [
            'assessment' => $assessment,
            'sections' => $this->assessments->sections(),
            'answers' => $assessment->answers ?? [],
            'answerOptions' => config('potraz_assessment.answers'),
            'document' => config('potraz_assessment.document'),
            'legend' => config('potraz_assessment.legend'),
            'score' => $score,
            'findings' => $this->assessments->resolvedFindings($assessment, $score),
            'statuses' => PotrazAssessmentService::STATUSES,
            'priorities' => PotrazAssessmentService::PRIORITIES,
            'types' => PotrazAssessment::TYPES,
            'methods' => PotrazAssessment::METHODS,
            'crest' => resource_path('images/potraz/crest.png'),
            'watermark' => resource_path('images/potraz/watermark.png'),
        ])->setPaper('a4', 'portrait')->getDomPDF();

        $dompdf->render();
        $this->stampPageNumbers($dompdf);

        return $dompdf->output();
    }

    /** "Page | N" in the header, as in the original. dompdf has no CSS page counter total. */
    private function stampPageNumbers(\Dompdf\Dompdf $dompdf): void
    {
        $canvas = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $bold = $metrics->getFont('Helvetica', 'bold');
        $regular = $metrics->getFont('Helvetica');
        $blue = [0.282, 0.443, 0.722]; // #4871B8

        $canvas->page_text(56, 41, 'Page', $bold, 9, $blue);
        $canvas->page_line(83.5, 41, 83.5, 52, $blue, 0.8);
        $canvas->page_text(88, 41, '{PAGE_NUM}', $regular, 9, $blue);
    }
}
