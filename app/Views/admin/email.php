<?php use App\Core\Config; use App\Core\Csrf; use App\Core\View; $e = [View::class, 'e']; ?>
<p class="crumbs"><a href="/admin">Admin</a> › Email</p>
<div class="pagehead"><div><h1>Email</h1><p class="muted">Care Core emails three things: an invitation to choose a password, a link for a forgotten password, and a note when a password has changed.</p></div></div>
<section class="section card" style="max-width:44rem">
<?php if ($set): ?>
  <h2>Email is switched on</h2>
  <p>Messages are sent from <strong><?= $e($from) ?></strong>. Invitations are emailed to the person, and the sign-in page offers <strong>Forgotten your password?</strong></p>
  <form method="post" action="/admin/email/test"><?= Csrf::field() ?><button class="btn btn-primary" type="submit">Send me a test message</button></form>
  <p class="muted small" style="margin-top:.75rem">“Accepted” below means our mail server took the message. It cannot tell us whether it reached an inbox or went to junk, so check the test yourself.</p>
<?php elseif (Config::demo()): ?>
  <h2>Email is switched off in the demonstration</h2>
  <p>The people here are invented, so nothing is ever sent. Invitation links are shown on screen instead. In your own installation, invitations and password links are emailed.</p>
<?php else: ?>
  <h2>Email is not set up</h2>
  <p>Until it is, invitation links are shown on screen for you to pass on, and a forgotten password needs a new invitation from an administrator.</p>
  <p>Whoever hosts Care Core switches it on by adding the mail server's details to the settings file. See <a href="/docs/email">Email</a>.</p>
<?php endif; ?>
</section>
<section class="section">
  <h2>Sent in this organisation</h2>
  <?php if (!$log): ?><p class="muted">Nothing has been sent yet.</p><?php else: ?>
  <div class="tablewrap"><table class="list">
    <thead><tr><th>When</th><th>To</th><th>What</th><th>Result</th></tr></thead>
    <tbody>
    <?php foreach ($log as $m): ?>
      <tr><td><?= View::dateTime($m['sent_at']) ?></td><td><?= $e($m['recipient']) ?></td><td><?= $e(ucfirst($m['kind'])) ?></td>
        <td><?php if ($m['ok']): ?><span class="chip chip--staff">Accepted</span><?php else: ?><span class="chip chip--bad">Not sent</span> <span class="small"><?= $e($m['error']) ?></span><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="muted small">The newest 50. The message itself is never kept.</p>
  <?php endif; ?>
</section>
