<div class="page-head">
  <h1>Notifications</h1>
  <?php if ($unread > 0): ?>
  <form method="post" action="<?= url('notifications/read-all') ?>" style="display:inline">
    <?= csrf_field() ?>
    <button class="btn" type="submit">Mark all as read</button>
  </form>
  <?php endif; ?>
</div>
<?php if (empty($notifications)): ?>
  <p class="muted">No notifications yet. When something changes about a schedule you handle — or a new schedule arrives for an admin to confirm — it will show up here.</p>
<?php else: ?>
  <?php foreach ($notifications as $n): ?>
  <form method="post" action="<?= url('notifications/' . (int) $n['notification_id'] . '/read') ?>" class="card notif<?= empty($n['is_read']) ? ' notif-unread' : '' ?>" style="margin-bottom:.6rem">
    <?= csrf_field() ?>
    <button type="submit" class="notif-open">
      <span class="notif-title"><?= e($n['title']) ?></span>
      <?php if (!empty($n['body'])): ?><span class="notif-body"><?= e($n['body']) ?></span><?php endif; ?>
      <span class="muted notif-time"><?= e(date('M j, Y g:i A', strtotime($n['created_at']))) ?><?= empty($n['is_read']) ? ' · Unread' : '' ?></span>
    </button>
  </form>
  <?php endforeach; ?>
<?= pagination_links($pagination ?? []) ?>
<?php endif; ?>
