<h1>Backup &amp; Restore</h1>
<p class="muted">Admin only. A backup is one file with everything in the system — users, maps, rooms, schedules, bulk groups, exceptions, occurrences and notifications. Download one regularly and keep a copy somewhere safe; if anything goes wrong, restore it here.</p>

<div class="grid-2">
  <section class="card">
    <h2>Export a backup</h2>
    <p>Downloads a <code>.json</code> file with the whole database as it is right now.</p>
    <table class="table">
      <thead><tr><th>What</th><th>Rows</th></tr></thead>
      <tbody>
      <?php foreach ($counts as $table => $n): ?>
        <tr><td data-label="What"><?= e(\App\Services\BackupService::LABELS[$table] ?? $table) ?></td><td data-label="Rows"><?= (int) $n ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <a class="btn btn-primary" href="<?= url('admin/backup/export') ?>">⬇ Download backup</a>
    <p class="muted">Room and profile photos are files under <code>uploads/</code>, not database rows, so they are not in the backup — copy that folder too if the photos matter.</p>
  </section>

  <section class="card">
    <h2>Import a backup</h2>
    <p><strong>This replaces everything.</strong> All current users, maps, rooms, schedules and notifications are deleted and replaced with the backup's data. If anything in the file is wrong, nothing is changed at all. Export a backup first if you are not sure.</p>
    <p class="muted">Your login keeps working through a restore (sessions are not part of a backup). Restore a backup made on this same system — a backup from another system may not have your admin account in it, so log in with an account from that backup afterwards.</p>
    <form method="post" action="<?= url('admin/backup/import') ?>" enctype="multipart/form-data" class="form">
      <?= csrf_field() ?>
      <label>Backup file (.json, under 2 MB) <input type="file" name="backup" accept=".json,application/json" required></label>
      <label style="font-weight:400"><input type="checkbox" name="confirm_restore" value="1" required> I understand this will replace ALL current data with the backup.</label>
      <button class="btn btn-danger" type="submit">Restore backup</button>
    </form>
  </section>
</div>
