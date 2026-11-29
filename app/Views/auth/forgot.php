<?php use App\Core\Csrf; use App\Core\View; ?>
<section class="login card">
<?php if ($state === 'sent'): ?>
  <h1>Check your email</h1>
  <p>If <strong><?= View::e($email) ?></strong> has a Care Core login with a password, we have sent it a link to choose a new one.</p>
  <ul>
    <li>The link works once and lasts 1 hour.</li>
    <li>It can take a few minutes to arrive. Look in junk or spam too.</li>
    <li>Your current password keeps working until you use the link.</li>
  </ul>
  <p class="muted small">Nothing arrived? You may sign in with Microsoft instead, or your login may still be waiting for its invitation: ask an administrator at your organisation.</p>
  <p><a class="btn btn-secondary" href="/login">Back to sign in</a></p>
<?php elseif ($state === 'off'): ?>
  <h1>Forgotten your password</h1>
  <p>Ask an administrator at your organisation for a <strong>new invitation</strong>. They will give you a link to choose a new password.</p>
  <p><a class="btn btn-secondary" href="/login">Back to sign in</a></p>
<?php else: ?>
  <h1>Forgotten your password</h1>
  <p>Enter the email address you sign in with. We will email you a link to choose a new password.</p>
  <form method="post" action="/forgot">
    <?= Csrf::field() ?>
    <div class="form-group"><label for="email">Email address</label><input id="email" name="email" type="email" required autofocus autocomplete="username" value="<?= View::e($email) ?>"></div>
    <button class="btn btn-primary" type="submit">Email me a link</button>
  </form>
  <p class="small" style="margin-top:1rem"><a href="/login">Back to sign in</a></p>
<?php endif; ?>
</section>
