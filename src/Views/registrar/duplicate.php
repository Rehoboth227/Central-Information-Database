<?php /** @var array $cand @var array $a @var array $b @var ?string $error */
$rows = ['NIN' => 'nin', 'First name' => 'first_name', 'Middle name' => 'middle_name', 'Last name' => 'last_name', 'Date of birth' => 'date_of_birth', 'Sex' => 'sex',
    'Born in' => 'birth_state', 'Territory' => 'home_node', 'LGA' => 'lga', 'Street' => 'street', 'Phone' => 'phone', 'Fingerprint record' => 'biometric_ref', 'Linked BVNs' => 'bvns', 'Status' => 'status'];
$fmt = fn (string $k, mixed $v): string => match (true) {
    $v === null || $v === '' => '–',
    $k === 'sex' => $v === 'M' ? 'Male' : 'Female',
    $k === 'home_node' => strtoupper((string) $v),
    default => (string) $v,
};
?>
<p><a href="/registrar/duplicates">← Possible duplicates</a></p>
<h1>Possible duplicate #<?= $e($cand['id']) ?></h1>
<p class="lead"><?= $e($cand['match_score']) ?>% match · <?= $e($cand['reason']) ?></p>
<?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
<div class="table-scroll">
<table class="compare">
  <thead><tr><th scope="col"></th><th scope="col">Record A</th><th scope="col">Record B</th></tr></thead>
  <tbody>
    <?php foreach ($rows as $label => $k): $same = (string) $a[$k] === (string) $b[$k]; ?>
      <tr class="<?= $same ? '' : 'diff' ?>"><th scope="row"><?= $e($label) ?></th><td><?= $e($fmt($k, $a[$k])) ?></td><td><?= $e($fmt($k, $b[$k])) ?></td></tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
<p class="hint">Rows that differ are highlighted.</p>

<?php if ($cand['status'] !== 'OPEN'): ?>
  <p class="banner good">Already decided: <?= $e(str_replace('_', ' ', strtolower($cand['status']))) ?> by <?= $e($cand['reviewed_by']) ?>.</p>
<?php else: ?>
<form method="post" class="form card">
  <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
  <fieldset>
    <legend>Decision</legend>
    <label class="choice"><input type="radio" name="decision" value="CONFIRMED_DUPLICATE" required> Same person — keep one record and retire the other</label>
    <div class="indent">
      <label class="choice"><input type="radio" name="master" value="<?= $e($a['id']) ?>"> Keep record A (<?= $e($a['nin']) ?>)</label>
      <label class="choice"><input type="radio" name="master" value="<?= $e($b['id']) ?>"> Keep record B (<?= $e($b['nin']) ?>)</label>
    </div>
    <label class="choice"><input type="radio" name="decision" value="NOT_DUPLICATE"> Different people — keep both records</label>
  </fieldset>
  <label>How you checked <span class="hint">For example: fingerprints re-taken at Ikeja centre, both NIN slips seen</span>
    <textarea name="evidence" required minlength="5" rows="2"></textarea>
  </label>
  <button class="primary">Record decision</button>
</form>
<?php endif; ?>
