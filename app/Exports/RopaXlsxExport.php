<?php

namespace App\Exports;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Record of Processing Activities laid out like the standard RoPA template. */
class RopaXlsxExport
{
    public function __construct(private array $headings, private array $rows, private string $company = '', private string $sheetName = 'Record of Processing Activities')
    {
    }

    public function download(string $filename): StreamedResponse
    {
        return response()->streamDownload(function () {
            $options = new Options;
            $options->setColumnWidthForRange(28, 1, 2);
            $options->setColumnWidthForRange(45, 3, 3);
            $options->setColumnWidthForRange(30, 4, count($this->headings));

            $writer = new Writer($options);
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setName(substr($this->sheetName, 0, 31));

            $head = (new Style)->setFontBold()->setBackgroundColor('FFFCF1')->setShouldWrapText(true)
                ->setCellVerticalAlignment(CellVerticalAlignment::TOP);
            $body = (new Style)->setShouldWrapText(true)->setCellVerticalAlignment(CellVerticalAlignment::TOP);

            $label = (new Style)->setFontBold()->setFontSize(12);
            $writer->addRow(new Row([Cell::fromValue('Organisation'), Cell::fromValue($this->company)], $label));
            $writer->addRow(new Row([Cell::fromValue('Export date'), Cell::fromValue(now()->format('j F Y'))], $label));
            $writer->addRow(new Row([]));
            $writer->addRow(new Row(array_map(fn ($h) => Cell::fromValue($h), $this->headings), $head));
            foreach ($this->rows as $row) {
                $writer->addRow(new Row(array_map(fn ($v) => Cell::fromValue($v), array_values($row)), $body));
            }

            $writer->close();
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
