<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($title ?? 'Room Scheduling Tracker') ?> - Room Scheduling Tracker</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<?php $assetVer = function (string $rel): string { $p = dirname(__DIR__, 2) . '/' . $rel; return url($rel) . '?v=' . (is_file($p) ? (string) filemtime($p) : '1'); }; ?>
<link rel="stylesheet" href="<?= $assetVer('assets/css/style.css') ?>">
<link rel="icon" type="image/png" href="<?= $assetVer('assets/img/logo.png') ?>">
</head>
<body>
<?php
$loggedIn = \App\Core\Auth::check(); $isAdmin = \App\Core\Auth::isAdmin();

$current = $current ?? '';
if ($current === '') {
    $reqPath = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
    $base = trim(base_path(), '/');
    if ($base !== '' && str_starts_with($reqPath, $base)) { $reqPath = trim(substr($reqPath, strlen($base)), '/'); }
    $seg = explode('/', $reqPath)[0] ?? '';
    $current = match ($seg) { '', 'index.php' => 'dashboard', 'maps' => 'maps', 'rooms' => 'rooms', 'schedules' => 'schedules', 'calendar' => 'calendar', 'availability' => 'availability', 'occurrences' => 'occurrences', 'users' => 'users', 'profile' => 'profile', default => $seg };
}
?>
<?php if ($loggedIn): ?>
<?php $username = \App\Core\Auth::user()['username'] ?? ''; $roleLabel = role_label(\App\Core\Auth::role() ?? ''); ?>
<header class="web-header">
  <div class="web-header-left">
    <button type="button" class="hamburger" id="sidebar-toggle" data-sidebar-toggle aria-label="Toggle menu" aria-expanded="false">☰</button>
    <a class="brand" href="<?= url('') ?>"><span class="brand-mark">R</span><span class="brand-text">Room Scheduling Tracker</span></a>
  </div>
  <div class="web-header-right">
    <a class="notif-bell" href="<?= url('notifications') ?>" aria-label="Notifications" title="Notifications">🔔<?php if (($unreadNotifications ?? 0) > 0): ?><span class="notif-badge"><?= (int) $unreadNotifications ?></span><?php endif; ?></a>
    <span class="header-date muted"><?= e(date('l, F j, Y')) ?></span>
  </div>
</header>
<div class="app-shell">
  <aside class="sidebar">
    <nav>
      <a href="<?= url('') ?>" class="<?= $current === 'dashboard' ? 'active' : '' ?>"><span class="nav-icon">🏠</span><span class="nav-label">Dashboard</span></a>
      <p class="nav-section">Campus Map</p>
      <a href="<?= url('maps') ?>" class="<?= $current === 'maps' ? 'active' : '' ?>"><span class="nav-icon">🗺️</span><span class="nav-label">Campus Map</span></a>
      <a href="<?= url('rooms') ?>" class="<?= $current === 'rooms' ? 'active' : '' ?>"><span class="nav-icon">🚪</span><span class="nav-label">Rooms</span></a>
      <p class="nav-section">Schedule</p>
      <a href="<?= url('schedules') ?>" class="<?= $current === 'schedules' ? 'active' : '' ?>"><span class="nav-icon">📅</span><span class="nav-label">Schedules</span></a>
      <a href="<?= url('calendar') ?>" class="<?= $current === 'calendar' ? 'active' : '' ?>"><span class="nav-icon">🗓️</span><span class="nav-label">Calendar</span></a>
      <a href="<?= url('availability') ?>" class="<?= $current === 'availability' ? 'active' : '' ?>"><span class="nav-icon">🔍</span><span class="nav-label">Availability</span></a>
      <a href="<?= url('occurrences') ?>" class="<?= $current === 'occurrences' ? 'active' : '' ?>"><span class="nav-icon">🕘</span><span class="nav-label">Schedule History</span></a>
      <p class="nav-section">Account</p>
      <a href="<?= url('profile') ?>" class="<?= $current === 'profile' ? 'active' : '' ?>"><span class="nav-icon">👤</span><span class="nav-label">My Profile</span></a>
      <?php if (\App\Core\Auth::canBook()): ?><a href="<?= url('helpdesk') ?>" class="<?= $current === 'helpdesk' ? 'active' : '' ?>"><span class="nav-icon">💬</span><span class="nav-label">Helpdesk</span></a><?php endif; ?>
    </nav>
    <div class="sidebar-foot">
      <?php if ($isAdmin): ?>
      <a class="btn sidebar-switch-btn" href="<?= url('admin') ?>"><span class="nav-icon">⇄</span><span class="nav-label">Switch to Admin</span></a>
      <?php endif; ?>
      <span class="user-chip"><?= e($username) ?> <small><?= e($roleLabel) ?></small></span>
      <form method="post" action="<?= url('logout') ?>" class="inline-form"><?= csrf_field() ?><button class="btn btn-ghost" type="submit"><span class="nav-icon">⇦</span><span class="nav-label">Log out</span></button></form>
    </div>
  </aside>
  <div class="main-col">
    <main class="content">
      <?php foreach (flashes() as $f): ?>
        <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
      <?= $content ?? '' ?>
    </main>
    <footer class="footer">Room Scheduling Tracker</footer>
  </div>
</div>
<div class="sidebar-backdrop" id="sidebar-backdrop"></div>
<?php else: ?>
<header class="guest-topbar">
  <a class="brand" href="<?= url('') ?>"><span class="brand-mark">R</span> Room Scheduling Tracker</a>
  <nav>
    <a href="<?= url('login') ?>">Log in</a>
    &nbsp;·&nbsp;
    <a href="<?= url('register') ?>">Register</a>
  </nav>
</header>
<main>
  <?php foreach (flashes() as $f): ?>
    <div style="max-width:1500px;margin:1rem auto 0;padding:0 1.5rem;"><div class="flash flash-<?= e($f['type']) ?>"><?= e($f['message']) ?></div></div>
  <?php endforeach; ?>
  <?= $content ?? '' ?>
</main>
<footer class="footer">Room Scheduling Tracker</footer>
<?php endif; ?>
<div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Are you sure?</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body"><p id="confirmModalText" style="margin:0"></p></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-danger" id="confirmModalYes">Yes, do it</button>
      </div>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $assetVer('assets/js/app.js') ?>"></script>
<?php if (!empty($extra_js)): ?>
<script src="<?= $assetVer($extra_js) ?>"></script>
<?php endif; ?>
</body>
</html>
