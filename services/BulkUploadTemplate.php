<?php
namespace App\Services;

// Builds a blank faculty loading form (.xlsx) in the same layout as the
// Abanilla file the bulk upload was built for: the same header, instructor
// and effectivity cells, the TIME + MON-SAT grid with the 30-minute slots
// already filled in, and the summary table below it. The admin only has to
// fill in the instructor, the effectivity date, the class cells
// ("SUBJECT - ROOM") and the summary rows, then upload the file as-is.
// Built by hand with ZipFile (no spreadsheet library): inline strings,
// one sheet, minimal styles.
class BulkUploadTemplate
{
    private const SHEET = 'ALL';

    // Column widths: the day columns come in pairs (value column + spacer).
    private const WIDTHS = [
        1 => 11, 2 => 3, 3 => 11, 4 => 20, 5 => 4, 6 => 20, 7 => 4,
        8 => 20, 9 => 4, 10 => 20, 11 => 4, 12 => 20, 13 => 4, 14 => 20, 15 => 9,
    ];

    private const MERGES = [
        'A1:N1', 'A2:N2', 'A3:N3', 'A5:N5',
        'A7:C7', 'D7:F7', 'L7:N7',
        'A8:C8', 'D8:F8', 'L8:N8',
        'A9:C9', 'D9:F9', 'L9:N9',
        'A11:C11', 'A40:C40',
    ];

    public static function build(): string
    {
        return self::zip(self::rows());
    }

    // A filled-in sample faculty loading form (round 42): the same layout,
    // but with an instructor, an effectivity date, class blocks in the
    // grid and the summary rows already filled in, so it can be uploaded
    // as-is to try the bulk upload. $classes is a list of
    // ['days' => [1, 4], 'start' => '08:00', 'end' => '10:30',
    //  'text' => 'SYS ANALYSIS - Room 101']; $summary is a list of
    // ['code' => 'ITE6211', 'section' => 'IT21C1',
    //  'description' => 'SYSTEMS ANALYSIS AND DESIGN'] in summary order.
    public static function buildSample(string $instructor, string $effectivity, array $classes, array $summary): string
    {
        $rows = self::rows();
        $rows[7][4] = [$instructor, 0];
        $rows[9][4] = [$effectivity, 0];
        // Day columns in the grid: MON D, TUE F, WED H, THU J, FRI L, SAT N.
        $dayCols = [1 => 4, 2 => 6, 3 => 8, 4 => 10, 5 => 12, 6 => 14];
        foreach ($classes as $class) {
            [$sh, $sm] = array_map('intval', explode(':', $class['start']));
            [$eh, $em] = array_map('intval', explode(':', $class['end']));
            $startRow = 12 + (int) ((($sh * 60 + $sm) - 7 * 60) / 30);
            $endRow = 12 + (int) ((($eh * 60 + $em) - 7 * 60) / 30);
            foreach ($class['days'] as $day) {
                $col = $dayCols[$day] ?? null;
                if ($col === null) {
                    continue;
                }
                for ($r = $startRow; $r < $endRow; $r++) {
                    $rows[$r][$col] = [$class['text'], 0];
                }
            }
        }
        foreach ($summary as $i => $row) {
            $r = 51 + $i;
            $rows[$r][6] = [$row['code'], 0];
            $rows[$r][8] = [$row['section'], 0];
            $rows[$r][10] = [$row['description'], 0];
        }
        ksort($rows);
        return self::zip($rows);
    }

    private static function zip(array $rows): string
    {
        // ZipFile uses ZipArchive when the extension is present and a
        // pure-PHP writer otherwise (some XAMPP builds have no php_zip).
        $tmp = tempnam(sys_get_temp_dir(), 'rst-template');
        if ($tmp === false) {
            throw new \RuntimeException('Could not create the template file.');
        }
        $ok = \App\Core\ZipFile::write($tmp, [
            '[Content_Types].xml' => self::contentTypes(),
            '_rels/.rels' => self::rootRels(),
            'xl/workbook.xml' => self::workbook(),
            'xl/_rels/workbook.xml.rels' => self::workbookRels(),
            'xl/worksheets/sheet1.xml' => self::sheet($rows),
            'xl/styles.xml' => self::styles(),
        ]);
        if (!$ok) {
            throw new \RuntimeException('Could not create the template file.');
        }
        $bytes = file_get_contents($tmp);
        unlink($tmp);
        if ($bytes === false) {
            throw new \RuntimeException('Could not read the template file.');
        }
        return $bytes;
    }

