<?php

namespace App\Services;

use App\Exports\XlsxBranding;
use App\Models\ComplianceFramework;
use App\Models\ComplianceSubmission;
use App\Models\Dpia;
use App\Models\ExportRequest;
use App\Models\Tenant;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

class ExportFileBuilderService
{
    public function __construct(protected BrandedPdf $pdf) {}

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
            $writer = new Writer(XlsxBranding::options(count($headings)));
            $writer->openToFile($absolutePath);
            XlsxBranding::writeTable($writer, $headings, $rows, $exportRequest->tenant, $payload['title'] ?? null);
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
            'frameworks.pdf' => $this->frameworkPdf((int) ($payload['framework_id'] ?? 0), $exportRequest->tenant),
            'submissions.pdf' => $this->submissionPdf((int) ($payload['submission_id'] ?? 0)),
            'dpias.pdf' => $this->dpiaPdf((int) ($payload['dpia_id'] ?? 0)),
            default => $this->genericPdf($payload, $exportRequest->tenant),
        };

        $written = Storage::disk('private')->put($relativePath, $binary);

        if (! $written || ! Storage::disk('private')->exists($relativePath)) {
            throw new RuntimeException("Unable to write export to [{$relativePath}].");
        }

        return $relativePath;
    }

    protected function genericPdf(array $payload, ?Tenant $tenant): string
    {
        $rows = array_map(fn ($row) => array_values((array) $row), $payload['rows'] ?? []);
        $headings = $payload['headings'] ?? [];

        if ($headings === [] && ! empty($payload['rows'][0]) && is_array($payload['rows'][0]) && ! array_is_list($payload['rows'][0])) {
            $headings = array_map(fn ($key) => Str::headline((string) $key), array_keys($payload['rows'][0]));
        }

        return $this->pdf->render('reports.generic', [
            'headings' => $headings,
            'rows' => $rows,
            'title' => $payload['title'] ?? 'Export',
        ], $tenant, 'a4', count($headings) > 5 ? 'landscape' : 'portrait');
    }

    protected function frameworkPdf(int $frameworkId, ?Tenant $tenant): string
    {
        $framework = ComplianceFramework::query()
            ->with([
                'sections' => fn ($q) => $q->orderBy('sort_order'),
                'sections.questions' => fn ($q) => $q->orderBy('sort_order'),
            ])
            ->findOrFail($frameworkId);

        return $this->pdf->render('pdf.framework', ['framework' => $framework], $tenant);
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
                'tenant',
            ])
            ->findOrFail($submissionId);

        return $this->pdf->render('pdf.submission', [
            'submission' => $submission,
            'responsesByQuestion' => $submission->responses->keyBy('compliance_question_id'),
        ], $submission->tenant, 'a4', 'landscape');
    }

    public function dpiaPdf(int $dpiaId): string
    {
        $dpia = Dpia::query()
            ->with(['tenant', 'owner:id,name', 'reviewer:id,name', 'risks', 'attachments'])
            ->findOrFail($dpiaId);

        return $this->pdf->render('pdf.dpia', [
            'dpia' => $dpia,
            'sections' => config('dpia.sections'),
            'screeningQuestions' => config('dpia.screening'),
            'forms' => app(DpiaFormService::class),
        ], $dpia->tenant, 'letter');
    }
}
