<?php
declare(strict_types=1);

namespace App\Services;

// Turns a faculty loading form (.xlsx) into candidate schedules.
//
// The form this was built for (ACLC Faculty Loading Form) is a weekly
// timetable grid: a TIME column (A = start, C = end, 30-minute rows), one
// column per day (MON..SAT), and cells like "COMP FUND - SLAB2" (subject -
// room). A class spanning several rows is merged vertically, but the merges
// are inconsistent, so blocks are rebuilt from the values instead: cells in
// the same day column with the same text, with at most one empty row
// between them, are one class. Below the grid, a summary table lists the
// subject code, section and description, which the short grid names are
// matched against. Credit hours and every other column are ignored — the
// system only needs instructor, subject, days, time and room.
//
// Anything that cannot be converted is not guessed at: it lands in
// 'skipped' with a reason, so the preview page can show it.
final class BulkScheduleParser
{
    private const DAY_NAMES = [
        'MON' => 1, 'MONDAY' => 1,
        'TUE' => 2, 'TUES' => 2, 'TUESDAY' => 2,
        'WED' => 3, 'WEDNESDAY' => 3,
        'THU' => 4, 'THUR' => 4, 'THURS' => 4, 'THURSDAY' => 4,
        'FRI' => 5, 'FRIDAY' => 5,
        'SAT' => 6, 'SATURDAY' => 6,
        'SUN' => 7, 'SUNDAY' => 7,
    ];
    private const DAY_LABELS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    private const FILLER_WORDS = ['AND', 'OF', 'TO', 'THE', 'FOR', 'IN', 'ITS'];

    // Active rooms: [['room_id' => int, 'room_name' => string], ...]
    public function __construct(private array $rooms) {}

    public function parse(array $sheets): array
    {
        foreach ($sheets as $sheet) {
            $result = $this->parseSheet($sheet);
            if ($result !== null) {
                return $result;
            }
        }
        return [
            'instructor' => null,
            'effectivity_date' => null,
            'rows' => [],
            'skipped' => [['source' => 'The file', 'reason' => 'No timetable (a TIME column with day columns) was found in any sheet.']],
        ];
    }

