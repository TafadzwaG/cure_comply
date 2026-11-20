<?php

namespace App\Services;

use App\Models\Dp1Application;
use Barryvdh\DomPDF\Facade\Pdf;
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

class Dp1ExportService
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    public function export(Dp1Application $application, string $format): string
    {
        if ($application->template_version !== config('dp1.template_version')) {
            throw new RuntimeException('This application needs its original DP1 template version before export.');
        }

        return $format === 'pdf'
            ? Pdf::loadView('pdf.dp1', ['application' => $application, 'data' => $application->data, 'sections' => config('dp1.sections'), 'forms' => app(Dp1FormService::class)])->setPaper('a4')->output()
            : $this->docx($application);
    }

    private function docx(Dp1Application $application): string
    {
        $path = tempnam(sys_get_temp_dir(), 'dp1-');
        $zip = new ZipArchive;
        $opened = false;
        try {
            if (! copy(resource_path('templates/dp1.docx'), $path) || $zip->open($path) !== true) {
                throw new RuntimeException('Unable to open the DP1 template.');
            }
            $opened = true;
            $doc = new DOMDocument;
            $doc->loadXML($zip->getFromName('word/document.xml'), LIBXML_NONET);
            $xp = new DOMXPath($doc);
            $xp->registerNamespace('w', self::W);
            $tables = $xp->query('/w:document/w:body/w:tbl');
            $d = $application->data;
            $value = fn ($key) => (string) ($d[$key] ?? '');
            $cell = fn ($t, $r, $c) => $xp->query('./w:tr', $tables->item($t))->item($r)?->getElementsByTagNameNS(self::W, 'tc')->item($c);
            $put = function ($t, $r, $c, $text) use ($cell, $doc) {
                $this->setCell($doc, $cell($t, $r, $c), $text);
            };
            $put(0, 2, 0, 'Entity Name: '.$value('entity_name'));
            $put(0, 3, 0, "Registration Number (if applicable):\n".$value('registration_number'));
            $put(0, 3, 1, "License Number (if applicable):\n".$value('license_number'));
            $put(0, 3, 2, "Data Controller Category or Class Tier:\n".$value('tier'));
            $put(0, 5, 0, $this->choices(config('dp1.sections.0.fields.4.options'), [$value('entity_type')]).($value('entity_type') === 'Other' ? "\nOther: ".$value('entity_type_other') : ''));
            foreach ([6 => 'sector', 7 => 'address', 8 => 'phone', 9 => 'email', 10 => 'website', 12 => 'dpo_name', 13 => 'dpo_phone', 14 => 'dpo_email', 16 => 'representative_name', 17 => 'representative_phone'] as $row => $key) {
                $put(0, $row, 1, str_starts_with($key, 'representative_') && $value('outside_zimbabwe') === 'No' ? 'Not applicable' : $value($key));
            }
            foreach (['representative_address', 'representative_email', 'representative_website'] as $row => $key) {
                $put(1, $row, 1, $value('outside_zimbabwe') === 'No' ? 'Not applicable' : $value($key));
            }
            $this->replaceRows($doc, $xp, $tables->item(2), 2, array_map(fn ($row) => [$row['subjects'], $row['data'], $row['purpose'], $row['recipients'], $this->choices(config('dp1.sections.1.repeat.fields.4.options'), $row['grounds'])], $d['processing'] ?? []));
            $put(3, 1, 0, $this->applicability($value('sensitive_applicable')));
            $this->replaceRows($doc, $xp, $tables->item(3), 3, array_map(fn ($row) => [$row['category'], $row['purpose'], $this->choices(config('dp1.sections.2.repeat.fields.2.options'), $row['grounds'])], $value('sensitive_applicable') === 'Yes' ? ($d['sensitive'] ?? []) : []));
            $put(4, 1, 0, $this->applicability($value('processors_applicable')));
            $this->replaceRows($doc, $xp, $tables->item(4), 3, array_map(fn ($row) => [$row['name'], $this->choices(['Yes', 'No'], [$row['contract']])], $value('processors_applicable') === 'Yes' ? ($d['processors'] ?? []) : []));
            $put(5, 1, 0, $this->applicability($value('transfers_applicable')));
            $put(5, 2, 0, $value('transfers_applicable') === 'Yes' ? implode("\n", array_column($d['countries'] ?? [], 'name')) : '');
            $this->replaceRows($doc, $xp, $tables->item(6), 2, array_map(fn ($row) => [$row['risk'], $row['measure']], $d['safeguards'] ?? []));
            $incorporation = $value('incorporation_applicable') === 'Yes' && $application->attachments()->where('kind', 'incorporation')->exists();
            $put(7, 2, 1, $incorporation ? '[X] Attached' : ($value('incorporation_applicable') === 'No' ? 'Not applicable: '.$value('incorporation_reason') : '[ ] Not attached'));

            foreach ($xp->query('/w:document/w:body/w:p') as $paragraph) {
                $text = $paragraph->textContent;
                if (str_contains($text, 'Do you store personal data outside of Zimbabwe?')) {
                    $this->setParagraph($doc, $paragraph, 'Do you store personal data outside of Zimbabwe? '.$this->choices(['Yes', 'No'], [$value('overseas_storage')]));
                } elseif (trim($text) === 'Name:') {
                    $this->setParagraph($doc, $paragraph, 'Name: '.$value('signatory_name'));
                } elseif (str_contains($text, 'APPLICATION/ RENEWAL FORM')) {
                    $this->setParagraph($doc, $paragraph, 'APPLICATION / RENEWAL FORM (FIRST SCHEDULE) DP1 — '.($application->application_type === 'renewal' ? 'Renewal' : 'New application').(in_array($application->status, ['ready', 'submitted']) ? '' : ' — DRAFT FOR REVIEW'));
                }
            }
            // Template rows have large fixed minimum heights; allow long answers to flow.
            foreach (iterator_to_array($xp->query('//w:trHeight | //w:cantSplit | //w:lastRenderedPageBreak')) as $node) {
                $node->parentNode->removeChild($node);
            }
            $zip->addFromString('word/document.xml', $doc->saveXML());
            $zip->close();
            $opened = false;
            $result = file_get_contents($path);
            if ($result === false) {
                throw new RuntimeException('Unable to read the DP1 export.');
            }

            return $result;
        } finally {
            if ($opened) {
                $zip->close();
            }
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private function applicability(string $answer): string
    {
        return ($answer === 'Yes' ? '[X]' : '[ ]').' Applicable    '.($answer === 'No' ? '[X]' : '[ ]').' Not applicable';
    }

    private function choices(array $options, array $selected): string
    {
        return implode("\n", array_map(fn ($option) => (in_array($option, $selected, true) ? '[X] ' : '[ ] ').$option, $options));
    }

    private function setParagraph(DOMDocument $doc, DOMElement $paragraph, string $text): void
    {
        foreach (iterator_to_array($paragraph->childNodes) as $child) {
            if ($child->localName !== 'pPr') {
                $paragraph->removeChild($child);
            }
        }
        $run = $doc->createElementNS(self::W, 'w:r');
        $properties = $doc->createElementNS(self::W, 'w:rPr');
        $font = $doc->createElementNS(self::W, 'w:rFonts');
        $font->setAttributeNS(self::W, 'w:ascii', 'Times New Roman');
        $font->setAttributeNS(self::W, 'w:hAnsi', 'Times New Roman');
        $properties->appendChild($font);
        $size = $doc->createElementNS(self::W, 'w:sz');
        $size->setAttributeNS(self::W, 'w:val', '20');
        $properties->appendChild($size);
        $run->appendChild($properties);
        foreach (explode("\n", $text) as $index => $line) {
            if ($index > 0) {
                $run->appendChild($doc->createElementNS(self::W, 'w:br'));
            }
            $node = $doc->createElementNS(self::W, 'w:t');
            $node->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
            $node->appendChild($doc->createTextNode($line));
            $run->appendChild($node);
        }
        $paragraph->appendChild($run);
    }

    private function setCell(DOMDocument $doc, ?DOMElement $cell, string $text): void
    {
        if (! $cell) {
            throw new RuntimeException('DP1 template structure does not match its field mapping.');
        }
        foreach (iterator_to_array($cell->childNodes) as $child) {
            if ($child->localName !== 'tcPr') {
                $cell->removeChild($child);
            }
        }
        $paragraph = $doc->createElementNS(self::W, 'w:p');
        $this->setParagraph($doc, $paragraph, $text);
        $cell->appendChild($paragraph);
    }

    private function replaceRows(DOMDocument $doc, DOMXPath $xp, DOMElement $table, int $start, array $values): void
    {
        $rows = iterator_to_array($xp->query('./w:tr', $table));
        $template = $rows[$start]->cloneNode(true);
        foreach (array_slice($rows, $start) as $row) {
            $table->removeChild($row);
        }
        $values = $values ?: [array_fill(0, $xp->query('./w:tc', $template)->length, '')];
        foreach ($values as $rowValues) {
            $row = $template->cloneNode(true);
            foreach (iterator_to_array($xp->query('.//w:vMerge', $row)) as $merge) {
                $merge->parentNode->removeChild($merge);
            }
            foreach ($xp->query('./w:tc', $row) as $i => $cell) {
                $this->setCell($doc, $cell, (string) ($rowValues[$i] ?? ''));
            }
            $table->appendChild($row);
        }
    }
}
