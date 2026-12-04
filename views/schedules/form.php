<h1><?= $schedule ? 'Edit schedule' : 'New schedule' ?></h1>
<form method="post" action="<?= $schedule ? url('schedules/' . (int) $schedule['schedule_id']) : url('schedules') ?>" class="card form">
  <?= csrf_field() ?>
  <?php if (!empty($batch)): ?>
  <input type="hidden" name="batch_id" value="<?= (int) $batch['batch_id'] ?>">
  <p class="muted">Adding to the upload group "<?= e($batch['source_filename']) ?>" — this schedule will be part of that group.</p>
  <?php endif; ?>
  <label>Title
    <input type="text" name="schedule_title" required maxlength="150" value="<?= e($schedule['schedule_title'] ?? '') ?>">
  </label>
  <label>Description (optional)
    <textarea name="schedule_description" rows="2"><?= e($schedule['schedule_description'] ?? '') ?></textarea>
  </label>
  <label>Section (optional)
    <input type="text" name="section" maxlength="100" value="<?= e($schedule['section'] ?? '') ?>">
  </label>
  <?php if (!empty($showOrganizerFields) && \App\Core\Auth::isAdminMode()): ?>
  <label>Organizer name (optional)
    <input type="text" name="organizer_text" maxlength="255" value="<?= e($schedule['organizer_text'] ?? '') ?>">
    <span class="muted">Shown as the organizer instead of account names.</span>
  </label>
  <div class="tag-picker" id="organizer-picker">
    <span class="tag-picker-label">Organizer accounts (optional)</span>
    <p class="muted">These accounts can manage this schedule, like its creator. Type to search, pick an account to add it as a tag.</p>
    <?php $orgById = []; foreach ($organizerUsers ?? [] as $ou) { $orgById[(int) $ou['user_id']] = $ou; } ?>
    <div class="tag-list" id="organizer-tags">
      <?php foreach ($organizerIds ?? [] as $oid): ?>
        <?php $ou = $orgById[(int) $oid] ?? null; if (!$ou) continue; ?>
        <span class="tag" data-user-id="<?= (int) $ou['user_id'] ?>"><?= e($ou['username']) ?> (<?= e(role_label($ou['role'])) ?>)<button type="button" class="tag-remove" aria-label="Remove <?= e($ou['username']) ?>">×</button><input type="hidden" name="organizer_ids[]" value="<?= (int) $ou['user_id'] ?>"></span>
      <?php endforeach; ?>
    </div>
    <input type="text" id="organizer-search" autocomplete="off">
    <div class="tag-dropdown" id="organizer-dropdown" hidden></div>
    <script type="application/json" id="organizer-users-json"><?= json_encode(array_map(fn ($u) => ['id' => (int) $u['user_id'], 'username' => $u['username'], 'role' => role_label($u['role'])], $organizerUsers ?? []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
  </div>
  <?php endif; ?>
  <?php $selectedRoomId = (int) ($schedule['room_id'] ?? $prefill['room_id'] ?? 0);
  $selectedRoomLabel = '';
  foreach ($rooms as $r) { if ((int) $r['room_id'] === $selectedRoomId) { $selectedRoomLabel = $r['room_name'] . ' - ' . $r['map_name']; break; } } ?>
  <div class="tag-picker" id="room-picker">
    <span class="tag-picker-label">Room</span>
    <input type="hidden" name="room_id" id="room-id" value="<?= $selectedRoomId ?>">
    <input type="text" id="room-search" autocomplete="off" placeholder="Type a room name…" value="<?= e($selectedRoomLabel) ?>">
    <div class="tag-dropdown" id="room-dropdown" hidden></div>
    <script type="application/json" id="rooms-json"><?= json_encode(array_map(fn ($r) => ['id' => (int) $r['room_id'], 'label' => $r['room_name'] . ' - ' . $r['map_name']], $rooms), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <noscript>
      <select name="room_id" required>
        <?php foreach ($rooms as $r): ?>
          <option value="<?= (int) $r['room_id'] ?>" <?= $selectedRoomId === (int) $r['room_id'] ? 'selected' : '' ?>><?= e($r['room_name']) ?> - <?= e($r['map_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </noscript>
  </div>
  <label>Recurrence
    <select name="recurrence_type" id="recurrence_type">
      <?php foreach (['one_time' => 'One time', 'daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'] as $v => $label): ?>
        <option value="<?= $v ?>" <?= ($schedule['recurrence_type'] ?? 'one_time') === $v ? 'selected' : '' ?>><?= $label ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <fieldset id="weekdays" class="weekdays">
    <legend>Weekdays (weekly only)</legend>
    <?php for ($d = 1; $d <= 7; $d++): ?>
      <div class="form-check form-check-inline">
        <input class="form-check-input" type="checkbox" name="days[]" id="day-<?= $d ?>" value="<?= $d ?>" <?= in_array($d, $schedule['days'] ?? [], true) ? 'checked' : '' ?>>
        <label class="form-check-label" for="day-<?= $d ?>"><?= day_name($d) ?></label>
      </div>
    <?php endfor; ?>
  </fieldset>
  <div class="grid-2">
    <label>Start date <input type="date" name="start_date" required value="<?= e($schedule['start_date'] ?? $prefill['start_date'] ?? date('Y-m-d')) ?>"></label>
    <label>End date <input type="date" name="end_date" value="<?= e($schedule['end_date'] ?? '') ?>"> <span class="muted">Required for recurring schedules; leave blank for one-time.</span></label>
    <label>Start time <input type="time" name="start_time" required value="<?= e(substr($schedule['start_time'] ?? ($prefill['start_time'] ?? '09:00') . ':00', 0, 5)) ?>"></label>
    <label>End time <input type="time" name="end_time" required value="<?= e(substr($schedule['end_time'] ?? ($prefill['end_time'] ?? '10:00') . ':00', 0, 5)) ?>"></label>
  </div>
  <?php if ($schedule): ?>
  <label>Status
    <select name="schedule_status">
      <?php foreach (['active','cancelled','archived'] as $s): ?>
        <option <?= ($schedule['schedule_status'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <?php endif; ?>
  <button class="btn btn-primary" type="submit"><?= $schedule ? 'Save changes' : 'Create schedule' ?></button>
  <a class="btn" href="<?= url('schedules') ?>">Cancel</a>
</form>
