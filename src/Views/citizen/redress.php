<?php /** @var array $requests @var ?string $error @var array $old */ ?>
<p><a href="/me"><?= $t('id.back') ?></a></p>
<h1><?= $t('redress.title') ?></h1>
<p class="lead"><?= $t('redress.lead') ?></p>
<?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
<form method="post" class="form card">
  <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
  <label><?= $t('redress.statement') ?> <textarea name="statement" rows="4" required minlength="20"><?= $e($old['statement'] ?? '') ?></textarea></label>
  <label><?= $t('redress.ref') ?> <span class="hint"><?= $t('redress.ref_hint') ?></span>
    <input name="justice_reference" maxlength="80" value="<?= $e($old['justice_reference'] ?? '') ?>"></label>
  <button class="primary"><?= $t('redress.send') ?></button>
</form>
<?php if ($requests): ?>
  <h2><?= $t('redress.yours') ?></h2>
  <div class="table-scroll"><table class="list">
    <thead><tr><th scope="col"><?= $t('redress.col.sent') ?></th><th scope="col"><?= $t('redress.col.status') ?></th><th scope="col"><?= $t('redress.col.note') ?></th></tr></thead>
    <tbody>
      <?php foreach ($requests as $r): ?>
        <tr><td><?= $e(substr($r['submitted_at'], 0, 10)) ?></td><td><?= $t('redress.' . $r['status']) ?></td><td><?= $e($r['decision_note'] ?? '') ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
<?php endif; ?>
