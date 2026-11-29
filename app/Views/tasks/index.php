<?php use App\Core\Clock; use App\Core\Csrf; use App\Core\View; $e = [View::class, 'e']; $today = Clock::today(); ?>
<div class="pagehead"><div><p class="eyebrow">Work to do</p><h1>Tasks</h1><p class="muted">Onboarding, role changes and offboarding create these automatically.</p></div></div>
<div class="tablewrap"><table class="list stack" role="table">
  <thead role="rowgroup"><tr role="row"><th role="columnheader">Task</th><th role="columnheader">About</th><th role="columnheader">Due</th><th role="columnheader"><span class="sr">Actions</span></th></tr></thead>
  <tbody role="rowgroup">
  <?php foreach ($tasks as $t): ?>
    <tr role="row">
      <td role="cell" class="stack-title"><?= $e($t['title']) ?><?= $t['description'] ? '<br><span class="muted small">' . $e($t['description']) . '</span>' : '' ?> <span class="chip"><?= $e($t['kind']) ?></span></td>
      <td role="cell" data-label="About"><span><a href="/people/<?= $e($t['person_uuid']) ?>"><?= $e($t['first_name'] . ' ' . $t['last_name']) ?></a></span></td>
      <td role="cell" class="nowrap" data-label="Due"><span><?= $t['due_date'] ? View::date($t['due_date']) . ($t['due_date'] < $today ? ' <span class="chip chip--bad">Overdue</span>' : '') : '—' ?></span></td>
      <td role="cell" class="right"><form method="post" action="/tasks/<?= $e($t['uuid']) ?>" class="row-actions"><?= Csrf::field() ?><input type="hidden" name="back" value="/tasks"><button class="btn btn-primary" name="status" value="done" type="submit">Done</button><button class="btn btn-secondary" name="status" value="skipped" type="submit">Skip</button></form></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$tasks): ?><tr class="empty-row" role="row"><td role="cell" colspan="4">Nothing to do. Nice.</td></tr><?php endif; ?>
  </tbody>
</table></div>
