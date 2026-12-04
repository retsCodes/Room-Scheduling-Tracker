<?php
declare(strict_types=1);



function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}


function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $base = '';
    $appUrl = getenv('APP_URL');
    if ($appUrl !== false && $appUrl !== '') {
        $p = parse_url($appUrl, PHP_URL_PATH);
        if (is_string($p) && $p !== '') {
            $base = rtrim($p, '/');
        }
    } elseif (isset($_SERVER['SCRIPT_NAME'])) {
        $script = str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']);
        if (basename($script) === 'index.php') {
            $dir = rtrim(dirname($script), '/');
            $base = ($dir === '/' || $dir === '.' || $dir === '\\') ? '' : $dir;
        }
    }
    return $base;
}


function url(string $path = ''): string
{
    $path = ltrim($path, '/');
    return base_path() . ($path === '' ? '/' : '/' . $path);
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

// Image URL for a stored upload. The stored value is either a full
// https URL (Vercel Blob), a relative path like uploads/profiles/..., or
// a bare filename inside $dir (room photos).
function img_url(?string $stored, string $dir = ''): string
{
    if ($stored === null || $stored === '') return '';
    if (str_starts_with($stored, 'http://') || str_starts_with($stored, 'https://')) {
        return $stored;
    }
    if (str_contains($stored, '/')) {
        return url($stored);
    }
    return url(($dir !== '' ? rtrim($dir, '/') . '/' : '') . $stored);
}

function old(string $key, string $default = ''): string
{
    return e((string) ($_SESSION['_old'][$key] ?? $default));
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}


function flashes(): array
{
    $out = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $out;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $sent = (string) ($_POST['_csrf'] ?? '');
    return $sent !== '' && hash_equals((string) ($_SESSION['_csrf'] ?? ''), $sent);
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}


function day_name(int $day): string
{
    return [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'][$day] ?? '';
}

function time_12h(string $time): string
{
    $ts = strtotime($time);
    return $ts === false ? $time : date('g:i A', $ts);
}

// A compact one-line time range for the Schedules table (round 41):
// "10:00–11:30 AM" when both ends share the period, "10:00 AM–1:00 PM"
// when they do not. Same times, less width, still unambiguous.
function time_range_12h(string $start, string $end): string
{
    $a = time_12h($start);
    $b = time_12h($end);
    if (preg_match('/^(\d{1,2}:\d{2})\s*([AP]M)$/i', $a, $ma)
        && preg_match('/^(\d{1,2}:\d{2})\s*([AP]M)$/i', $b, $mb)
        && strtoupper($ma[2]) === strtoupper($mb[2])) {
        return $ma[1] . '–' . $mb[1] . ' ' . strtoupper($mb[2]);
    }
    return $a . '–' . $b;
}


function ordinal(int $n): string
{
    $suffix = 'th';
    if (($n % 100 < 11 || $n % 100 > 13)) {
        $suffix = [1 => 'st', 2 => 'nd', 3 => 'rd'][$n % 10] ?? 'th';
    }
    return $n . $suffix;
}

function recurrence_label(string $type): string
{
    return [
        'one_time' => 'One time',
        'daily' => 'Daily',
        'weekly' => 'Weekly',
        'monthly' => 'Monthly',
    ][$type] ?? ucfirst(str_replace('_', ' ', $type));
}

function confirm_badge($confirmed, bool $compact = false): string
{
    if ((int) $confirmed === 1) {
        return $compact
            ? '<span class="badge badge-green" title="Admin confirmed">✓ Confirmed</span>'
            : '<span class="badge badge-green">✓ Admin confirmed</span>';
    }
    return $compact
        ? '<span class="badge badge-amber" title="Awaiting confirmation">Awaiting</span>'
        : '<span class="badge badge-amber">Awaiting confirmation</span>';
}

function status_badge(string $status): string
{
    $map = [
        'active' => 'green', 'scheduled' => 'green',
        'cancelled' => 'red', 'archived' => 'gray', 'completed' => 'blue',
        'unavailable' => 'red', 'skipped' => 'amber', 'moved' => 'blue',
        'modified' => 'blue',
    ];
    $class = $map[strtolower($status)] ?? 'gray';
    return '<span class="badge badge-' . $class . '">' . e(ucfirst($status)) . '</span>';
}

function role_label(string $role): string
{
    return [
        'admin' => 'Admin',
        'teacher' => 'Teacher',
        'student' => 'Student',
        'student_officer' => 'Student Officer',
        'student_mayor' => 'Student Mayor',
    ][$role] ?? ucfirst(str_replace('_', ' ', $role));
}

// Pagination for the list pages (round 40). Reads the page from $_GET,
// clamps it to the available range, and returns everything a list
// controller and its view need. $perPage is the page size, $param lets a
// page carry two paginated lists (the admin dashboard does).
function pagination(int $total, int $perPage = 20, string $param = 'page'): array
{
    $perPage = max(1, $perPage);
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = (int) ($_GET[$param] ?? 1);
    $page = max(1, min($page, $totalPages));
    return [
        'page' => $page,
        'perPage' => $perPage,
        'offset' => ($page - 1) * $perPage,
        'totalPages' => $totalPages,
        'total' => $total,
        'param' => $param,
    ];
}

// Prev / page numbers / Next for a pagination() result. Keeps the current
// query string (list filters) and only swaps the page number, so a
// filtered list stays filtered across pages. Returns '' for one page.
function pagination_links(array $p): string
{
    if (($p['totalPages'] ?? 1) <= 1) {
        return '';
    }
    $param = $p['param'] ?? 'page';
    $page = (int) $p['page'];
    $totalPages = (int) $p['totalPages'];
    $href = function (int $n) use ($param): string {
        $q = $_GET;
        $q[$param] = $n;
        return '?' . http_build_query($q);
    };
    $html = '<nav class="pagination" aria-label="Pages">';
    $html .= $page > 1
        ? '<a class="page-link" href="' . e($href($page - 1)) . '">← Prev</a>'
        : '<span class="page-link page-disabled">← Prev</span>';
    // Window: first page, last page, and the current page ±2, with
    // ellipses where pages are skipped.
    $shown = [];
    foreach ([1, 2, $page - 2, $page - 1, $page, $page + 1, $page + 2, $totalPages - 1, $totalPages] as $n) {
        if ($n >= 1 && $n <= $totalPages) {
            $shown[$n] = true;
        }
    }
    $prev = 0;
    foreach (array_keys($shown) as $n) {
        if ($prev !== 0 && $n > $prev + 1) {
            $html .= '<span class="page-ellipsis">…</span>';
        }
        $html .= $n === $page
            ? '<span class="page-link page-current">' . $n . '</span>'
            : '<a class="page-link" href="' . e($href($n)) . '">' . $n . '</a>';
        $prev = $n;
    }
    $html .= $page < $totalPages
        ? '<a class="page-link" href="' . e($href($page + 1)) . '">Next →</a>'
        : '<span class="page-link page-disabled">Next →</span>';
    $html .= '</nav>';
    return $html;
}
