<div class="page-head">
  <h1><?= e($schedule['schedule_title']) ?><?php if (!empty($schedule['section'])): ?> <span class="badge badge-blue"><?= e($schedule['section']) ?></span><?php endif; ?></h1>
  <?php if (\App\Core\Auth::canBook()): ?>
  <div>
    <?php if (!empty($canManage)): ?>
    <a class="btn" href="<?= url('schedules/' . (int) $schedule['schedule_id'] . '/edit') ?>">Edit</a>
    <?php endif; ?>
    <?php if ($schedule['schedule_status'] === 'active'): ?>
    <form method="post" action="<?= url('schedules/' . (int) $schedule['schedule_id'] . '/cancel') ?>" class="inline-form" data-confirm="Cancel this schedule and its future occurrences?"><?= csrf_field() ?><button class="btn btn-danger" type="submit">Cancel schedule</button></form>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<div class="card">
  <p><strong>Room:</strong> <a href="<?= url('rooms/' . (int) $schedule['room_id']) ?>"><?= e($schedule['room_name']) ?></a> (<?= e($schedule['map_name']) ?>)</p>
  <p><strong>Organizer:</strong> <?= e($schedule['display_organizer'] ?? $schedule['organizer_name']) ?></p>
  <?php if (!empty($schedule['organizer_text']) && !empty($schedule['organizer_accounts'])): ?>
  <p><strong>Organizer accounts:</strong> <?= e(implode(', ', array_column($schedule['organizer_accounts'], 'username'))) ?></p>
  <?php endif; ?>
  <p><strong>Recurrence:</strong> <?= e(recurrence_label($schedule['recurrence_type'])) ?><?php if (!empty($schedule['days'])): ?> - <?= implode(', ', array_map(fn($d) => date('l', strtotime('2026-11-0' . ($d + 1))), $schedule['days'])) ?><?php endif; ?></p>
  <p><strong>Dates:</strong> <?= e($schedule['start_date']) ?><?= $schedule['end_date'] ? ' → ' . e($schedule['end_date']) : '' ?></p>
  <p><strong>Time:</strong> <?= time_12h($schedule['start_time']) ?>–<?= time_12h($schedule['end_time']) ?></p>
  <p><strong>Status:</strong> <?= status_badge($schedule['schedule_status']) ?><?= !empty($schedule['is_finished']) ? ' <span class="badge badge-grey">Finished</span>' : '' ?></p>
  <p><strong>Admin confirmation:</strong> <?= confirm_badge($schedule['admin_confirmed'] ?? 0) ?>
    <?php if (\App\Core\Auth::isAdminMode() && $schedule['schedule_status'] === 'active'): ?>
    <form method="post" action="<?= url('schedules/' . (int) $schedule['schedule_id'] . '/confirm') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="confirmed" value="<?= (int) ($schedule['admin_confirmed'] ?? 0) === 1 ? '0' : '1' ?>"><button class="btn btn-small" type="submit"><?= (int) ($schedule['admin_confirmed'] ?? 0) === 1 ? 'Remove confirmation' : '✓ Confirm this schedule' ?></button></form>
    <?php endif; ?>
  </p>
  <?php if (!empty($schedule['schedule_description'])): ?><p><?= e($schedule['schedule_description']) ?></p><?php endif; ?>
</div>

<h2>Dates</h2>
<?php if (empty($occurrences)): ?><p class="muted">No dates generated yet.</p>
<?php else: ?>
<table class="table card">
  <thead><tr><th>Date</th><th>Time</th><th>Status</th><th></th></tr></thead>
  <tbody>
    <?php foreach ($occurrences as $occ): ?>
    <tr>
      <td data-label="Date"><?= e(date('D, M j, Y', strtotime($occ['occurrence_date']))) ?></td>
      <td data-label="Time"><?= time_12h($occ['start_time']) ?>–<?= time_12h($occ['end_time']) ?></td>
      <td data-label="Status"><?= status_badge($occ['occurrence_status']) ?></td>
      <td>
        <?php if (\App\Core\Auth::canBook()): ?>
        <?php if ($occ['occurrence_status'] === 'scheduled'): ?>
        <form method="post" action="<?= url('occurrences/' . (int) $occ['occurrence_id'] . '/status') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="status" value="cancelled"><button class="btn btn-small" type="submit">Cancel this date</button></form>
        <?php elseif ($occ['occurrence_status'] === 'cancelled'): ?>
        <form method="post" action="<?= url('occurrences/' . (int) $occ['occurrence_id'] . '/status') ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="status" value="scheduled"><button class="btn btn-small" type="submit">Restore</button></form>
        <?php endif; ?>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<?php if (\App\Core\Auth::canBook()): ?>
