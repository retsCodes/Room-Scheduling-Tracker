<div class="page-head">
  <h1>Bulk upload schedules</h1>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap"><a class="btn" href="<?= url('batches/template') ?>">⬇ Download blank template (.xlsx)</a><a class="btn" href="<?= url('batches') ?>">All uploads</a></div>
</div>
<form method="post" action="<?= url('batches/upload') ?>" enctype="multipart/form-data" class="card form">
  <?= csrf_field() ?>
  <label>Faculty loading form (.xlsx)
    <input type="file" name="excel" accept=".xlsx" required>
    <span class="muted">The weekly timetable grid (TIME + MON–SAT columns, cells like "COMP FUND - SLAB2") and the summary table below it (subject code, section, description). Credit hours and the other columns are ignored — only instructor, subject, days, time and room are used.</span>
  </label>
  <p class="muted">After uploading you get a preview of exactly what will be created, and what could not be read, before anything is saved. Every schedule from one file is grouped together, so the group can be viewed, edited and deleted as one.</p>
  <p class="muted">Rooms in the file must already exist in the system — import the floor map for them first, or rows for missing rooms are skipped in the preview.</p>
  <button class="btn btn-primary" type="submit">Upload and preview</button>
</form>
