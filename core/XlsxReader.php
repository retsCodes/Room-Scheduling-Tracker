<?php
declare(strict_types=1);

namespace App\Core;

// Minimal .xlsx reader with no dependencies: an .xlsx file is a zip of XML
// parts. Reads every sheet into a grid of cell values (1-based rows and
// columns). Shared strings, inline strings, booleans and numbers are
// resolved; cells whose style says date/time come back as 'YYYY-MM-DD',
// 'HH:MM' or 'YYYY-MM-DD HH:MM' strings. Anything else comes back as its
// raw string or number. Merged cells are NOT expanded — only the top-left
// cell of a merge carries the value, which is how Excel stores it.
//
// Returns a list of sheets in workbook order:
//   [['name' => 'ALL', 'cells' => [13 => [4 => 'COMP FUND - SLAB2']], 'maxRow' => 61, 'maxCol' => 23], ...]
final class XlsxReader
{
    private const MAX_ROWS = 1000;
    private const MAX_COLS = 100;

    public static function readAll(string $path): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Could not open the Excel file.');
        }
        try {
            $sheets = self::sheetList($zip);
            $shared = self::sharedStrings($zip);
            $styles = self::styleFormats($zip);
            $out = [];
            foreach ($sheets as $sheet) {
                $xml = $zip->getFromName($sheet['target']);
                if ($xml === false) {
                    continue;
                }
                $out[] = self::readSheet($xml, $shared, $styles, $sheet['name']);
            }
            return $out;
        } finally {
            $zip->close();
        }
    }

    private static function xml(string $raw): \SimpleXMLElement
    {
        $xml = simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT);
        if ($xml === false) {
            throw new \RuntimeException('Could not read part of the Excel file.');
        }
        return $xml;
    }

    private static function local(\SimpleXMLElement $xml, string $name): array
    {
        return $xml->xpath('//*[local-name()="' . $name . '"]') ?: [];
    }

    private static function sheetList(\ZipArchive $zip): array
    {
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb === false) {
            throw new \RuntimeException('Not a valid Excel file (no workbook).');
        }
        $relMap = [];
        if ($rels !== false) {
            foreach (self::local(self::xml($rels), 'Relationship') as $rel) {
                $relMap[(string) $rel['Id']] = 'xl/' . ltrim((string) $rel['Target'], '/');
            }
        }
        $sheets = [];
        foreach (self::local(self::xml($wb), 'sheet') as $sheet) {
            $rid = (string) ($sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? '');
            $target = $relMap[$rid] ?? null;
            if ($target !== null) {
                $sheets[] = ['name' => (string) $sheet['name'], 'target' => $target];
            }
        }
        if (!$sheets) {
            throw new \RuntimeException('No sheets found in the Excel file.');
        }
        return $sheets;
    }

    private static function sharedStrings(\ZipArchive $zip): array
    {
        $raw = $zip->getFromName('xl/sharedStrings.xml');
        if ($raw === false) {
            return [];
        }
        $out = [];
        foreach (self::local(self::xml($raw), 'si') as $si) {
            $text = '';
            foreach ($si->xpath('.//*[local-name()="t"]') as $t) {
                $text .= (string) $t;
            }
            $out[] = $text;
        }
        return $out;
    }

    // style index => numFmtId, from styles.xml.
    private static function styleFormats(\ZipArchive $zip): array
    {
        $raw = $zip->getFromName('xl/styles.xml');
        if ($raw === false) {
            return [];
        }
        $xml = self::xml($raw);
        $custom = [];
        foreach (self::local($xml, 'numFmt') as $fmt) {
            $custom[(int) $fmt['numFmtId']] = (string) $fmt['formatCode'];
        }
        // Only the <cellXfs> list counts: <cellStyleXfs> holds the same
        // tag name but different indexes, and mixing the two shifts every
        // style lookup (D9's date style would be read as General).
        $out = [];
        foreach ($xml->xpath('//*[local-name()="cellXfs"]/*[local-name()="xf"]') ?: [] as $xf) {
            $out[] = (int) ($xf['numFmtId'] ?? 0);
        }
        return ['xfs' => $out, 'custom' => $custom];
    }

    private static function isDateFormat(int $numFmtId, array $custom): bool
    {
        // Built-in Excel date/time formats.
        if (in_array($numFmtId, [14, 15, 16, 17, 18, 19, 20, 21, 22, 27, 28, 29, 30, 31, 32, 33, 34, 35, 36, 45, 46, 47, 50], true)) {
            return true;
        }
        $code = $custom[$numFmtId] ?? '';
        if ($code === '' || strcasecmp($code, 'General') === 0) {
            return false;
        }
        // Strip quoted text and [..] sections, then look for date/time tokens.
        $code = preg_replace('/"[^"]*"/', '', $code) ?? '';
        $code = preg_replace('/\[[^\]]*\]/', '', $code) ?? '';
        $code = strtolower($code);
        return str_contains($code, 'yy') || str_contains($code, 'dd')
            || str_contains($code, 'mm') || str_contains($code, 'hh')
            || str_contains($code, ':');
    }

    private static function excelSerialToString(float $value, int $numFmtId, array $custom): string
    {
        $days = (int) floor($value);
        $frac = $value - $days;
        $date = null;
        if ($days > 0) {
            // Excel day 1 is 1900-01-01 (the 1900 leap-year bug is already
            // baked into the 1899-12-30 epoch).
            $date = (new \DateTimeImmutable('1899-12-30'))->modify('+' . $days . ' days')->format('Y-m-d');
        }
        $time = null;
        if ($frac > 0.00001) {
            $secs = (int) round($frac * 86400);
            $time = sprintf('%02d:%02d', (int) ($secs / 3600), (int) (($secs % 3600) / 60));
        }
        $isTimeOnly = in_array($numFmtId, [18, 19, 20, 21, 45, 46], true)
            || ($days <= 0 && $time !== null);
        if ($isTimeOnly) {
            return $time ?? '00:00';
        }
        if ($date !== null && $time !== null) {
            return $date . ' ' . $time;
        }
        return $date ?? ($time ?? '00:00');
    }

    private static function readSheet(string $raw, array $shared, array $styles, string $name): array
    {
        $xml = self::xml($raw);
        $cells = [];
        $maxRow = 0;
        $maxCol = 0;
        foreach (self::local($xml, 'row') as $row) {
            $rowNum = (int) ($row['r'] ?? 0);
            if ($rowNum < 1 || $rowNum > self::MAX_ROWS) {
                continue;
            }
            foreach ($row->xpath('./*[local-name()="c"]') as $c) {
                $ref = (string) ($c['r'] ?? '');
                if (!preg_match('/^([A-Z]+)(\d+)$/', $ref, $m)) {
                    continue;
                }
                $col = self::colToIndex($m[1]);
                $rowNum = (int) $m[2];
                if ($col < 1 || $col > self::MAX_COLS || $rowNum > self::MAX_ROWS) {
                    continue;
                }
                $value = self::cellValue($c, $shared, $styles);
                if ($value === null || $value === '') {
                    continue;
                }
                $cells[$rowNum][$col] = $value;
                $maxRow = max($maxRow, $rowNum);
                $maxCol = max($maxCol, $col);
            }
        }
        // Expand merged cells: only the top-left cell of a merge carries
        // the value in the file, but a class spanning several rows is one
        // block, so every cell in the range gets the value.
        foreach (self::local($xml, 'mergeCell') as $merge) {
            $ref = (string) ($merge['ref'] ?? '');
            if (!preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/', $ref, $m)) {
                continue;
            }
            $c1 = self::colToIndex($m[1]);
            $r1 = (int) $m[2];
            $c2 = self::colToIndex($m[3]);
            $r2 = (int) $m[4];
            $value = $cells[$r1][$c1] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            for ($rr = $r1; $rr <= $r2 && $rr <= self::MAX_ROWS; $rr++) {
                for ($cc = $c1; $cc <= $c2 && $cc <= self::MAX_COLS; $cc++) {
                    if (!isset($cells[$rr][$cc])) {
                        $cells[$rr][$cc] = $value;
                    }
                }
            }
            $maxRow = max($maxRow, min($r2, self::MAX_ROWS));
            $maxCol = max($maxCol, min($c2, self::MAX_COLS));
        }
        return ['name' => $name, 'cells' => $cells, 'maxRow' => $maxRow, 'maxCol' => $maxCol];
    }

    private static function cellValue(\SimpleXMLElement $c, array $shared, array $styles): mixed
    {
        $type = (string) ($c['t'] ?? '');
        $styleIdx = (int) ($c['s'] ?? 0);
        $numFmtId = $styles['xfs'][$styleIdx] ?? 0;
        $v = $c->xpath('./*[local-name()="v"]');
        $raw = $v ? (string) $v[0] : '';
        if ($type === 's') {
            return $shared[(int) $raw] ?? '';
        }
        if ($type === 'inlineStr') {
            $text = '';
            foreach ($c->xpath('.//*[local-name()="t"]') as $t) {
                $text .= (string) $t;
            }
            return $text;
        }
        if ($type === 'str') {
            return $raw;
        }
        if ($type === 'b') {
            return $raw === '1';
        }
        if ($type === 'e' || $raw === '') {
            return null;
        }
        if (is_numeric($raw)) {
            $num = (float) $raw;
            if (self::isDateFormat($numFmtId, $styles['custom'] ?? [])) {
                return self::excelSerialToString($num, $numFmtId, $styles['custom'] ?? []);
            }
            return $num == (int) $num ? (int) $num : $num;
        }
        return $raw;
    }

    private static function colToIndex(string $letters): int
    {
        $n = 0;
        foreach (str_split($letters) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }
        return $n;
    }
}
