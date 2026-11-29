<?php use App\Core\Csrf; use App\Core\View; ?>
<section class="login card">
  <h1>Choose a new password</h1>
  <?php if ($error): ?><div class="alert alert-error" role="alert"><?= View::e($error) ?></div><?php endif; ?>
  <?php if ($email): ?>
  <p>For <strong><?= View::e($email) ?></strong>. Use at least 10 characters: a few words together is stronger than a short complicated one.</p>
  <form method="post">
    <?= Csrf::field() ?>
    <div class="form-group"><label for="password">New password</label><input id="password" name="password" type="password" required minlength="10" autocomplete="new-password" autofocus></div>
    <div class="form-group"><label for="password2">New password again</label><input id="password2" name="password2" type="password" required minlength="10" autocomplete="new-password"></div>
    <button class="btn btn-primary" type="submit">Set new password</button>
  </form>
  <p class="muted small" style="margin-top:1rem">Anywhere else you are signed in to Care Core will be signed out.</p>
  <?php else: ?><p><a class="btn btn-primary" href="/forgot">Ask for a new link</a> <a class="btn btn-secondary" href="/login">Back to sign in</a></p><?php endif; ?>
</section>
