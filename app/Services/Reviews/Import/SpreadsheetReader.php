<?php

namespace App\Services\Reviews\Import;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/** Reads the first sheet of a CSV or Excel (.xlsx) file, without running formulas or macros. */
class SpreadsheetReader
{
    public const MAX_ROWS = 5000;

    private const MAX_XML_BYTES = 40 * 1024 * 1024;

    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /** @return list<array<string, string>> rows keyed by their lower-case column heading */
    public function rows(string $path, string $extension): array
    {
        $grid = strtolower($extension) === 'xlsx' ? $this->xlsx($path) : $this->csv($path);
        $grid = array_values(array_filter($grid, fn (array $row) => trim(implode('', $row)) !== ''));

        if (count($grid) < 2) {
            throw new RuntimeException('The file needs a row of column names and at least one row below it.');
        }
        if (count($grid) - 1 > self::MAX_ROWS) {
            throw new RuntimeException('The file has more than '.number_format(self::MAX_ROWS).' rows. Split it into smaller files.');
        }

        $heads = array_map(fn (string $head) => trim(preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($head))), array_shift($grid));

        return array_map(function (array $row) use ($heads): array {
            $named = [];
            foreach ($heads as $index => $head) {
                if ($head !== '') {
                    $named[$head] ??= trim((string) ($row[$index] ?? ''));
                }
            }

            return $named;
        }, $grid);
    }

    /** @return list<array<int, string>> */
    private function csv(string $path): array
    {
        $text = (string) file_get_contents($path);
        if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-16');
        } elseif (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $text = preg_replace('/^\x{FEFF}/u', '', $text);

        $first = strtok($text, "\n") ?: '';
        $separator = collect([',', ';', "\t"])->sortByDesc(fn (string $candidate) => substr_count($first, $candidate))->first();

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, separator: $separator, escape: '')) !== false && count($rows) <= self::MAX_ROWS + 1) {
            $rows[] = array_map(strval(...), $row);
        }
        fclose($stream);

        return $rows;
    }

    /** @return list<array<int, string>> */
    private function xlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('That is not a readable .xlsx file. Save it again from Excel, or save it as CSV.');
        }

        try {
            $strings = [];
            if ($shared = $this->xml($zip, 'xl/sharedStrings.xml')) {
                foreach ($shared->children(self::NS)->si as $item) {
                    $strings[] = $this->text($item);
                }
            }
            $dates = $this->dateStyles($zip);
            $sheet = $this->xml($zip, $this->firstSheet($zip)) ?? throw new RuntimeException('The Excel file has no sheet that can be read.');

            $rows = [];
            foreach ($sheet->children(self::NS)->sheetData->children(self::NS)->row as $row) {
                $cells = [];
                foreach ($row->children(self::NS)->c as $cell) {
                    $index = $this->column((string) $cell->attributes()->r, count($cells));
                    $value = (string) $cell->children(self::NS)->v;
                    $type = (string) $cell->attributes()->t;
                    $cells[$index] = match (true) {
                        $type === 's' => $strings[(int) $value] ?? '',
                        $type === 'inlineStr' => $this->text($cell->children(self::NS)->is),
                        $type === '' && is_numeric($value) && isset($dates[(int) $cell->attributes()->s]) => gmdate('Y-m-d', (int) round(((float) $value - 25569) * 86400)),
                        default => $value,
                    };
                }
                $rows[] = $cells;
                if (count($rows) > self::MAX_ROWS + 1) {
                    break;
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    private function firstSheet(ZipArchive $zip): string
    {
        $sheets = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (preg_match('#^xl/worksheets/sheet(\d+)\.xml$#', (string) $zip->getNameIndex($i), $match)) {
                $sheets[(int) $match[1]] = $match[0];
            }
        }
        ksort($sheets);

        return reset($sheets) ?: '';
    }

    /** @return array<int, true> cell styles that show a number as a date */
    private function dateStyles(ZipArchive $zip): array
    {
        $styles = $this->xml($zip, 'xl/styles.xml');
        if (! $styles) {
            return [];
        }
        $custom = [];
        foreach ($styles->children(self::NS)->numFmts?->children(self::NS)->numFmt ?? [] as $format) {
            $code = preg_replace('/"[^"]*"|\[[^\]]*\]/', '', (string) $format->attributes()->formatCode);
            $custom[(int) $format->attributes()->numFmtId] = preg_match('/[dy]/i', $code) === 1;
        }
        $dates = [];
        $index = 0;
        foreach ($styles->children(self::NS)->cellXfs?->children(self::NS)->xf ?? [] as $style) {
            $id = (int) $style->attributes()->numFmtId;
            if (($id >= 14 && $id <= 17) || $id === 22 || ($custom[$id] ?? false)) {
                $dates[$index] = true;
            }
            $index++;
        }

        return $dates;
    }

    private function xml(ZipArchive $zip, string $name): ?SimpleXMLElement
    {
        $stat = $name === '' ? false : $zip->statName($name);
        if ($stat === false) {
            return null;
        }
        if ($stat['size'] > self::MAX_XML_BYTES) {
            throw new RuntimeException('The Excel file is too large. Split it into smaller files.');
        }
        $text = (string) $zip->getFromName($name);
        // Excel never writes a document type; one here means a crafted file.
        if (stripos($text, '<!DOCTYPE') !== false) {
            throw new RuntimeException('That is not a normal Excel file.');
        }
        $xml = simplexml_load_string($text, options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $xml === false ? null : $xml;
    }

    private function text(SimpleXMLElement $item): string
    {
        $parts = $item->children(self::NS);
        $text = (string) $parts->t;
        foreach ($parts->r as $run) {
            $text .= (string) $run->children(self::NS)->t;
        }

        return $text;
    }

    private function column(string $reference, int $fallback): int
    {
        if (! preg_match('/^[A-Z]{1,3}/', $reference, $match)) {
            return $fallback;
        }
        $index = 0;
        foreach (str_split($match[0]) as $letter) {
            $index = $index * 26 + ord($letter) - 64;
        }

        return $index - 1;
    }
}
