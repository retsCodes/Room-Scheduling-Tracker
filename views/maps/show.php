<div class="page-head">
  <div>
    <h1>🗺️ <?= e($map['map_name']) ?></h1>
  </div>
  <div>
    <?php if (\App\Core\Auth::isAdminMode()): ?>
      <a class="btn" href="<?= url('maps/' . (int) $map['map_id'] . '/editor') ?>">✏️ Edit map layout</a>
      <a class="btn" href="<?= url('maps/' . (int) $map['map_id'] . '/edit') ?>">Edit map</a>
    <?php endif; ?>
  </div>
</div>

<?php $show_editor_link = true; require __DIR__ . '/_interactive_map.php'; ?>
