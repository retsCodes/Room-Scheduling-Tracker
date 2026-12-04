<div class="page-head">
  <h1>Upload: <?= e($batch['source_filename']) ?></h1>
  <a class="btn" href="<?= url('batches') ?>">All uploads</a>
</div>
<div class="card">
  <p><strong>Instructor:</strong> <?= e($batch['instructor_name'] ?? '—') ?></p>
  <p><strong>Uploaded by:</strong> <?= e($batch['uploader_name']) ?> on <?= e(date('M j, Y', strtotime($batch['created_at']))) ?></p>
  <p><strong>Schedules in this group:</strong> <?= count($schedules) ?></p>
</div>
<div class="page-head">
  <h2>Schedules in this group</h2>
  <?php if ($canManage): ?><a class="btn btn-primary" href="<?= url('schedules/create?batch_id=' . (int) $batch['batch_id']) ?>">+ Add schedule</a><?php endif; ?>
</div>
<?php if (empty($schedules)): ?>
  <p class="muted">This group has no schedules left.<?php if ($canManage): ?> <a href="<?= url('schedules/create?batch_id=' . (int) $batch['batch_id']) ?>">Add one</a>, or delete the empty group below.<?php endif; ?></p>
<?php else: ?>
<table class="table card">
  <thead><tr><th>Title</th><th>Room</th><th class="nowrap">Days</th><th class="nowrap">Time</th><th>Section</th><th>Organizer</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($schedules as $s): ?>
    <tr>
      <td data-label="Title"><a href="<?= url('schedules/' . (int) $s['schedule_id']) ?>"><?= e($s['schedule_title']) ?></a><?php if (!empty($s['section'])): ?> <span class="badge badge-blue"><?= e($s['section']) ?></span><?php endif; ?></td>
      <td data-label="Room"><?= e($s['room_name']) ?></td>
      <td data-label="Days" class="nowrap"><?= e(implode(', ', array_map(fn ($d) => ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'][$d - 1], $s['days'] ?? []))) ?></td>
      <td data-label="Time" class="nowrap"><?= e($s['start_time']) ?>–<?= e($s['end_time']) ?></td>
      <td data-label="Section"><?= e($s['section'] ?? '—') ?></td>
      <td data-label="Organizer"><?= e($s['display_organizer'] ?? $s['organizer_name']) ?></td>
      <td>
        <?php if (!empty($canEdit[(int) $s['schedule_id']])): ?><a class="btn btn-small" href="<?= url('schedules/' . (int) $s['schedule_id'] . '/edit') ?>">Edit</a><?php endif; ?>
        <?php if ($canManage): ?>
        <form method="post" action="<?= url('batches/' . (int) $batch['batch_id'] . '/remove/' . (int) $s['schedule_id']) ?>" data-confirm="Remove this schedule from the group? The schedule itself will be kept." style="display:inline">
          <?= csrf_field() ?>
          <button class="btn btn-small" type="submit">Remove</button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<?php if ($canManage): ?>
<form method="post" action="<?= url('batches/' . (int) $batch['batch_id'] . '/delete') ?>" data-confirm="Delete this whole group and all <?= count($schedules) ?> schedule(s) in it? This cannot be undone." class="card form danger-zone">
  <?= csrf_field() ?>
  <button class="btn btn-danger" type="submit">Delete entire group</button>
</form>
<?php endif; ?>
