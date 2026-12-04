<div class="page-head">
  <h1>Helpdesk</h1>
  <a class="btn btn-primary" href="<?= url('helpdesk/create') ?>">+ New message</a>
</div>
<p class="muted">Message the admins about a schedule, a room, or anything wrong with the system. They get a notification for every message and reply.</p>
<?php if (empty($tickets)): ?>
  <p class="muted">No messages yet. <a href="<?= url('helpdesk/create') ?>">Send the first one</a>.</p>
<?php else: ?>
<table class="table card">
  <thead><tr><th>Subject</th><?php if ($isAdmin): ?><th>From</th><?php endif; ?><th>Status</th><th>Replies</th><th>Updated</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($tickets as $t): ?>
    <?php $awaiting = $t['status'] === 'open' && ($t['last_reply_role'] === null || $t['last_reply_role'] !== 'admin'); ?>
    <tr>
      <td data-label="Subject"><a href="<?= url('helpdesk/' . (int) $t['ticket_id']) ?>"><?= e($t['subject']) ?></a>
        <?php if ($isAdmin && $awaiting): ?> <span class="badge badge-amber">Awaiting reply</span><?php endif; ?>
        <?php if (!$isAdmin && $t['status'] === 'open' && $t['last_reply_role'] === 'admin'): ?> <span class="badge badge-green">Answered</span><?php endif; ?>
      </td>
      <?php if ($isAdmin): ?><td data-label="From"><?= e($t['username']) ?></td><?php endif; ?>
      <td data-label="Status"><?= $t['status'] === 'open' ? 'Open' : 'Closed' ?></td>
      <td data-label="Replies"><?= (int) $t['replies'] ?></td>
      <td data-label="Updated"><?= e($t['updated_at']) ?></td>
      <td><a class="btn btn-small" href="<?= url('helpdesk/' . (int) $t['ticket_id']) ?>">Open</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<?= pagination_links($pagination ?? []) ?>
