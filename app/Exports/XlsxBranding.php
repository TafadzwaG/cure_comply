<?php

namespace App\Exports;

use App\Models\Tenant;
use App\Support\TenantBranding;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Workspace branding for spreadsheet exports: a title block in the brand color and
 * a header row filled with it. OpenSpout cannot embed the logo image, and its freeze
 * panes write a sheetView attribute Excel rejects, so neither is used.
 */
class XlsxBranding
{
    public static function options(int $columns, float $width = 24): Options
    {
        $options = new Options;

        if ($columns > 0) {
            $options->setColumnWidthForRange($width, 1, $columns);
        }

        return $options;
    }

    /** @return array{title: Style, meta: Style, header: Style, body: Style} */
    public static function styles(?Tenant $tenant): array
    {
        $brand = TenantBranding::payload($tenant);
        $primary = ltrim($brand['primary_color'], '#');

        return [
            'title' => (new Style)->setFontBold()->setFontSize(15)->setFontColor($primary),
            'meta' => (new Style)->setFontSize(10)->setFontColor('64748B'),
            'header' => (new Style)->setFontBold()->setFontColor(ltrim($brand['primary_foreground'], '#'))
                ->setBackgroundColor($primary)->setShouldWrapText(true)
                ->setCellVerticalAlignment(CellVerticalAlignment::CENTER),
            'body' => (new Style)->setShouldWrapText(true)->setCellVerticalAlignment(CellVerticalAlignment::TOP),
        ];
    }

    /**
     * Write an optional title block, then the header row and the data rows.
     *
     * @param  iterable<array<int|string, mixed>>  $rows
     * @param  array<string, string>  $meta  Label => value lines under the title.
     */
    public static function writeTable(Writer $writer, array $headings, iterable $rows, ?Tenant $tenant, ?string $title = null, array $meta = []): void
    {
        $styles = self::styles($tenant);

        if (filled($title)) {
            $brand = TenantBranding::payload($tenant);
            $writer->addRow(new Row([Cell::fromValue($title)], $styles['title']));

            $meta = ['Organisation' => $brand['organisation_name'], 'Generated' => now()->format('j F Y, H:i')] + $meta;
            foreach ($meta as $label => $value) {
                $writer->addRow(new Row([Cell::fromValue($label), Cell::fromValue((string) $value)], $styles['meta']));
            }

            $writer->addRow(new Row([]));
        }

        $writer->addRow(new Row(array_map(fn ($heading) => Cell::fromValue($heading), $headings), $styles['header']));

        foreach ($rows as $row) {
            $writer->addRow(new Row(array_map(fn ($value) => Cell::fromValue(self::cellValue($value)), array_values((array) $row)), $styles['body']));
        }
    }

    protected static function cellValue(mixed $value): mixed
    {
        if (is_array($value)) {
            return implode(', ', array_map(fn ($item) => is_scalar($item) ? (string) $item : json_encode($item), $value));
        }

        return $value instanceof \Stringable ? (string) $value : $value;
    }
}
