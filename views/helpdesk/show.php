<div class="page-head">
  <h1><?= e($ticket['subject']) ?></h1>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <?php if ($ticket['status'] === 'open'): ?>
    <form method="post" action="<?= url('helpdesk/' . (int) $ticket['ticket_id'] . '/close') ?>" class="inline-form"><?= csrf_field() ?><button class="btn" type="submit">Close ticket</button></form>
    <?php else: ?>
    <form method="post" action="<?= url('helpdesk/' . (int) $ticket['ticket_id'] . '/reopen') ?>" class="inline-form"><?= csrf_field() ?><button class="btn" type="submit">Reopen ticket</button></form>
    <?php endif; ?>
    <a class="btn" href="<?= url('helpdesk') ?>">Back to Helpdesk</a>
  </div>
</div>
<p class="muted">From <?= e($ticket['username']) ?> · <?= e($ticket['created_at']) ?> · <?= $ticket['status'] === 'open' ? 'Open' : 'Closed' ?></p>

<section class="card">
  <p style="white-space:pre-wrap;margin:0"><?= e($ticket['message']) ?></p>
</section>

<?php foreach ($replies as $r): ?>
<section class="card" style="<?= $r['role'] === 'admin' ? 'border-left:4px solid var(--blue-600)' : '' ?>">
  <p class="muted" style="margin:0 0 .4rem"><strong><?= e($r['username']) ?></strong> <?= $r['role'] === 'admin' ? '(admin)' : '' ?> · <?= e($r['created_at']) ?></p>
  <p style="white-space:pre-wrap;margin:0"><?= e($r['message']) ?></p>
</section>
<?php endforeach; ?>

<section class="card">
  <h2>Reply</h2>
  <form method="post" action="<?= url('helpdesk/' . (int) $ticket['ticket_id'] . '/reply') ?>" class="form">
    <?= csrf_field() ?>
    <label>Message <textarea name="message" rows="4" required></textarea></label>
    <button class="btn btn-primary" type="submit">Send reply</button>
  </form>
  <?php if ($ticket['status'] === 'closed'): ?><p class="muted">Replying reopens this ticket.</p><?php endif; ?>
</section>
