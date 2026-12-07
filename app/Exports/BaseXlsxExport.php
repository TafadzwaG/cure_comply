<?php

namespace App\Exports;

use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

abstract class BaseXlsxExport
{
    public function __construct(protected array $dataset)
    {
    }

    abstract public function headings(): array;

    abstract public function rows(): array;

    /**
     * Stream the sheet in the current workspace's branding. With a title, a title block
     * sits above the table; without one the header stays on row 1 (import templates).
     */
    public function download(string $filename, ?string $title = null): StreamedResponse
    {
        return response()->streamDownload(function () use ($title) {
            $writer = new Writer(XlsxBranding::options(count($this->headings())));
            $writer->openToFile('php://output');
            XlsxBranding::writeTable($writer, $this->headings(), $this->rows(), current_tenant(), $title);
            $writer->close();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
