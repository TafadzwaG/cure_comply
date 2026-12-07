<?php

namespace App\Services;

use App\Models\ComplianceFramework;
use App\Models\ComplianceSubmission;
use App\Models\Dpia;
use App\Models\ExportRequest;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

class ExportFileBuilderService
{
    public function buildXlsx(ExportRequest $exportRequest): string
    {
        $payload = $exportRequest->payload ?? [];
        $headings = $payload['headings'] ?? [];
        $rows = $payload['rows'] ?? [];

        $relativePath = 'exports/'.$exportRequest->id.'/'.($exportRequest->file_name ?? 'export.xlsx');
        $absolutePath = tempnam(sys_get_temp_dir(), 'cure-export-');
        if ($absolutePath === false) {
            throw new RuntimeException('Unable to create temporary export file.');
        }

        try {
            $writer = new Writer;
            $writer->openToFile($absolutePath);
            $writer->addRow(new Row(array_map(fn ($heading) => Cell::fromValue($heading), $headings)));

            foreach ($rows as $row) {
                $writer->addRow(new Row(array_map(fn ($value) => Cell::fromValue($value), array_values($row))));
            }

            $writer->close();

            $stream = fopen($absolutePath, 'rb');
            if ($stream === false) {
                throw new RuntimeException('Unable to read temporary export file.');
            }
            try {
                if (! Storage::disk('private')->put($relativePath, $stream)) {
                    throw new RuntimeException("Unable to write export to [{$relativePath}].");
                }
            } finally {
                fclose($stream);
            }
        } finally {
            if (is_file($absolutePath)) {
                unlink($absolutePath);
            }
        }

        return $relativePath;
    }

    public function buildPdf(ExportRequest $exportRequest): string
    {
        $payload = $exportRequest->payload ?? [];
        $relativePath = 'exports/'.$exportRequest->id.'/'.($exportRequest->file_name ?? 'export.pdf');

        $binary = match ($exportRequest->source) {
            'frameworks.pdf' => $this->frameworkPdf((int) ($payload['framework_id'] ?? 0)),
            'submissions.pdf' => $this->submissionPdf((int) ($payload['submission_id'] ?? 0)),
            'dpias.pdf' => $this->dpiaPdf((int) ($payload['dpia_id'] ?? 0)),
            default => $this->genericPdf($payload),
        };

        $written = Storage::disk('private')->put($relativePath, $binary);

        if (! $written || ! Storage::disk('private')->exists($relativePath)) {
            throw new RuntimeException("Unable to write export to [{$relativePath}].");
        }

        return $relativePath;
    }

    protected function genericPdf(array $payload): string
    {
        $rows = array_map(fn ($row) => array_values((array) $row), $payload['rows'] ?? []);
        $headings = $payload['headings'] ?? [];

        if ($headings === [] && ! empty($payload['rows'][0]) && is_array($payload['rows'][0]) && ! array_is_list($payload['rows'][0])) {
            $headings = array_map(fn ($key) => Str::headline((string) $key), array_keys($payload['rows'][0]));
        }

        return Pdf::loadView('reports.generic', [
            'headings' => $headings,
            'rows' => $rows,
            'title' => $payload['title'] ?? 'Export',
        ])->setPaper('a4', count($headings) > 5 ? 'landscape' : 'portrait')->output();
    }

    protected function frameworkPdf(int $frameworkId): string
    {
        $framework = ComplianceFramework::query()
            ->with([
                'sections' => fn ($q) => $q->orderBy('sort_order'),
                'sections.questions' => fn ($q) => $q->orderBy('sort_order'),
            ])
            ->findOrFail($frameworkId);

        return Pdf::loadView('pdf.framework', ['framework' => $framework])->setPaper('a4')->output();
    }

    protected function submissionPdf(int $submissionId): string
    {
        $submission = ComplianceSubmission::query()
            ->with([
                'framework.sections' => fn ($q) => $q->orderBy('sort_order'),
                'framework.sections.questions' => fn ($q) => $q->orderBy('sort_order'),
                'responses.evidenceFiles.reviews',
                'score',
                'sectionScores.section',
                'tenant:id,name',
            ])
            ->findOrFail($submissionId);

        $dompdf = Pdf::loadView('pdf.submission', [
            'submission' => $submission,
            'responsesByQuestion' => $submission->responses->keyBy('compliance_question_id'),
        ])->setPaper('a4', 'landscape')->getDomPDF();

        $dompdf->render();
        $this->stampPageNumbers($dompdf);

        return $dompdf->output();
    }

    public function dpiaPdf(int $dpiaId): string
    {
        $dpia = Dpia::query()
            ->with(['tenant:id,name', 'owner:id,name', 'reviewer:id,name', 'risks', 'attachments'])
            ->findOrFail($dpiaId);

        $dompdf = Pdf::loadView('pdf.dpia', [
            'dpia' => $dpia,
            'sections' => config('dpia.sections'),
            'screeningQuestions' => config('dpia.screening'),
            'forms' => app(DpiaFormService::class),
        ])->setPaper('letter', 'portrait')->getDomPDF();

        $dompdf->render();
        $this->stampPageNumbers($dompdf);

        return $dompdf->output();
    }

    /**
     * CSS counter(pages) is not supported by dompdf, so draw "Page X of Y" in the footer after layout.
     */
    protected function stampPageNumbers(Dompdf $dompdf): void
    {
        $canvas = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $font = $metrics->getFont('DejaVu Serif') ?: $metrics->getFont('DejaVu Sans');
        $size = 8;
        $text = '{PAGE_NUM}';
        $width = $metrics->getTextWidth('00', $font, $size);

        // Right-aligned near the bottom margin, matching the formal DPIA report layout.
        $canvas->page_text($canvas->get_width() - 64 - $width, $canvas->get_height() - 36, $text, $font, $size, [0.2, 0.2, 0.2]);
    }
}
