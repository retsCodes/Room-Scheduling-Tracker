<div class="page-head">
  <h1>Schedules</h1>
  <?php if (\App\Core\Auth::canBook()): ?><div style="display:flex;gap:.5rem;flex-wrap:wrap"><a class="btn" href="<?= url('batches/upload') ?>">📥 Bulk upload</a><a class="btn btn-primary" href="<?= url('schedules/create') ?>">+ New schedule</a></div><?php endif; ?>
</div>
<form method="get" action="<?= url('schedules') ?>" class="card form">
  <div class="grid-2">
    <label>Search title <input type="search" name="search" placeholder="Search title…" value="<?= e($filters['search'] ?? '') ?>"></label>
    <label>Room
      <select name="room_id">
        <option value="">All rooms</option>
        <?php foreach ($rooms as $r): ?>
          <option value="<?= (int) $r['room_id'] ?>" <?= ($filters['room_id'] ?? null) === (int) $r['room_id'] ? 'selected' : '' ?>><?= e($r['room_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Status
      <select name="status">
        <option value="">All statuses</option>
        <?php foreach (['active','cancelled','archived'] as $s): ?>
          <option <?= ($filters['status'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Section
      <select name="section">
        <option value="">All sections</option>
        <?php foreach ($sections as $sec): ?>
          <option <?= ($filters['section'] ?? '') === $sec ? 'selected' : '' ?>><?= e($sec) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <button class="btn btn-primary" type="submit">Filter</button>
</form>
<?php if (empty($schedules)): ?>
  <p class="muted">No schedules match.<?php if (\App\Core\Auth::canBook()): ?> <a href="<?= url('schedules/create') ?>">Create the first one</a>.<?php endif; ?></p>
<?php else: ?>
<table class="table card table-schedules">
  <colgroup>
    <col style="width:10%">
    <col style="width:9%">
    <col style="width:13%">
    <col style="width:21%">
    <col style="width:15%">
    <col style="width:11%">
    <col style="width:10%">
    <col style="width:11%">
  </colgroup>
  <thead><tr><th>Title</th><th class="nowrap">Room</th><th>Recurrence</th><th class="nowrap">Dates</th><th class="nowrap">Time</th><th>Organizer</th><th>Status</th><th>Confirmed</th></tr></thead>
  <tbody>
  <?php foreach ($schedules as $s): ?>
    <?php $recFull = recurrence_label($s['recurrence_type']) . ($s['recurrence_type'] === 'weekly' && !empty($s['days']) ? ' (' . implode(', ', array_map('day_name', $s['days'])) . ')' : ''); ?>
    <tr>
      <td data-label="Title"><div class="title-cell"><a class="title-text" title="<?= e($s['schedule_title']) ?>" href="<?= url('schedules/' . (int) $s['schedule_id']) ?>"><?= e($s['schedule_title']) ?></a><?php if (!empty($s['section'])): ?><span class="badge badge-blue"><?= e($s['section']) ?></span><?php endif; ?></div></td>
      <td data-label="Room" class="nowrap"><?= e($s['room_name']) ?></td>
      <td data-label="Recurrence" class="nowrap cell-ellipsis" title="<?= e($recFull) ?>"><?= $s['recurrence_type'] === 'weekly' && !empty($s['days']) ? e(implode(', ', array_map('day_name', $s['days']))) : e(recurrence_label($s['recurrence_type'])) ?></td>
      <td data-label="Dates" class="nowrap"><?= e($s['start_date']) ?><?= $s['end_date'] ? ' → ' . e($s['end_date']) : '' ?></td>
      <td data-label="Time" class="nowrap"><?= time_range_12h($s['start_time'], $s['end_time']) ?></td>
      <td data-label="Organizer" class="nowrap cell-ellipsis" title="<?= e($s['display_organizer'] ?? $s['organizer_name']) ?>"><?= e($s['display_organizer'] ?? $s['organizer_name']) ?></td>
      <td data-label="Status"><?= !empty($s['is_finished']) ? '<span class="badge badge-grey">Finished</span>' : status_badge($s['schedule_status']) ?></td>
      <td data-label="Confirmed"><?= confirm_badge($s['admin_confirmed'] ?? 0, true) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?= pagination_links($pagination ?? []) ?>
<?php endif; ?>
