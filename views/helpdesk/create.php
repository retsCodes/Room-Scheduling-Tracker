<h1>Message the admin</h1>
<p class="muted">Ask about a schedule, report a problem with a room, or anything else — the admins get a notification as soon as you send it.</p>
<form method="post" action="<?= url('helpdesk') ?>" class="form card">
  <?= csrf_field() ?>
  <label>Subject <input type="text" name="subject" required maxlength="150"></label>
  <label>Message <textarea name="message" rows="6" required></textarea></label>
  <button class="btn btn-primary" type="submit">Send message</button>
  <a class="btn" href="<?= url('helpdesk') ?>">Cancel</a>
</form>
