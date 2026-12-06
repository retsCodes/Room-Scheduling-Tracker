<?php
/**
 * Variables passed in by UserController::index() via view(), which
 * extract()s them — Intelephense can't see that, so declare them here
 * to clear the "undefined variable" warnings (the page works fine).
 *
 * @var array<int, array<string, mixed>> $users
 * @var string[] $sections
 * @var string[] $orgs
 * @var array<string, string> $filters
 * @var array<string, mixed> $pagination
 */
?>
<h1>Users</h1>
<p class="muted">Admin only. New accounts register as students; change roles here.</p>
<form method="get" action="<?= url('users') ?>" class="card form">
  <div class="grid-2">
    <label>Search <input type="search" name="search" value="<?= e($filters['search'] ?? '') ?>"></label>
    <label>Role
      <select name="role">
        <option value="">All roles</option>
        <?php foreach (\App\Models\User::ROLES as $r): ?>
          <option value="<?= e($r) ?>" <?= ($filters['role'] ?? '') === $r ? 'selected' : '' ?>><?= e(role_label($r)) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Section
      <select name="section">
        <option value="">All sections</option>
        <?php foreach ($sections as $sec): ?>
          <option <?= ($filters['section'] ?? '') === $sec ? 'selected' : '' ?>><?= e($sec) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Organization
      <select name="org_name">
        <option value="">All organizations</option>
        <?php foreach ($orgs as $org): ?>
          <option <?= ($filters['org_name'] ?? '') === $org ? 'selected' : '' ?>><?= e($org) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <button class="btn btn-primary" type="submit">Filter</button>
    <?php if ($filters !== []): ?><a class="btn" href="<?= url('users') ?>">Clear</a><?php endif; ?>
  </div>
</form>
<?php if (empty($users)): ?>
  <p class="muted">No users match.</p>
<?php else: ?>
<table class="table card">
  <thead><tr><th>Picture</th><th>Username</th><th>Email</th><th>Role</th><th>Section</th><th>Organization</th><th>Phone</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($users as $u): ?>
    <tr>
      <td data-label="Picture"><span class="avatar-sm"><?php if (!empty($u['profile_img'])): ?><img src="<?= e(img_url($u['profile_img'])) ?>" alt="Profile picture of <?= e($u['username']) ?>"><?php else: ?><span class="avatar-silhouette">👤</span><?php endif; ?></span></td>
      <td data-label="Username"><?= e($u['username']) ?></td>
      <td data-label="Email"><?= e($u['email']) ?></td>
      <td data-label="Role"><?= e(role_label($u['role'])) ?></td>
      <td data-label="Section"><?= e($u['section'] ?? '') ?></td>
      <td data-label="Organization"><?= e($u['org_name'] ?? '') ?></td>
      <td data-label="Phone"><?= e($u['phone_number'] ?? '') ?></td>
      <td><a class="btn btn-small" href="<?= url('users/' . (int) $u['user_id']) ?>">View</a> <a class="btn btn-small" href="<?= url('users/' . (int) $u['user_id'] . '/edit') ?>">Edit</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<?= pagination_links($pagination ?? []) ?>
