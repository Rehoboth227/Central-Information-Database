<?php /** @var array $item @var ?string $error @var array $old */
$field = $item['field_name'];
$fieldLabel = ['first_name' => 'First name', 'middle_name' => 'Middle name', 'last_name' => 'Last name', 'date_of_birth' => 'Date of birth', 'phone' => 'Phone', 'name_order' => 'Order of first and last name'][$field] ?? $field;
?>
<p><a href="/registrar/mismatches">← Mismatch queue</a></p>
<h1>Mismatch #<?= $e($item['id']) ?>: <?= $e($fieldLabel) ?></h1>
<p class="lead">NIMC and the bank hold different values. Check the person's documents, then record which is right.</p>
<?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>

<div class="grid two">
  <article class="card">
    <h2 class="h3">Person</h2>
    <dl>
      <dt>NIN</dt><dd class="mono"><?= $e($item['pnin']) ?></dd>
      <dt>Name</dt><dd><?= $e(trim($item['first_name'] . ' ' . $item['middle_name'] . ' ' . $item['last_name'])) ?></dd>
      <dt>Born</dt><dd><?= $e($item['date_of_birth']) ?> · <?= $item['sex'] === 'M' ? 'Male' : 'Female' ?></dd>
      <dt>Address</dt><dd><?= $e($item['street'] . ', ' . $item['lga']) ?></dd>
      <dt>Phone</dt><dd><?= $e($item['phone'] ?: '–') ?></dd>
    </dl>
  </article>
  <article class="card">
    <h2 class="h3">The two values</h2>
    <dl>
      <dt>NIMC</dt><dd class="value"><?= $e($item['nimc_value'] ?: '(empty)') ?></dd>
      <dt>Bank (BVN)</dt><dd class="value"><?= $e($item['bvn_value'] ?: '(empty)') ?></dd>
    </dl>
  </article>
</div>

<?php if ($item['status'] !== 'OPEN'): ?>
  <p class="banner good">Already resolved by <?= $e($item['resolved_by']) ?>: <?= $e($item['resolved_value']) ?>.</p>
<?php else: ?>
<form method="post" class="form card">
  <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
  <fieldset>
    <legend>Which value is correct?</legend>
    <label class="choice"><input type="radio" name="resolution" value="NIMC_CORRECT" required <?= ($old['resolution'] ?? '') === 'NIMC_CORRECT' ? 'checked' : '' ?>> NIMC is correct — the bank must fix its record</label>
    <label class="choice"><input type="radio" name="resolution" value="BVN_CORRECT" <?= ($old['resolution'] ?? '') === 'BVN_CORRECT' ? 'checked' : '' ?>> The bank is correct — update the NIMC record</label>
    <?php if ($field !== 'name_order'): ?>
      <label class="choice"><input type="radio" name="resolution" value="NEW_VALUE" <?= ($old['resolution'] ?? '') === 'NEW_VALUE' ? 'checked' : '' ?>> Both are wrong — the correct value is:</label>
      <input name="new_value" aria-label="Correct value" value="<?= $e($old['new_value'] ?? '') ?>" <?= $field === 'date_of_birth' ? 'placeholder="YYYY-MM-DD"' : '' ?>>
    <?php endif; ?>
  </fieldset>
  <label>Evidence checked <span class="hint">For example: birth certificate LA/2019/00431, seen in person</span>
    <textarea name="evidence" required minlength="5" rows="2"><?= $e($old['evidence'] ?? '') ?></textarea>
  </label>
  <button class="primary">Record decision</button>
</form>
<?php endif; ?>
