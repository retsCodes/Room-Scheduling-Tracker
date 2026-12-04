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
<?php
$missing = array_values(array_filter($preview['skipped'] ?? [], fn ($s) => ($s['kind'] ?? '') === 'missing_room'));
$remappable = count($missing);
$missingRooms = [];
foreach ($missing as $s) {
    $missingRooms[(string) $s['room_name']] = ($missingRooms[(string) $s['room_name']] ?? 0) + 1;
}
$canCreate = !empty($preview['rows']) || $remappable > 0;
?>
<?php if (!empty($missingRooms)): ?>
<div class="card" style="border-color:#fca5a5;background:#fef2f2">
  <p><strong>Rooms not found: <?= e(implode(', ', array_map(fn ($name, $n) => $name . ' (' . $n . ' row' . ($n > 1 ? 's' : '') . ')', array_keys($missingRooms), array_values($missingRooms)))) ?></strong></p>
  <p class="muted">The rows below were skipped because those rooms do not exist in the system yet. Pick an existing room for a row to create it now, or create the missing rooms (import the floor maps) and retry the rows later from the group page — they are kept with the group when you confirm.</p>
</div>
<?php endif; ?>
<?php if (!empty($preview['rows'])): ?>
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
<?php endif; ?>
<?php if ($canCreate): ?><form method="post" action="<?= url('batches/confirm') ?>">
  <?= csrf_field() ?>
<?php endif; ?>
<?php if (!empty($preview['skipped'])): ?>
<h2><?= count($preview['skipped']) ?> row(s) skipped</h2>
<table class="table card">
  <thead><tr><th>Schedule</th><th class="nowrap">Days</th><th class="nowrap">Time</th><th>Room in file</th><th>Reason</th><?php if ($remappable > 0): ?><th>Use room instead</th><?php endif; ?></tr></thead>
  <tbody>
  <?php foreach ($preview['skipped'] as $i => $s): ?>
    <tr>
      <td data-label="Schedule"><?= e($s['title'] !== '' ? $s['title'] : '—') ?><?php if (!empty($s['section'])): ?> <span class="badge badge-blue"><?= e($s['section']) ?></span><?php endif; ?></td>
      <td data-label="Days" class="nowrap"><?= e($s['days_label'] ?? '—') ?></td>
      <td data-label="Time" class="nowrap"><?= ($s['start_time'] ?? '') !== '' ? e($s['start_time']) . '–' . e($s['end_time']) : '—' ?></td>
      <td data-label="Room in file"><?= e($s['room_name'] !== '' ? $s['room_name'] : '—') ?></td>
      <td data-label="Reason"><?= e($s['reason']) ?></td>
      <?php if ($remappable > 0): ?>
      <td data-label="Use room instead">
        <?php if (($s['kind'] ?? '') === 'missing_room' && $canCreate): ?>
        <select name="remap[<?= (int) $i ?>]">
          <option value="">Keep skipped</option>
          <?php foreach ($rooms as $r): ?>
          <option value="<?= (int) $r['room_id'] ?>"><?= e($r['room_name']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php else: ?>—<?php endif; ?>
      </td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<?php if ($canCreate): ?>
  <?php if (\App\Core\Auth::isAdminMode()): ?>
  <p><label><input type="checkbox" name="confirm_all" value="1" style="width:auto"> Confirm all schedules in this group</label> <span class="muted">(admin — the schedules are confirmed straight away instead of waiting for a per-schedule confirm)</span></p>
  <?php endif; ?>
  <button class="btn btn-primary" type="submit"><?= !empty($preview['rows']) ? 'Create ' . count($preview['rows']) . ' schedule(s)' : 'Create remapped schedule(s)' ?></button>
  <?php if ($remappable > 0): ?><p class="muted">Rows you remap above are created too. Rows left skipped are kept with the group, so you can retry them once their rooms exist.</p><?php endif; ?>
</form>
<?php else: ?>
  <p class="muted">The file was read, but none of its class blocks could be turned into a schedule yet — see the skipped rows above for why.</p>
<?php endif; ?>
