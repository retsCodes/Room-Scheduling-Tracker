<?php
declare(strict_types=1);



require __DIR__ . '/core/helpers.php';






spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $map = [
        'Core\\' => 'core/',
        'Models\\' => 'models/',
        'Services\\' => 'services/',
        'Controllers\\' => 'controllers/',
    ];
    foreach ($map as $ns => $dir) {
        if (str_starts_with($relative, $ns)) {
            $file = __DIR__ . '/' . $dir . str_replace('\\', '/', substr($relative, strlen($ns))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\AvailabilityController;
use App\Controllers\BackupController;
use App\Core\Auth;
use App\Controllers\BulkScheduleController;
use App\Controllers\DashboardController;
use App\Controllers\HelpdeskController;
use App\Controllers\MapController;
use App\Controllers\NotificationController;
use App\Controllers\OccurrenceController;
use App\Controllers\ProfileController;
use App\Controllers\RoomController;
use App\Controllers\ScheduleController;
use App\Controllers\UserController;
use App\Core\Database;
use App\Models\Map;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\ScheduleBatch;
use App\Models\ScheduleException;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\BackupService;
use App\Services\HelpdeskService;
use App\Services\NotificationService;
use App\Services\RecurrenceService;

$config = require __DIR__ . '/config/config.php';

// Sessions live in the database when the sessions table exists (required
// on Vercel, where each request can land on a fresh server with no shared
// files). Otherwise PHP's default file sessions are used.
try {
    $dbForSessions = Database::getInstance($config);
    $dbForSessions->one('SELECT 1 FROM tblSessions LIMIT 1');
    session_set_save_handler(new \App\Core\DbSessionHandler($dbForSessions), true);
} catch (\Throwable) {
    // No database or no sessions table yet - fall back to file sessions.
}
session_start();


function view(string $name, array $data = []): void
{
    extract($data);
    // Bell badge for the headers: how many unread notifications the
    // signed-in user has (0 when the table does not exist yet).
    global $notif;
    $unreadNotifications = 0;
    if (Auth::check() && isset($notif)) {
        $unreadNotifications = $notif->unreadCount(Auth::id());
    }
    // Helpdesk badge for the admin sidebar: open tickets waiting on an
    // admin reply (0 when the tables do not exist yet).
    global $helpdesk;
    $awaitingHelpdesk = 0;
    if (Auth::check() && Auth::isAdmin() && isset($helpdesk)) {
        $awaitingHelpdesk = $helpdesk->awaitingAdminCount();
    }
    $viewFile = __DIR__ . '/views/' . $name . '.php';
    if (!is_file($viewFile)) {
        http_response_code(500);
        echo 'View not found: ' . htmlspecialchars($name);
        return;
    }
    $layout = $data['layout'] ?? null;
    if ($layout === 'admin' && Auth::isAdmin()) {
        $_SESSION['admin_mode'] = 1;
    }
    ob_start();
    require $viewFile;
    $content = ob_get_clean();
    $useAdminLayout = $layout === 'admin'
        || (!empty($_SESSION['admin_mode']) && Auth::isAdmin());
    require __DIR__ . '/views/layouts/' . ($useAdminLayout ? 'admin' : 'main') . '.php';
}


$db          = Database::getInstance($config);
$users       = new User($db);
$maps        = new Map($db);
$rooms       = new Room($db);
$schedules   = new Schedule($db);
$batches     = new ScheduleBatch($db);
$occurrences = new ScheduleOccurrence($db);
$exceptions  = new ScheduleException($db);
$recurrence  = new RecurrenceService($occurrences, $exceptions);
$availability = new AvailabilityService($occurrences, $rooms);
$notif       = new NotificationService($db);
$helpdesk    = new HelpdeskService($db);

$auth        = new AuthController($users);
$adminCtl    = new AdminController($users, $rooms, $maps, $schedules, $occurrences, $availability, $batches);
$dashboard   = new DashboardController($db, $occurrences, $schedules, $rooms, $maps, $availability);
$mapCtl      = new MapController($maps, $rooms, $occurrences);
$roomCtl     = new RoomController($rooms, $maps, $occurrences);
$scheduleCtl = new ScheduleController($db, $schedules, $occurrences, $exceptions, $rooms, $recurrence, $availability, $users, $batches, $notif);
$bulkCtl     = new BulkScheduleController($db, $batches, $schedules, $rooms, $recurrence, $availability, $users, $notif);
$occCtl      = new OccurrenceController($occurrences, $schedules, $notif);
$notifCtl    = new NotificationController($notif);
$availCtl    = new AvailabilityController($availability, $rooms, $maps);
$userCtl     = new UserController($users, $schedules);
$profileCtl  = new ProfileController($users, $schedules);
$backupCtl   = new BackupController(new BackupService($db));
$helpdeskCtl = new HelpdeskController($helpdesk, $notif);







$uri  = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/';
$base = base_path();
if ($base !== '' && str_starts_with($uri, $base)) {
    $uri = substr($uri, strlen($base));
    $uri = $uri === '' ? '/' : $uri;
}
$path = trim($uri, '/');


$path = preg_replace('#^index\.php/?#', '', $path) ?? $path;
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$isPost = $method === 'POST';


$match = function (array $segments, string $pattern): ?array {
    
    $parts = explode('/', trim($pattern, '/'));
    if (count($parts) !== count($segments)) {
        return null;
    }
    $params = [];
    foreach ($parts as $i => $part) {
        if (str_starts_with($part, '{') && str_ends_with($part, '}')) {
            $params[trim($part, '{}')] = $segments[$i];
        } elseif ($part !== $segments[$i]) {
            return null;
        }
    }
    return $params;
};

$segments = $path === '' ? [] : explode('/', $path);

try {
    if ($path === '') {
        if (Auth::check()) {
            unset($_SESSION['admin_mode']);
            $dashboard->index();
        } else {
            redirect('login');
        }
    } elseif ($path === 'admin' && !$isPost) {
        $adminCtl->index();
    } elseif ($path === 'admin/backup' && !$isPost) {
        $backupCtl->index();
    } elseif ($path === 'admin/backup/export' && !$isPost) {
        $backupCtl->export();
    } elseif ($path === 'admin/backup/import' && $isPost) {
        $backupCtl->import();
    } elseif ($path === 'helpdesk' && !$isPost) {
        $helpdeskCtl->index();
    } elseif ($path === 'helpdesk/create' && !$isPost) {
        $helpdeskCtl->create();
    } elseif ($path === 'helpdesk' && $isPost) {
        $helpdeskCtl->store();
    } elseif (($p = $match($segments, 'helpdesk/{id}/reply')) && $isPost) {
        $helpdeskCtl->reply((int) $p['id']);
    } elseif (($p = $match($segments, 'helpdesk/{id}/close')) && $isPost) {
        $helpdeskCtl->close((int) $p['id']);
    } elseif (($p = $match($segments, 'helpdesk/{id}/reopen')) && $isPost) {
        $helpdeskCtl->reopen((int) $p['id']);
    } elseif (($p = $match($segments, 'helpdesk/{id}')) && !$isPost) {
        $helpdeskCtl->show((int) $p['id']);
    } elseif ($path === 'login' && !$isPost) {
        $auth->showLogin();
    } elseif ($path === 'login' && $isPost) {
        $auth->login();
    } elseif ($path === 'login/admin' || $path === 'login/student') {
        redirect('login');
    } elseif ($path === 'register' && !$isPost) {
        $auth->showRegister();
    } elseif ($path === 'register' && $isPost) {
        $auth->register();
    } elseif ($path === 'logout' && $isPost) {
        $auth->logout();
    } elseif ($path === 'profile' && !$isPost) {
        $profileCtl->show();
    } elseif ($path === 'profile' && $isPost) {
        $profileCtl->update();
    } elseif ($path === 'profile/password' && $isPost) {
        $profileCtl->changePassword();
    } elseif ($path === 'profile/avatar' && $isPost) {
        $profileCtl->uploadAvatar();
    } elseif ($path === 'profile/delete' && $isPost) {
        $profileCtl->deleteAccount();
    } elseif ($path === 'maps' && !$isPost) {
        $mapCtl->index();
    } elseif ($path === 'maps' && $isPost) {
        $mapCtl->store();
    } elseif ($path === 'maps/create' && !$isPost) {
        $mapCtl->create();
    } elseif (($p = $match($segments, 'maps/{id}')) && !$isPost) {
        $mapCtl->show((int) $p['id']);
    } elseif (($p = $match($segments, 'maps/{id}')) && $isPost) {
        $mapCtl->update((int) $p['id']);
    } elseif (($p = $match($segments, 'maps/{id}/edit')) && !$isPost) {
        $mapCtl->edit((int) $p['id']);
    } elseif (($p = $match($segments, 'maps/{id}/delete')) && $isPost) {
        $mapCtl->destroy((int) $p['id']);
    } elseif (($p = $match($segments, 'maps/{id}/editor')) && !$isPost) {
        $mapCtl->editor((int) $p['id']);
    } elseif (($p = $match($segments, 'maps/{id}/layout')) && $isPost) {
        $mapCtl->saveLayout((int) $p['id']);
    } elseif (($p = $match($segments, 'maps/{id}/export')) && !$isPost) {
        $mapCtl->exportMap((int) $p['id']);
    } elseif (($p = $match($segments, 'maps/{id}/import')) && $isPost) {
        $mapCtl->importMap((int) $p['id']);
    } elseif ($path === 'rooms' && !$isPost) {
        $roomCtl->index();
    } elseif ($path === 'rooms' && $isPost) {
        $roomCtl->store();
    } elseif ($path === 'rooms/create' && !$isPost) {
        $roomCtl->create();
    } elseif (($p = $match($segments, 'rooms/{id}')) && !$isPost) {
        $roomCtl->show((int) $p['id']);
    } elseif (($p = $match($segments, 'rooms/{id}')) && $isPost) {
        $roomCtl->update((int) $p['id']);
    } elseif (($p = $match($segments, 'rooms/{id}/edit')) && !$isPost) {
        $roomCtl->edit((int) $p['id']);
    } elseif (($p = $match($segments, 'rooms/{id}/delete')) && $isPost) {
        $roomCtl->destroy((int) $p['id']);
    } elseif ($path === 'schedules' && !$isPost) {
        $scheduleCtl->index();
    } elseif ($path === 'schedules' && $isPost) {
        $scheduleCtl->store();
    } elseif ($path === 'schedules/create' && !$isPost) {
        $scheduleCtl->create();
    } elseif ($path === 'calendar' && !$isPost) {
        $scheduleCtl->calendar();
    } elseif ($path === 'schedules/confirm-all' && $isPost) {
        // Before the schedules/{id} routes: 'confirm-all' would otherwise
        // match {id} and resolve to schedule 0.
        $scheduleCtl->confirmAll();
    } elseif (($p = $match($segments, 'schedules/{id}')) && !$isPost) {
        $scheduleCtl->show((int) $p['id']);
    } elseif (($p = $match($segments, 'schedules/{id}')) && $isPost) {
        $scheduleCtl->update((int) $p['id']);
    } elseif (($p = $match($segments, 'schedules/{id}/edit')) && !$isPost) {
        $scheduleCtl->edit((int) $p['id']);
    } elseif (($p = $match($segments, 'schedules/{id}/delete')) && $isPost) {
        $scheduleCtl->destroy((int) $p['id']);
    } elseif (($p = $match($segments, 'schedules/{id}/cancel')) && $isPost) {
        $scheduleCtl->cancel((int) $p['id']);
    } elseif (($p = $match($segments, 'schedules/{id}/confirm')) && $isPost) {
        $scheduleCtl->confirm((int) $p['id']);
    } elseif (($p = $match($segments, 'schedules/{id}/exceptions')) && $isPost) {
        $scheduleCtl->storeException((int) $p['id']);
    } elseif (($p = $match($segments, 'schedules/{id}/exceptions/{exceptionId}/delete')) && $isPost) {
        $scheduleCtl->deleteException((int) $p['id'], (int) $p['exceptionId']);
    } elseif ($path === 'batches' && !$isPost) {
        $bulkCtl->index();
    } elseif ($path === 'batches/upload' && !$isPost) {
        $bulkCtl->uploadForm();
    } elseif ($path === 'batches/template' && !$isPost) {
        $bulkCtl->template();
    } elseif ($path === 'batches/upload' && $isPost) {
        $bulkCtl->parse();
    } elseif ($path === 'batches/preview' && !$isPost) {
        $bulkCtl->preview();
    } elseif ($path === 'batches/confirm' && $isPost) {
        $bulkCtl->confirm();
    } elseif (($p = $match($segments, 'batches/{id}')) && !$isPost) {
        $bulkCtl->show((int) $p['id']);
    } elseif (($p = $match($segments, 'batches/{id}/delete')) && $isPost) {
        $bulkCtl->destroy((int) $p['id']);
    } elseif (($p = $match($segments, 'batches/{id}/remove/{scheduleId}')) && $isPost) {
        $bulkCtl->remove((int) $p['id'], (int) $p['scheduleId']);
    } elseif (($p = $match($segments, 'batches/{id}/retry-skipped')) && $isPost) {
        $bulkCtl->retrySkipped((int) $p['id']);
    } elseif (($p = $match($segments, 'batches/{id}/confirm-all')) && $isPost) {
        $bulkCtl->confirmAll((int) $p['id']);
    } elseif (($p = $match($segments, 'batches/{id}/edit')) && !$isPost) {
        $bulkCtl->edit((int) $p['id']);
    } elseif (($p = $match($segments, 'batches/{id}')) && $isPost) {
        $bulkCtl->update((int) $p['id']);
    } elseif ($path === 'occurrences' && !$isPost) {
        $occCtl->index();
    } elseif (($p = $match($segments, 'occurrences/{id}/status')) && $isPost) {
        $occCtl->setStatus((int) $p['id']);
    } elseif ($path === 'notifications' && !$isPost) {
        $notifCtl->index();
    } elseif ($path === 'notifications/read-all' && $isPost) {
        $notifCtl->readAll();
    } elseif (($p = $match($segments, 'notifications/{id}/read')) && $isPost) {
        $notifCtl->read((int) $p['id']);
    } elseif ($path === 'availability' && !$isPost) {
        $availCtl->index();
    } elseif ($path === 'users' && !$isPost) {
        $userCtl->index();
    } elseif (($p = $match($segments, 'users/{id}')) && !$isPost) {
        $userCtl->show((int) $p['id']);
    } elseif (($p = $match($segments, 'users/{id}/edit')) && !$isPost) {
        $userCtl->edit((int) $p['id']);
    } elseif (($p = $match($segments, 'users/{id}')) && $isPost) {
        $userCtl->update((int) $p['id']);
    } elseif (($p = $match($segments, 'users/{id}/delete')) && $isPost) {
        $userCtl->destroy((int) $p['id']);
    } else {
        http_response_code(404);
        view('dashboard/index', [
            'title' => 'Not found',
            'stats' => ['rooms' => 0, 'maps' => 0, 'schedules' => 0, 'today' => 0, 'free_now' => 0, 'busy_now' => 0],
            'today' => [], 'week' => [], 'upcoming' => [], 'room_status' => [], 'maps' => [],
            'first_map' => null, 'first_rooms' => [], 'busy' => [], 'today_date' => date('Y-m-d'),
        ]);
        echo '<p class="flash flash-error">Page not found: ' . htmlspecialchars($path) . '</p>';
    }
} catch (\Throwable $e) {
    if (($config['debug'] ?? false) === true) {
        throw $e;
    }
    http_response_code(500);
    echo '<h1>Something went wrong</h1><p>' . htmlspecialchars($e->getMessage()) . '</p>'
        . '<p><a href="' . e(url('')) . '">Back to home</a></p>';
}
