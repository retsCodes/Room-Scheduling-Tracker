<p class="page-label">ADMIN</p>
<div class="page-head">
  <div>
    <h1>Admin dashboard</h1>
    <p class="muted">Manage maps, rooms, schedules and users.</p>
  </div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <a class="btn" href="<?= url('rooms/create') ?>">+ New room</a>
    <a class="btn btn-primary" href="<?= url('schedules/create') ?>">+ New schedule</a>
  </div>
</div>

<div class="stat-grid">
  <div class="stat-card tint-amber"><div class="stat-icon"></div><div><strong><?= (int) $stats['unconfirmed'] ?></strong><span>Awaiting confirmation</span></div></div>
  <div class="stat-card tint-green"><div class="stat-icon"></div><div><strong><?= (int) $stats['free_now'] ?></strong><span>Free right now</span></div></div>
  <div class="stat-card tint-red"><div class="stat-icon"></div><div><strong><?= (int) $stats['busy_now'] ?></strong><span>Occupied now</span></div></div>
  <div class="stat-card tint-amber"><div class="stat-icon"></div><div><strong><?= (int) $stats['today'] ?></strong><span>Bookings today</span></div></div>
  <div class="stat-card tint-amber"><div class="stat-icon"></div><div><strong><?= (int) $stats['week'] ?></strong><span>Bookings this week</span></div></div>
  <div class="stat-card tint-purple"><div class="stat-icon"></div><div><strong><?= (int) $stats['awaiting_batches'] ?></strong><span>Upload groups waiting</span></div></div>
  <div class="stat-card tint-purple"><div class="stat-icon"></div><div><strong><?= (int) $stats['users'] ?></strong><span>Users</span></div></div>
  <div class="stat-card tint-purple"><div class="stat-icon"></div><div><strong><?= (int) $stats['rooms'] ?></strong><span>Rooms</span></div></div>
</div>

<section class="card">
  <div class="page-head" style="margin-bottom:.75rem">
    <h2>Today's schedule — <?= e(date('l, F j, Y')) ?></h2>
    <a class="btn btn-small" href="<?= url('schedules/calendar') ?>">Open calendar</a>
  </div>
  <?php if (empty($today_occurrences)): ?>
    <p class="muted">Nothing booked today.</p>
  <?php else: ?>
    <table class="table">
      <thead><tr><th>Time</th><th>Schedule</th><th>Room</th><th>Organizer</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($today_occurrences as $o): ?>
        <tr>
          <td data-label="Time" class="nowrap"><?= time_12h($o['start_time']) ?>–<?= time_12h($o['end_time']) ?></td>
          <td data-label="Schedule"><a href="<?= url('schedules/' . (int) $o['schedule_id']) ?>"><?= e($o['schedule_title']) ?></a> <?= confirm_badge($o['admin_confirmed'] ?? 0) ?></td>
          <td data-label="Room"><?= e($o['room_name']) ?></td>
          <td data-label="Organizer"><?= e($o['display_organizer'] ?? $o['organizer_name']) ?></td>
          <td data-label="Status"><?= status_badge($o['occurrence_status']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>

<section class="card">
  <div class="page-head" style="margin-bottom:.75rem">
    <h2>Awaiting confirmation (<?= (int) $stats['unconfirmed'] ?>)</h2>
    <?php if (!empty($unconfirmed)): ?>
    <form method="post" action="<?= url('schedules/confirm-all') ?>" data-confirm="Confirm all <?= (int) $stats['unconfirmed'] ?> waiting schedule(s)?">
      <?= csrf_field() ?>
      <button class="btn btn-primary" type="submit">Confirm all</button>
    </form>
    <?php endif; ?>
  </div>
  <?php if (empty($unconfirmed)): ?>
    <p class="muted">Nothing waiting - every active schedule is confirmed.</p>
  <?php else: ?>
    <table class="table">
      <thead><tr><th>Schedule</th><th>Room</th><th>Organizer</th><th>Date</th><th>Time</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($unconfirmed as $s): ?>
        <tr>
          <td data-label="Schedule"><a href="<?= url('schedules/' . (int) $s['schedule_id']) ?>"><?= e($s['schedule_title']) ?></a></td>
          <td data-label="Room"><?= e($s['room_name']) ?></td>
          <td data-label="Organizer"><?= e($s['display_organizer'] ?? $s['organizer_name']) ?></td>
          <td data-label="Date"><?= e(date('D, M j', strtotime($s['start_date']))) ?></td>
          <td data-label="Time"><?= time_12h($s['start_time']) ?>–<?= time_12h($s['end_time']) ?></td>
          <td>
            <form method="post" action="<?= url('schedules/' . (int) $s['schedule_id'] . '/confirm') ?>" class="inline-form">
              <?= csrf_field() ?>
              <input type="hidden" name="confirmed" value="1">
              <button class="btn btn-small btn-primary" type="submit">Confirm</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?= pagination_links($awaiting_pagination ?? []) ?>
  <?php endif; ?>
</section>

<section class="card">
  <div class="page-head" style="margin-bottom:.75rem">
    <h2>Recent bulk uploads</h2>
    <a class="btn btn-small" href="<?= url('batches') ?>">All uploads</a>
  </div>
  <?php if (empty($batches)): ?>
    <p class="muted">No bulk uploads yet.</p>
  <?php else: ?>
    <table class="table">
      <thead><tr><th>File</th><th>Instructor</th><th>Uploaded by</th><th>Schedules</th><th>Waiting</th></tr></thead>
      <tbody>
        <?php foreach ($batches as $b): ?>
        <tr>
          <td data-label="File"><a href="<?= url('batches/' . (int) $b['batch_id']) ?>"><?= e($b['source_filename']) ?></a></td>
          <td data-label="Instructor"><?= e($b['instructor_name'] ?? '—') ?></td>
          <td data-label="Uploaded by"><?= e($b['uploader_name']) ?></td>
          <td data-label="Schedules"><?= (int) ($b['schedule_count'] ?? 0) ?></td>
          <td data-label="Waiting"><?= (int) ($b['unconfirmed_count'] ?? 0) > 0 ? '<span class="badge badge-amber">' . (int) $b['unconfirmed_count'] . ' waiting</span>' : '<span class="muted">0</span>' ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>

<section class="card">
  <div class="page-head" style="margin-bottom:.75rem">
    <h2>Recently added schedules</h2>
    <a class="btn btn-small" href="<?= url('schedules') ?>">All schedules</a>
  </div>
  <?php if (empty($recent)): ?>
    <p class="muted">No schedules yet.</p>
  <?php else: ?>
    <table class="table">
      <thead><tr><th>Schedule</th><th>Room</th><th>Organizer</th><th>Added</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($recent as $s): ?>
        <tr>
          <td data-label="Schedule"><a href="<?= url('schedules/' . (int) $s['schedule_id']) ?>"><?= e($s['schedule_title']) ?></a> <?= confirm_badge($s['admin_confirmed'] ?? 0) ?></td>
          <td data-label="Room"><?= e($s['room_name']) ?></td>
          <td data-label="Organizer"><?= e($s['display_organizer'] ?? $s['organizer_name']) ?></td>
          <td data-label="Added"><?= e(date('M j, Y', strtotime($s['created_at']))) ?></td>
          <td><?= status_badge($s['schedule_status']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>
