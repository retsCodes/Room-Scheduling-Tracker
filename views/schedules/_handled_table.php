<?php
// Shared by the admin's user view and the user's own profile: the schedules
// this user handles (created by them, or listed as an organizer). Expects
// $handled in scope; $handledEmpty optionally overrides the empty message.
?>
<?php if (empty($handled)): ?>
  <p class="muted"><?= e($handledEmpty ?? 'This user does not handle any schedules yet.') ?></p>
<?php else: ?>
<table class="table card">
  <thead><tr><th>Title</th><th class="nowrap">Room</th><th>Recurrence</th><th class="nowrap">Dates</th><th class="nowrap">Time</th><th>Status</th><th>Confirmed</th></tr></thead>
  <tbody>
  <?php foreach ($handled as $s): ?>
    <tr>
      <td data-label="Title"><div class="title-cell"><a class="title-text" href="<?= url('schedules/' . (int) $s['schedule_id']) ?>"><?= e($s['schedule_title']) ?></a><?php if (!empty($s['section'])): ?><span class="badge badge-blue"><?= e($s['section']) ?></span><?php endif; ?></div></td>
      <td data-label="Room" class="nowrap"><?= e($s['room_name']) ?></td>
      <td data-label="Recurrence"><?= e(recurrence_label($s['recurrence_type'])) ?><?php if ($s['recurrence_type'] === 'weekly' && !empty($s['days'])): ?> (<?= implode(', ', array_map('day_name', $s['days'])) ?>)<?php endif; ?></td>
      <td data-label="Dates" class="nowrap"><?= e($s['start_date']) ?><?= $s['end_date'] ? ' → ' . e($s['end_date']) : '' ?></td>
      <td data-label="Time" class="nowrap"><?= time_12h($s['start_time']) ?>–<?= time_12h($s['end_time']) ?></td>
      <td data-label="Status"><?= !empty($s['is_finished']) ? '<span class="badge badge-grey">Finished</span>' : status_badge($s['schedule_status']) ?></td>
      <td data-label="Confirmed"><?= confirm_badge($s['admin_confirmed'] ?? 0) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
