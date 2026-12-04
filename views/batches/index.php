<div class="page-head">
  <h1>Bulk uploads</h1>
  <?php if (\App\Core\Auth::canBook()): ?><a class="btn btn-primary" href="<?= url('batches/upload') ?>">+ Bulk upload</a><?php endif; ?>
</div>
<?php if (empty($batches)): ?>
  <p class="muted">No bulk uploads yet.<?php if (\App\Core\Auth::canBook()): ?> <a href="<?= url('batches/upload') ?>">Upload a faculty loading form</a> to create a whole lecture load at once.<?php endif; ?></p>
<?php else: ?>
<table class="table card">
  <thead><tr><th>File</th><th>Instructor</th><th>Uploaded by</th><th class="nowrap">Uploaded</th><th>Schedules</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($batches as $b): ?>
    <tr>
      <td data-label="File"><?= e($b['source_filename']) ?></td>
      <td data-label="Instructor"><?= e($b['instructor_name'] ?? '—') ?></td>
      <td data-label="Uploaded by"><?= e($b['uploader_name']) ?></td>
      <td data-label="Uploaded" class="nowrap"><?= e(date('M j, Y', strtotime($b['created_at']))) ?></td>
      <td data-label="Schedules"><?= (int) $b['schedule_count'] ?></td>
      <td><a class="btn btn-small" href="<?= url('batches/' . (int) $b['batch_id']) ?>">View</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?= pagination_links($pagination ?? []) ?>
<?php endif; ?>