    // Returns null when this sheet has no timetable header.
    private function parseSheet(array $sheet): ?array
    {
        $cells = $sheet['cells'];
        $maxRow = $sheet['maxRow'];
        $header = $this->findHeader($cells, $maxRow);
        if ($header === null) {
            return null;
        }
        [$headerRow, $timeCol, $dayCols] = $header;

        $subjects = $this->findSummary($cells, $maxRow);
        $rows = [];
        $skipped = [];
        $blocks = [];
        foreach ($dayCols as $day => $col) {
            foreach ($this->dayBlocks($cells, $maxRow, $headerRow, $timeCol, $col) as $block) {
                $blocks[] = [$day, $block];
            }
        }
        $grouped = [];
        $groupedSkipped = [];
        foreach ($blocks as [$day, $block]) {
            $text = $block['text'];
            if (strtoupper(trim($text)) === 'CH') {
                continue; // Consultation hours, not a class.
            }
            $source = self::DAY_LABELS[$day] . ' ' . $block['start'] . '–' . $block['end'] . ' · ' . $text;
            $split = $this->splitSubjectRoom($text);
            if ($split === null) {
                $skipped[] = [
                    'kind' => 'no_room', 'title' => '', 'subject_code' => null,
                    'section' => null, 'section_note' => null,
                    'days' => [$day], 'days_label' => self::DAY_LABELS[$day],
                    'start_time' => $block['start'], 'end_time' => $block['end'],
                    'room_name' => '', 'source' => $source,
                    'reason' => 'No room in the cell (expected "SUBJECT - ROOM").',
                ];
                continue;
            }
            [$short, $roomName] = $split;
            // The subject is matched before the room check, so a skipped
            // row still knows its title and section and can be retried or
            // remapped later.
            $subject = $this->matchSubject($short, $subjects);
            // Times are checked before the room: a row with unreadable
            // times cannot be fixed by making the room.
            if ($block['start'] === null || $block['end'] === null || $block['end'] <= $block['start']) {
                $skipped[] = [
                    'kind' => 'bad_time',
                    'title' => $subject !== null
                        ? $subject['code'] . ' - ' . $subject['description']
                        : $short,
                    'subject_code' => $subject['code'] ?? null,
                    'section' => $this->pickSection($subject),
                    'section_note' => $this->sectionNote($subject),
                    'days' => [$day], 'days_label' => self::DAY_LABELS[$day],
                    'start_time' => $block['start'], 'end_time' => $block['end'],
                    'room_name' => $roomName, 'source' => $source,
                    'reason' => 'Could not read a valid start and end time.',
                ];
                continue;
            }
            $room = $this->matchRoom($roomName);
            if ($room === null) {
                // Grouped like a real row (same subject, room as written
                // and times, days unioned), so one would-be schedule is
                // one skipped row — and one room pick fixes all its days.
                $key = ($subject['code'] ?? self::norm($short)) . '|MISSING|' . self::normRoom($roomName) . '|' . ($block['start'] ?? '') . '|' . ($block['end'] ?? '');
                if (!isset($groupedSkipped[$key])) {
                    $groupedSkipped[$key] = [
                        'kind' => 'missing_room',
                        'title' => $subject !== null
                            ? $subject['code'] . ' - ' . $subject['description']
                            : $short,
                        'short' => $short,
                        'subject_code' => $subject['code'] ?? null,
                        'section' => $this->pickSection($subject),
                        'section_note' => $this->sectionNote($subject),
                        'days' => [],
                        'start_time' => $block['start'],
                        'end_time' => $block['end'],
                        'room_name' => $roomName,
                        'reason' => "Room '{$roomName}' does not exist in the system — import its floor map or create the room first.",
                    ];
                }
                $groupedSkipped[$key]['days'][] = $day;
                continue;
            }
            $key = ($subject['code'] ?? self::norm($short)) . '|' . $room['room_id'] . '|' . $block['start'] . '|' . $block['end'];
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'title' => $subject !== null
                        ? $subject['code'] . ' - ' . $subject['description']
                        : $short,
                    'subject_code' => $subject['code'] ?? null,
                    'section' => $this->pickSection($subject),
                    'section_note' => $this->sectionNote($subject),
                    'days' => [],
                    'start_time' => $block['start'],
                    'end_time' => $block['end'],
                    'room_id' => (int) $room['room_id'],
                    'room_name' => $room['room_name'],
                ];
            }
            $grouped[$key]['days'][] = $day;
        }
        foreach ($grouped as $row) {
            $row['days'] = array_values(array_unique($row['days']));
            sort($row['days']);
            $row['days_label'] = implode(', ', array_map(fn ($d) => self::DAY_LABELS[$d], $row['days']));
            $rows[] = $row;
        }
        usort($rows, fn ($a, $b) => [$a['days'][0] ?? 8, $a['start_time']] <=> [$b['days'][0] ?? 8, $b['start_time']]);
        foreach ($groupedSkipped as $entry) {
            $entry['days'] = array_values(array_unique($entry['days']));
            sort($entry['days']);
            $entry['days_label'] = implode(', ', array_map(fn ($d) => self::DAY_LABELS[$d], $entry['days']));
            $entry['source'] = $entry['days_label'] . ' ' . $entry['start_time'] . '–' . $entry['end_time'] . ' · ' . $entry['short'] . ' - ' . $entry['room_name'];
            unset($entry['short']);
            $skipped[] = $entry;
        }
        usort($skipped, fn ($a, $b) => [$a['days'][0] ?? 8, $a['start_time'] ?? '99:99'] <=> [$b['days'][0] ?? 8, $b['start_time'] ?? '99:99']);
        $this->assignSections($rows, $skipped, $subjects);

        return [
            'instructor' => $this->findInstructor($cells),
            'effectivity_date' => $this->findEffectivityDate($cells),
            'rows' => $rows,
            'skipped' => $skipped,
        ];
    }

    // The header row: a TIME cell and at least two day-name cells.
    private function findHeader(array $cells, int $maxRow): ?array
    {
        for ($r = 1; $r <= min(30, $maxRow); $r++) {
            $row = $cells[$r] ?? [];
            $timeCol = null;
            $dayCols = [];
            foreach ($row as $c => $v) {
                $norm = rtrim(self::norm((string) $v), '.');
                if ($norm === 'TIME' && $timeCol === null) {
                    $timeCol = $c;
                } elseif (isset(self::DAY_NAMES[$norm]) && !isset($dayCols[self::DAY_NAMES[$norm]])) {
                    $dayCols[self::DAY_NAMES[$norm]] = $c;
                }
            }
            if ($timeCol !== null && count($dayCols) >= 2) {
                ksort($dayCols);
                return [$r, $timeCol, $dayCols];
            }
        }
        return null;
    }

    private function findInstructor(array $cells): ?string
    {
        $v = $cells[7][4] ?? null; // D7, the form's instructor cell.
        if (is_string($v) && trim($v) !== '') {
            return trim($v);
        }
        return $this->labelValue($cells, 'INSTRUCTOR');
    }

    private function findEffectivityDate(array $cells): ?string
    {
        $v = $cells[9][4] ?? null; // D9, the form's effectivity date.
        $d = self::parseDate($v);
        if ($d !== null) {
            return $d;
        }
        return self::parseDate($this->labelValue($cells, 'EFFECTIVITY DATE'));
    }

    // Find a label cell, return the first non-empty cell to its right.
    private function labelValue(array $cells, string $label): ?string
    {
        foreach ($cells as $row) {
            foreach ($row as $c => $v) {
                if (self::norm((string) $v) === $label) {
                    for ($cc = $c + 1; $cc <= $c + 6; $cc++) {
                        $next = $row[$cc] ?? null;
                        // Skip the label itself: merged labels expand into
                        // the cells beside them, so a blank value cell can
                        // read back as the label text.
                        if (is_string($next) && self::norm($next) === $label) {
                            continue;
                        }
                        if (is_string($next) && trim($next) !== '') {
                            return trim($next);
                        }
                        if ($next !== null && $next !== '') {
                            return (string) $next;
                        }
                    }
                }
            }
        }
        return null;
    }

    // The summary table: a row with 'Subject Code' and 'Section' headers.
    // Returns description-keyed subjects: ['code', 'description', 'sections'].
    private function findSummary(array $cells, int $maxRow): array
    {
        $subjects = [];
        for ($r = 1; $r <= $maxRow; $r++) {
            $row = $cells[$r] ?? [];
            $codeCol = $sectionCol = $descCol = null;
            foreach ($row as $c => $v) {
                $norm = self::norm((string) $v);
                if (str_contains($norm, 'SUBJECT CODE')) {
                    $codeCol = $c;
                } elseif (str_contains($norm, 'SECTION') || str_contains($norm, 'CLASS NUMBER')) {
                    $sectionCol = $c;
                } elseif (str_contains($norm, 'DESCRIPTION')) {
                    $descCol = $c;
                }
            }
            if ($codeCol === null || $sectionCol === null || $descCol === null) {
                continue;
            }
            $emptyStreak = 0;
            for ($rr = $r + 1; $rr <= $maxRow; $rr++) {
                $code = trim((string) ($cells[$rr][$codeCol] ?? ''));
                if ($code === '') {
                    if (++$emptyStreak >= 3) {
                        break;
                    }
                    continue;
                }
                $emptyStreak = 0;
                $desc = trim(preg_replace('/\s+/', ' ', (string) ($cells[$rr][$descCol] ?? '')) ?? '');
                $section = trim((string) ($cells[$rr][$sectionCol] ?? ''));
                if ($desc === '') {
                    continue;
                }
                $key = self::norm($desc);
                if (!isset($subjects[$key])) {
                    $subjects[$key] = ['code' => $code, 'description' => $desc, 'sections' => []];
                }
                if ($section !== '' && !in_array($section, $subjects[$key]['sections'], true)) {
                    $subjects[$key]['sections'][] = $section;
                }
            }
            break;
        }
        return $subjects;
    }

    // Contiguous same-text cells in one day column, bridging at most one
    // empty row (the form's merges are inconsistent, so the values, not the
    // merge metadata, define a class block). The scan stops at the first
    // row whose TIME cell holds a label instead of a time (the totals and
    // summary below the grid must not be read as classes).
    private function dayBlocks(array $cells, int $maxRow, int $headerRow, int $timeCol, int $col): array
    {
        $entries = [];
        for ($r = $headerRow + 1; $r <= $maxRow; $r++) {
            $t = $cells[$r][$timeCol] ?? null;
            if (is_string($t) && trim($t) !== '' && self::parseTime($t) === null) {
                break;
            }
            $v = $cells[$r][$col] ?? null;
            if (is_string($v) && trim($v) !== '') {
                $entries[] = ['row' => $r, 'text' => trim($v)];
            }
        }
        $blocks = [];
        $cur = null;
        foreach ($entries as $e) {
            if ($cur !== null && $e['text'] === $cur['text'] && $e['row'] - $cur['lastRow'] <= 2) {
                $cur['lastRow'] = $e['row'];
                continue;
            }
            if ($cur !== null) {
                $blocks[] = $cur;
            }
            $cur = ['text' => $e['text'], 'firstRow' => $e['row'], 'lastRow' => $e['row']];
        }
        if ($cur !== null) {
            $blocks[] = $cur;
        }
        $out = [];
        foreach ($blocks as $b) {
            $out[] = [
                'text' => $b['text'],
                'start' => $this->rowTime($cells, $b['firstRow'], $timeCol, 'start'),
                'end' => $this->rowTime($cells, $b['lastRow'], $timeCol, 'end'),
            ];
        }
        return $out;
    }

    // A row's time: start in the TIME column, end two columns right (the
    // form's layout is start, '-', end); fall back to one column right
    // when the +2 cell is not a time.
    private function rowTime(array $cells, int $row, int $timeCol, string $which): ?string
    {
        $rowCells = $cells[$row] ?? [];
        if ($which === 'start') {
            return self::parseTime($rowCells[$timeCol] ?? null);
        }
        return self::parseTime($rowCells[$timeCol + 2] ?? null)
            ?? self::parseTime($rowCells[$timeCol + 1] ?? null);
    }

    // "COMP FUND - SLAB2" -> ["COMP FUND", "SLAB2"]. The room is found by
    // suffix first (handles "COMP FUND SLAB2" with no dash, and "SLAB 3"
    // written as "SLAB3"), then by the last " - ". Returns null when no
    // room can be separated out.
    private function splitSubjectRoom(string $text): ?array
    {
        // Longest room name first, so "SLAB 3" wins over a shorter suffix.
        $rooms = $this->rooms;
        usort($rooms, fn ($a, $b) => strlen(self::normRoom($b['room_name'])) <=> strlen(self::normRoom($a['room_name'])));
        // Pass 1: the room's name as written ("Room 301"); pass 2: the same
        // name with a leading "Room" stripped ("301"), which is how loading
        // forms write it.
        foreach ([false, true] as $stripped) {
            foreach ($rooms as $room) {
                $full = self::normRoom($room['room_name']);
                $name = $stripped ? self::canonicalRoom($room['room_name']) : $full;
                if ($name === '' || ($stripped && $name === $full)) {
                    continue;
                }
                $hit = $this->tryRoomSuffix($text, $room['room_name'], $name);
                if ($hit !== null) {
                    return $hit;
                }
            }
        }
        // Try each " - " split from the right: the tail is the room, and a
        // subject may itself contain dashes ("COMP FUND - SLABE - 3" ->
        // room "SLABE - 3"). The first split (from the right) whose tail
        // names a room wins.
        $dashPositions = [];
        $off = 0;
        while (($p = strpos($text, ' - ', $off)) !== false) {
            $dashPositions[] = $p;
            $off = $p + 3;
        }
        foreach (array_reverse($dashPositions) as $pos) {
            $short = trim(substr($text, 0, $pos));
            $room = trim(substr($text, $pos + 3));
            if ($short !== '' && $room !== '' && $this->matchRoom($room) !== null) {
                return [$short, $room];
            }
        }
        // No split named a room: fall back to the last one, so the error
        // message still names the room as written.
        if (!empty($dashPositions)) {
            $pos = end($dashPositions);
            $short = trim(substr($text, 0, $pos));
            $room = trim(substr($text, $pos + 3));
            if ($short !== '' && $room !== '') {
                return [$short, $room];
            }
        }
        // Last resort: the tail after the last space is probably the room
        // ("COMP FUND SLAB2" -> room "SLAB2"; "LD & DCC SLAB 3" -> room
        // "SLAB 3" when the tail is a bare number). This only matters for
        // the error message when the room does not exist yet.
        $words = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) >= 2) {
            $tail = end($words);
            if (preg_match('/[A-Za-z]/', $tail)) {
                return [implode(' ', array_slice($words, 0, -1)), $tail];
            }
            if (count($words) >= 3) {
                $tail2 = $words[count($words) - 2] . ' ' . $tail;
                if (preg_match('/[A-Za-z]/', $tail2)) {
                    return [implode(' ', array_slice($words, 0, -2)), $tail2];
                }
            }
        }
        return null;
    }

    // Try one room name as a suffix of the cell text. The name as a
    // pattern: spaces in the name are optional separators, so "SLAB 3"
    // matches "SLAB3" and "SLAB 3". The lookbehind keeps a bare number
    // from matching inside a longer one ("301" must not match "1301").
    private function tryRoomSuffix(string $text, string $roomName, string $matchName): ?array
    {
        if (!str_ends_with(self::normRoom($text), $matchName)) {
            return null;
        }
        $chars = preg_split('//u', $matchName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $parts = [];
        foreach ($chars as $ch) {
            $parts[] = preg_quote($ch, '/');
        }
        if (!$parts) {
            return null;
        }
        $pattern = implode('\s*', $parts);
        if (preg_match('/^(.*?)(?<![A-Za-z0-9])\s*(?:-\s*)?' . $pattern . '$/i', $text, $m)) {
            $short = trim($m[1]);
            if ($short !== '') {
                return [$short, $roomName];
            }
        }
        return null;
    }

    private function matchRoom(string $name): ?array
    {
        return self::matchRoomName($name, $this->rooms);
    }

    // Match a room name as written in a cell against the rooms in the
    // system. Exact (ignoring a leading "Room", case and spacing) wins;
    // otherwise a small typo ("SLABE3" for "SLAB3") is accepted when one
    // room is clearly the closest. Shared by the parser and by the
    // retry-skipped flow, which re-checks stored rows against the rooms
    // that exist now.
    public static function matchRoomName(string $name, array $rooms): ?array
    {
        $want = self::canonicalRoom($name);
        foreach ($rooms as $room) {
            if (self::canonicalRoom($room['room_name']) === $want) {
                return $room;
            }
        }
        return self::fuzzyRoom($want, $rooms);
    }

    // A room name with a small typo: accept the single closest room when
    // it is clearly closer than every other room, and the difference is
    // small relative to the name length. Short bare numbers ("301" vs
    // "201") are never fuzzy-matched — one digit off could be a different
    // real room.
    private static function fuzzyRoom(string $want, array $rooms): ?array
    {
        if (strlen($want) < 4) {
            return null;
        }
        $best = null;
        $bestDist = PHP_INT_MAX;
        $second = PHP_INT_MAX;
        foreach ($rooms as $room) {
            $cand = self::canonicalRoom($room['room_name']);
            // A difference that is only in the digits ("SLAB 2" vs
            // "SLAB 3", "1301" vs "301") is a different room, not a typo.
            if (preg_replace('/\d+/', '', $want) === preg_replace('/\d+/', '', $cand)) {
                continue;
            }
            $d = levenshtein($want, $cand);
            if ($d < 0) {
                continue;
            }
            if ($d < $bestDist) {
                $second = $bestDist;
                $bestDist = $d;
                $best = $room;
            } elseif ($d < $second) {
                $second = $d;
            }
        }
        if ($best === null || $bestDist === 0) {
            return null;
        }
        $len = max(strlen($want), strlen(self::canonicalRoom($best['room_name'])));
        if ($bestDist <= 2 && $bestDist * 5 <= $len && $bestDist < $second) {
            return $best;
        }
        return null;
    }

    // Match a short grid name ("COMP FUND", "LD & DCC", "INTRO TO HCI",
    // "POS", "IT CAPSTONE PROJ 1") against a summary description. A word
    // matches by prefix ("COMM" ~ "COMMUNICATIONS") or by initials
    // ("HCI" ~ "HUMAN COMPUTER INTERACTION"); at least half the words must
    // match, in order. Best-scoring subject wins.
    private function matchSubject(string $short, array $subjects): ?array
    {
        $shortWords = self::words($short);
        if (!$shortWords) {
            return null;
        }
        $best = null;
        $bestScore = 0.0;
        foreach ($subjects as $subject) {
            $descWords = array_values(array_filter(
                self::words($subject['description']),
                fn ($w) => !in_array($w, self::FILLER_WORDS, true)
            ));
            $matched = 0;
            $di = 0;
            foreach ($shortWords as $w) {
                $found = false;
                for ($j = $di; $j < count($descWords); $j++) {
                    if (str_starts_with($descWords[$j], $w) || str_starts_with($w, $descWords[$j]) || self::wordsClose($w, $descWords[$j])) {
                        $matched++;
                        $di = $j + 1;
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    for ($k = 1; $k <= 4 && $di + $k <= count($descWords); $k++) {
                        $initials = '';
                        for ($t = 0; $t < $k; $t++) {
                            $initials .= $descWords[$di + $t][0];
                        }
                        if ($initials === $w) {
                            $matched++;
                            $di += $k;
                            $found = true;
                            break;
                        }
                    }
                }
            }
            $score = $matched / count($shortWords);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $subject;
            }
        }
        return $bestScore >= 0.5 && $bestScore > 0 ? $best : null;
    }

    private function pickSection(?array $subject): ?string
    {
        if ($subject === null || count($subject['sections']) !== 1) {
            return null;
        }
        return $subject['sections'][0];
    }

    // Sections from the summary, in the summary's own order: the summary
    // lists a subject's sections in the order its classes run, so the
    // first schedule of a duplicated subject gets the first section, the
    // second schedule the second section, and so on. A class that changes
    // rooms mid-session (same days, back-to-back times, different room)
    // is one schedule, not two, so its rows share one section — but only
    // merged while there are still more schedules than sections, so two
    // genuinely different classes are never folded together.
    private function assignSections(array &$rows, array &$skipped, array $subjects): void
    {
        $sectionsByCode = [];
        foreach ($subjects as $subject) {
            $code = $subject['code'];
            if (!isset($sectionsByCode[$code])) {
                $sectionsByCode[$code] = [];
            }
            foreach ($subject['sections'] as $s) {
                if (!in_array($s, $sectionsByCode[$code], true)) {
                    $sectionsByCode[$code][] = $s;
                }
            }
        }
        // Rows and would-be schedules (missing-room rows) of one subject
        // share one ordering, so collect them together by reference.
        $entries = [];
        foreach ($rows as &$row) {
            $entries[] = &$row;
        }
        foreach ($skipped as &$entry) {
            if (($entry['kind'] ?? '') === 'missing_room') {
                $entries[] = &$entry;
            }
        }
        unset($row, $entry);
        $bySubject = [];
        foreach ($entries as &$entry) {
            $code = $entry['subject_code'] ?? null;
            if ($code === null || !isset($sectionsByCode[$code])) {
                continue;
            }
            $bySubject[$code][] = &$entry;
        }
        unset($entry);
        foreach ($bySubject as $code => $subjectEntries) {
            $sections = $sectionsByCode[$code];
            usort($subjectEntries, fn ($a, $b) => [$a['days'][0] ?? 8, $a['start_time']] <=> [$b['days'][0] ?? 8, $b['start_time']]);
            // One session per entry, then fold room-change pairs together
            // until the sessions match the sections in number. Sessions
            // hold references to the real rows, so assigning a section
            // here writes it back into the row (array_map/array_merge
            // would copy the entries and lose the reference).
            $sessions = [];
            foreach ($subjectEntries as &$entry) {
                $sessions[] = [&$entry];
            }
            unset($entry);
            while (count($sessions) > count($sections)) {
                $merged = false;
                for ($i = 0; $i < count($sessions) - 1; $i++) {
                    $a = end($sessions[$i]);
                    $b = $sessions[$i + 1][0];
                    if (($a['days'] ?? []) === ($b['days'] ?? [])
                        && ($a['end_time'] ?? null) !== null && ($a['end_time'] ?? null) === ($b['start_time'] ?? null)
                        && ($a['room_name'] ?? '') !== ($b['room_name'] ?? '')
                    ) {
                        foreach ($sessions[$i + 1] as &$moved) {
                            $sessions[$i][] = &$moved;
                        }
                        unset($moved);
                        array_splice($sessions, $i + 1, 1);
                        $merged = true;
                        break;
                    }
                }
                if (!$merged) {
                    break;
                }
            }
            foreach ($sessions as $i => $session) {
                $section = $sections[$i] ?? null;
                foreach ($session as &$entry) {
                    $entry['section'] = $section;
                    $entry['section_note'] = $section === null
                        ? 'The file lists several sections (' . implode(', ', $sections) . ') — this schedule had no section left; pick one when editing.'
                        : null;
                }
                unset($entry);
            }
        }
    }

    private function sectionNote(?array $subject): ?string
    {
        if ($subject !== null && count($subject['sections']) > 1) {
            return 'The file lists several sections (' . implode(', ', $subject['sections']) . ') — pick one when editing.';
        }
        if ($subject === null) {
            return 'No matching subject in the file summary — add the section when editing.';
        }
        return null;
    }

    private static function norm(string $s): string
    {
        // Non-breaking spaces (common when text is pasted into Excel) are
        // whitespace too.
        $s = str_replace("\u{00A0}", ' ', $s);
        return strtoupper(trim(preg_replace('/\s+/', ' ', $s) ?? ''));
    }

    private static function normRoom(string $s): string
    {
        return strtoupper(preg_replace('/[\s\-_]+/', '', $s) ?? '');
    }

    // "Room 301" -> "301": a leading "Room" is just a label, and loading
    // forms write the bare number ("301", "105"). Only stripped when the
    // rest starts with a digit, so a room actually called e.g. "Roommate"
    // keeps its name.
    private static function canonicalRoom(string $s): string
    {
        $n = self::normRoom($s);
        if (preg_match('/^ROOM(\d.*)$/', $n, $m)) {
            return $m[1];
        }
        return $n;
    }

    // Two words are close enough to be the same with a typo
    // ("FUNDAMENTALS" vs "FUNDAMENTALZ"): short words must match exactly,
    // longer words may differ by one or two letters.
    private static function wordsClose(string $a, string $b): bool
    {
        $len = max(strlen($a), strlen($b));
        if ($len < 5) {
            return false;
        }
        $d = levenshtein($a, $b);
        return $d > 0 && $d <= ($len >= 8 ? 2 : 1);
    }

    // Words, splitting letter/digit boundaries too ("PROJECT1" -> PROJECT, 1).
    private static function words(string $s): array
    {
        $s = strtoupper($s);
        $s = str_replace('&', ' ', $s);
        $s = preg_replace('/(?<=[A-Za-z])(?=\d)|(?<=\d)(?=[A-Za-z])/', ' ', $s) ?? $s;
        $parts = preg_split('/[^A-Z0-9]+/', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values($parts);
    }

    // "07:30am", "12:00nn", "01:00pm", "13:00", or an Excel time fraction.
    public static function parseTime(mixed $v): ?string
    {
        if (is_int($v) || is_float($v)) {
            if ($v < 0 || $v >= 1) {
                return null;
            }
            $secs = (int) round($v * 86400);
            return sprintf('%02d:%02d', (int) ($secs / 3600), (int) (($secs % 3600) / 60));
        }
        if (!is_string($v)) {
            return null;
        }
        $s = strtolower(trim(str_replace("\u{00A0}", ' ', $v)));
        // "12:00 noon" / "12 noon" mean midday; "12:00nn" is the form's own
        // shorthand for it.
        $s = preg_replace('/\bnoon\b/', 'pm', $s) ?? $s;
        $s = str_replace('nn', 'pm', $s);
        $s = trim($s);
        // "7am" / "7 pm" (no minutes).
        if (preg_match('/^(\d{1,2})\s*(am|pm)$/', $s, $m)) {
            $h = (int) $m[1];
            if ($h < 1 || $h > 12) {
                return null;
            }
            if ($m[2] === 'pm' && $h < 12) {
                $h += 12;
            } elseif ($m[2] === 'am' && $h === 12) {
                $h = 0;
            }
            return sprintf('%02d:00', $h);
        }
        // "07.00am" (dot separator) and "07:00:00" (seconds) are the same
        // time as "07:00am".
        $s = str_replace('.', ':', $s);
        if (!preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?\s*(am|pm)?$/', $s, $m)) {
            return null;
        }
        $h = (int) $m[1];
        $min = (int) $m[2];
        if ($min > 59 || $h > 23) {
            return null;
        }
        if (($m[3] ?? '') === 'pm' && $h < 12) {
            $h += 12;
        } elseif (($m[3] ?? '') === 'am' && $h === 12) {
            $h = 0;
        }
        return sprintf('%02d:%02d', $h, $min);
    }

    private static function parseDate(mixed $v): ?string
    {
        if (!is_string($v)) {
            return null;
        }
        $s = trim($v);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ]\d{2}:\d{2}(?::\d{2})?)?$/', $s, $m)) {
            return sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $s, $m)) {
            return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        }
        return null;
    }
}