<h2>Add exceptions</h2>
<form method="post" action="<?= url('schedules/' . (int) $schedule['schedule_id'] . '/exceptions') ?>" class="card form">
  <?= csrf_field() ?>
  <div id="exception-rows">
    <div class="exception-row">
      <div class="grid-2">
        <label>Original date <input type="date" name="original_date[]"></label>
        <label>Exception type
          <select name="exception_type[]">
            <option value="skipped">Skipped</option>
            <option value="moved">Moved</option>
            <option value="modified">Modified</option>
          </select>
        </label>
        <label>New date (for moved) <input type="date" name="new_date[]"></label>
        <label>New room (optional)
          <select name="new_room_id[]"><option value="">Keep same room</option>
          <?php foreach ($rooms as $r): ?><option value="<?= (int) $r['room_id'] ?>"><?= e($r['room_name']) ?></option><?php endforeach; ?>
          </select>
        </label>
        <label>New start time <input type="time" name="new_start_time[]"></label>
        <label>New end time <input type="time" name="new_end_time[]"></label>
      </div>
      <label>Reason <input type="text" name="exception_reason[]" maxlength="255" placeholder="Room unavailable for maintenance"></label>
      <p><button class="btn btn-small btn-danger exception-remove-row" type="button" style="display:none">Remove this exception</button></p>
    </div>
  </div>
  <p><button class="btn btn-small" type="button" id="exception-add-row">+ Add another exception</button></p>
  <button class="btn btn-primary" type="submit">Save exceptions</button>
</form>
<script>
(function () {
  var rows = document.getElementById('exception-rows');
  var addBtn = document.getElementById('exception-add-row');
  if (!rows || !addBtn) return;
  function refreshRemove() {
    var rs = rows.querySelectorAll('.exception-row');
    rs.forEach(function (r) {
      var b = r.querySelector('.exception-remove-row');
      if (b) b.style.display = rs.length > 1 ? '' : 'none';
    });
  }
  addBtn.addEventListener('click', function () {
    var first = rows.querySelector('.exception-row');
    var clone = first.cloneNode(true);
    clone.querySelectorAll('input, select').forEach(function (el) { el.value = ''; });
    rows.appendChild(clone);
    refreshRemove();
  });
  rows.addEventListener('click', function (e) {
    if (e.target.classList && e.target.classList.contains('exception-remove-row')) {
      e.target.closest('.exception-row').remove();
      refreshRemove();
    }
  });
  refreshRemove();
})();
</script>
<?php endif; ?>

<?php if (!empty($exceptions)): ?>
<h2>Exceptions</h2>
<table class="table card">
  <thead><tr><th>Original date</th><th>Type</th><th>New date / room / time</th><th>Reason</th><th>By</th><?php if (\App\Core\Auth::canBook()): ?><th></th><?php endif; ?></tr></thead>
  <tbody>
    <?php foreach ($exceptions as $ex): ?>
    <tr>
      <td data-label="Original date"><?= e($ex['original_date']) ?></td>
      <td data-label="Type"><?= status_badge($ex['exception_type']) ?></td>
      <td data-label="New date / room / time"><?= e($ex['new_date'] ?? '-') ?> <?= e($ex['new_room_name'] ?? '') ?> <?= $ex['new_start_time'] ? time_12h($ex['new_start_time']) . '–' . time_12h($ex['new_end_time']) : '' ?></td>
      <td data-label="Reason"><?= e($ex['exception_reason'] ?? '') ?></td>
      <td data-label="By"><?= e($ex['created_by_name']) ?></td>
      <?php if (\App\Core\Auth::canBook()): ?>
      <td>
        <form method="post" action="<?= url('schedules/' . (int) $schedule['schedule_id'] . '/exceptions/' . (int) $ex['exception_id'] . '/delete') ?>" class="inline-form" data-confirm="Remove this exception? The original occurrence comes back."><?= csrf_field() ?><button class="btn btn-small btn-danger" type="submit">Remove</button></form>
      </td>
      <?php endif; ?>
    </tr>
    <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<?php if (\App\Core\Auth::canBook()): ?>
<form method="post" action="<?= url('schedules/' . (int) $schedule['schedule_id'] . '/delete') ?>" class="card form danger-zone" data-confirm="Delete this schedule and all its occurrences?">
  <?= csrf_field() ?><button class="btn btn-danger" type="submit">Delete schedule</button>
</form>
<?php endif; ?>
