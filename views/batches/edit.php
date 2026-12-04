<div class="page-head">
  <div>
    <h1>Edit group: <?= e($batch['source_filename']) ?></h1>
    <p class="muted">Uploaded by <?= e($batch['uploader_name']) ?> · <?= (int) $schedule_count ?> schedule(s) in this group. The change below applies to every schedule in the group.</p>
  </div>
  <a class="btn" href="<?= url('batches/' . (int) $batch['batch_id']) ?>">Back to group</a>
</div>
<form method="post" action="<?= url('batches/' . (int) $batch['batch_id']) ?>" class="card form">
  <?= csrf_field() ?>
  <label>Instructor name (optional)
    <input type="text" name="instructor_name" maxlength="255" value="<?= e($batch['instructor_name'] ?? '') ?>" placeholder="e.g. MS. ABANILLA">
    <span class="muted">Shown as the organizer instead of account names, on the group and on every schedule in it.</span>
  </label>
  <?php if (!empty($showOrganizerFields)): ?>
  <div class="tag-picker" id="organizer-picker">
    <span class="tag-picker-label">Instructor accounts (optional)</span>
    <p class="muted">These accounts can manage every schedule in this group, like its creator. Type to search, pick an account to add it as a tag.</p>
    <?php $orgById = []; foreach ($organizerUsers ?? [] as $ou) { $orgById[(int) $ou['user_id']] = $ou; } ?>
    <div class="tag-list" id="organizer-tags">
      <?php foreach ($organizerIds ?? [] as $oid): ?>
        <?php $ou = $orgById[(int) $oid] ?? null; if (!$ou) continue; ?>
        <span class="tag" data-user-id="<?= (int) $ou['user_id'] ?>"><?= e($ou['username']) ?> (<?= e(role_label($ou['role'])) ?>)<button type="button" class="tag-remove" aria-label="Remove <?= e($ou['username']) ?>">×</button><input type="hidden" name="organizer_ids[]" value="<?= (int) $ou['user_id'] ?>"></span>
      <?php endforeach; ?>
    </div>
    <input type="text" id="organizer-search" placeholder="Type an account name…" autocomplete="off">
    <div class="tag-dropdown" id="organizer-dropdown" hidden></div>
    <script type="application/json" id="organizer-users-json"><?= json_encode(array_map(fn ($u) => ['id' => (int) $u['user_id'], 'username' => $u['username'], 'role' => role_label($u['role'])], $organizerUsers ?? []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
  </div>
  <?php else: ?>
  <p class="muted">Instructor accounts need migration 006 (the organizer_text column and the tblScheduleOrganizers table) — run it to pick accounts here. The instructor name above still saves.</p>
  <?php endif; ?>
  <div>
    <button class="btn btn-primary" type="submit">Save group</button>
    <a class="btn" href="<?= url('batches/' . (int) $batch['batch_id']) ?>">Cancel</a>
  </div>
</form>
