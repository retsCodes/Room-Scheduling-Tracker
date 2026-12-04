<div class="page-head">
  <h1><?= e($user['username']) ?></h1>
  <div>
    <a class="btn" href="<?= url('users/' . (int) $user['user_id'] . '/edit') ?>">Edit</a>
    <a class="btn" href="<?= url('users') ?>">Back to Users</a>
  </div>
</div>
<div class="card">
  <div class="avatar">
    <?php if (!empty($user['profile_img'])): ?>
      <img src="<?= e(img_url($user['profile_img'])) ?>" alt="Profile picture">
    <?php else: ?>
      <span class="avatar-silhouette">👤</span>
    <?php endif; ?>
  </div>
  <p><strong>Username:</strong> <?= e($user['username']) ?></p>
  <p><strong>Email:</strong> <?= e($user['email']) ?></p>
  <p><strong>Role:</strong> <?= e(role_label($user['role'])) ?></p>
  <p><strong>Section:</strong> <?= e($user['section'] ?? '') ?></p>
  <p><strong>Organization:</strong> <?= e($user['org_name'] ?? '') ?></p>
  <p><strong>Phone:</strong> <?= e($user['phone_number'] ?? '') ?></p>
  <?php if ($user['role'] === 'admin'): ?>
  <p class="muted">Admin accounts cannot be deleted.</p>
  <?php endif; ?>
</div>

<h2>Schedules handled by <?= e($user['username']) ?></h2>
<?php require __DIR__ . '/../schedules/_handled_table.php'; ?>