    // 30-minute slots, 07:00am-09:00pm, in the file's own format
    // ("07:00am", "12:00nn", "01:00pm").
    private static function slotLabel(int $mins): string
    {
        $h = intdiv($mins, 60);
        $m = $mins % 60;
        if ($h === 12 && $m === 0) {
            return '12:00nn';
        }
        $suffix = $h < 12 ? 'am' : 'pm';
        $h12 = $h % 12;
        if ($h12 === 0) {
            $h12 = 12;
        }
        return sprintf('%02d:%02d%s', $h12, $m, $suffix);
    }

    // [row => [col => [value, style]]] style 0 = normal, 1 = bold.
    private static function rows(): array
    {
        $rows = [
            1 => [1 => ['ACLC College of Mandaue', 1]],
            2 => [1 => ['Northpoint Business Center', 1]],
            3 => [1 => ['MC Briones St. Hiway, Mandaue City', 1]],
            5 => [1 => ['Faculty Loading Form', 1]],
            7 => [1 => ['INSTRUCTOR', 1], 10 => ['Revision .', 1], 12 => ['V1', 0]],
            8 => [1 => ['Position/Rank', 1], 10 => ['Status', 1], 12 => ['Full Time', 0]],
            9 => [1 => ['Effectivity Date', 1], 10 => ['Department', 1], 12 => ['Computer Education Dept.', 0]],
            11 => [1 => ['TIME', 1], 4 => ['MON', 1], 6 => ['TUE', 1], 8 => ['WED', 1], 10 => ['THU', 1], 12 => ['FRI', 1], 14 => ['SAT', 1]],
            40 => [1 => ['Total No. of Hrs.', 1]],
            49 => [1 => ['Approved by:', 1], 6 => ['Summary', 1]],
            50 => [6 => ['Subject Code', 1], 8 => ['Section/Class Number', 1], 10 => ['Subject Description', 1], 12 => ['Expected No of Students', 1], 14 => ['Current No of Enrolled Student', 1]],
        ];
        for ($mins = 7 * 60; $mins <= 20 * 60 + 30; $mins += 30) {
            $r = 12 + (int) (($mins - 7 * 60) / 30);
            $rows[$r] = [1 => [self::slotLabel($mins), 0], 2 => ['-', 0], 3 => [self::slotLabel($mins + 30), 0]];
        }
        for ($i = 1; $i <= 7; $i++) {
            $rows[50 + $i][4] = [$i, 0];
        }
        ksort($rows);
        return $rows;
    }

    private static function colLetter(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m) . $s;
            $n = (int) (($n - 1) / 26);
        }
        return $s;
    }

    private static function cellXml(int $row, int $col, mixed $value, int $style): string
    {
        $ref = self::colLetter($col) . $row;
        $s = $style !== 0 ? ' s="' . $style . '"' : '';
        if (is_int($value) || is_float($value)) {
            return '<c r="' . $ref . '"' . $s . '><v>' . $value . '</v></c>';
        }
        $text = htmlspecialchars((string) $value, ENT_XML1, 'UTF-8');
        return '<c r="' . $ref . '"' . $s . ' t="inlineStr"><is><t xml:space="preserve">' . $text . '</t></is></c>';
    }

    private static function sheet(array $rows): string
    {
        $cols = '';
        foreach (self::WIDTHS as $n => $w) {
            $cols .= '<col min="' . $n . '" max="' . $n . '" width="' . $w . '" customWidth="1"/>';
        }
        $data = '';
        foreach ($rows as $r => $cells) {
            $data .= '<row r="' . $r . '">';
            foreach ($cells as $c => [$value, $style]) {
                $data .= self::cellXml($r, $c, $value, $style);
            }
            $data .= '</row>';
        }
        $merges = '';
        foreach (self::MERGES as $ref) {
            $merges .= '<mergeCell ref="' . $ref . '"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<cols>' . $cols . '</cols>'
            . '<sheetData>' . $data . '</sheetData>'
            . '<mergeCells count="' . count(self::MERGES) . '">' . $merges . '</mergeCells>'
            . '</worksheet>';
    }

    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="2">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '</fills>'
            . '<borders count="1">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private static function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::SHEET . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private static function workbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }
}
