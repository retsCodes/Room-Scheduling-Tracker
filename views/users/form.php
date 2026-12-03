<h1>Edit user - <?= e($user['username']) ?></h1>
<form method="post" action="<?= url('users/' . (int) $user['user_id']) ?>" class="card form">
  <?= csrf_field() ?>
  <label>Username <input type="text" name="username" required value="<?= e($user['username']) ?>"></label>
  <label>Email <input type="email" name="email" required value="<?= e($user['email']) ?>"></label>
  <label>Role
    <select name="role">
      <?php if (!in_array($user['role'], \App\Models\User::ROLES, true)): ?>
        <option value="<?= e($user['role']) ?>" selected><?= e(role_label($user['role'])) ?> (old role - pick a new one)</option>
      <?php endif; ?>
      <?php foreach (\App\Models\User::ROLES as $r): ?>
        <option value="<?= $r ?>" <?= $user['role'] === $r ? 'selected' : '' ?>><?= role_label($r) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Section <input type="text" name="section" value="<?= e($user['section'] ?? '') ?>"></label>
  <label>Organization name <input type="text" name="org_name" value="<?= e($user['org_name'] ?? '') ?>"></label>
  <label>Phone number <input type="tel" name="phone_number" value="<?= e($user['phone_number'] ?? '') ?>"></label>
  <label>New password (leave blank to keep current) <input type="password" name="new_password" minlength="8"></label>
  <button class="btn btn-primary" type="submit">Save changes</button>
  <a class="btn" href="<?= url('users') ?>">Cancel</a>
</form>
<?php if ($user['role'] === 'admin'): ?>
<p class="muted">Admin accounts cannot be deleted.</p>
<?php else: ?>
<form method="post" action="<?= url('users/' . (int) $user['user_id'] . '/delete') ?>" class="card form danger-zone" data-confirm="Delete this user?">
  <?= csrf_field() ?><button class="btn btn-danger" type="submit">Delete user</button>
</form>
<?php endif; ?>
