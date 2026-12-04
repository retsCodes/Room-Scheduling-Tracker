<div class="page-head">
  <h1>Preview bulk upload</h1>
  <a class="btn" href="<?= url('batches/upload') ?>">Back to upload</a>
</div>
<div class="card">
  <p><strong>File:</strong> <?= e($preview['filename']) ?></p>
  <p><strong>Organizer:</strong> <?= e($organizer['display']) ?><?php if (!empty($organizer['matched_user'])): ?> (account <?= e($organizer['matched_user']['username']) ?> will be listed as an organizer)<?php endif; ?></p>
  <p><strong>Starts:</strong> <?= e($startDate) ?> (the file's effectivity date; open-ended — set an end date on a schedule to close it)</p>
  <p class="muted">These become weekly recurring schedules. Overlaps with existing bookings are allowed, as usual — an admin confirms which one goes ahead.</p>
</div>
<?php if (empty($preview['rows'])): ?>
  <p class="muted">The file was read, but none of its class blocks could be turned into a schedule yet — see the skipped rows below for why.</p>
  <?php $missing = 0; foreach ($preview['skipped'] as $s) { if (str_contains($s['reason'], 'does not exist in the system')) $missing++; } ?>
  <?php if ($missing > 0): ?>
  <p><strong><?= $missing ?> row(s) were skipped because the room does not exist in the system yet.</strong> Import the floor maps for those rooms first (or create the rooms), then upload the file again — the rest of the file already reads fine.</p>
  <?php endif; ?>
<?php else: ?>
<h2><?= count($preview['rows']) ?> schedule(s) will be created</h2>
<table class="table card">
  <thead><tr><th>Title</th><th>Section</th><th class="nowrap">Days</th><th class="nowrap">Time</th><th>Room</th><th>Note</th></tr></thead>
  <tbody>
  <?php foreach ($preview['rows'] as $row): ?>
    <tr>
      <td data-label="Title"><?= e($row['title']) ?></td>
      <td data-label="Section"><?= e($row['section'] ?? '—') ?></td>
      <td data-label="Days" class="nowrap"><?= e($row['days_label']) ?></td>
      <td data-label="Time" class="nowrap"><?= e($row['start_time']) ?>–<?= e($row['end_time']) ?></td>
      <td data-label="Room"><?= e($row['room_name']) ?></td>
      <td data-label="Note"><?= e($row['section_note'] ?? '') ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<form method="post" action="<?= url('batches/confirm') ?>">
  <?= csrf_field() ?>
  <button class="btn btn-primary" type="submit">Create <?= count($preview['rows']) ?> schedule(s)</button>
</form>
<?php endif; ?>
<?php if (!empty($preview['skipped'])): ?>
<h2><?= count($preview['skipped']) ?> row(s) skipped</h2>
<table class="table card">
  <thead><tr><th>Row</th><th>Reason</th></tr></thead>
  <tbody>
  <?php foreach ($preview['skipped'] as $s): ?>
    <tr>
      <td data-label="Row"><?= e($s['source']) ?></td>
      <td data-label="Reason"><?= e($s['reason']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
