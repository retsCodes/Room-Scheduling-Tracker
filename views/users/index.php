<h1>Users</h1>
<p class="muted">Admin only. New accounts register as students; change roles here.</p>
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
<?= pagination_links($pagination ?? []) ?>
