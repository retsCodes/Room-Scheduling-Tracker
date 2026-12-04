<h1>Schedule History</h1>
<form method="get" action="<?= url('occurrences') ?>" class="card form">
  <div class="grid-2">
    <label>From <input type="date" name="from" value="<?= e($from) ?>"></label>
    <label>To <input type="date" name="to" value="<?= e($to) ?>"></label>
  </div>
  <button class="btn btn-primary" type="submit">Show</button>
</form>
<?php if (empty($occurrences)): ?><p class="muted"><?= ($from === '' && $to === '') ? 'No bookings yet.' : 'No bookings in this range.' ?></p>
<?php else: ?>
<table class="table card">
  <thead><tr><th class="nowrap">Date</th><th class="nowrap">Time</th><th>Schedule</th><th class="nowrap">Room</th><th>Organizer</th><th>Status</th></tr></thead>
  <tbody>
    <?php foreach ($occurrences as $occ): ?>
    <tr>
      <td data-label="Date" class="nowrap"><?= e(date('D, M j, Y', strtotime($occ['occurrence_date']))) ?></td>
      <td data-label="Time" class="nowrap"><?= time_12h($occ['start_time']) ?>–<?= time_12h($occ['end_time']) ?></td>
      <td data-label="Schedule"><a href="<?= url('schedules/' . (int) $occ['schedule_id']) ?>"><?= e($occ['schedule_title']) ?></a></td>
      <td data-label="Room" class="nowrap"><?= e($occ['room_name']) ?></td>
      <td data-label="Organizer"><?= e($occ['display_organizer'] ?? $occ['organizer_name']) ?></td>
      <td data-label="Status"><?= status_badge($occ['occurrence_status']) ?></td>
    </tr>
    <?php endforeach; ?>
  </tbody>
</table>
<?= pagination_links($pagination ?? []) ?>
<?php endif; ?>
