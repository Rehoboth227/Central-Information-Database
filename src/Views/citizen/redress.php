<?php /** @var array $requests @var ?string $error @var array $old */ ?>
<p><a href="/me">← Your record</a></p>
<h1>Ask the court to lift a travel restriction</h1>
<p class="lead">If you were stopped at a border and the case against you has been resolved, the court can lift any restriction. You do not need to know which agency set it.</p>
<?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
<form method="post" class="form card">
  <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
  <label>What happened, and how was the case resolved? <textarea name="statement" rows="4" required minlength="20"><?= $e($old['statement'] ?? '') ?></textarea></label>
  <label>Justice Department or court reference <span class="hint">strongly recommended, for example a discharge or acquittal reference</span>
    <input name="justice_reference" maxlength="80" value="<?= $e($old['justice_reference'] ?? '') ?>"></label>
  <button class="primary">Send to the court</button>
</form>
<?php if ($requests): ?>
  <h2>Your requests</h2>
  <div class="table-scroll"><table class="list">
    <thead><tr><th scope="col">Sent</th><th scope="col">Status</th><th scope="col">Court's note</th></tr></thead>
    <tbody>
      <?php foreach ($requests as $r): ?>
        <tr><td><?= $e(substr($r['submitted_at'], 0, 10)) ?></td>
          <td><?= $e(['SUBMITTED' => 'Waiting for the court', 'UNDER_REVIEW' => 'Being reviewed', 'GRANTED' => 'Granted — restrictions lifted', 'REFUSED' => 'Refused'][$r['status']]) ?></td>
          <td><?= $e($r['decision_note'] ?? '') ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
<?php endif; ?>
