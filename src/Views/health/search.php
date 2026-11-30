<?php /** @var ?string $error @var array $old */ ?>
<h1>Open a patient's record</h1>
<p class="lead">Every opening is shown to the patient. Emergency access also sends them an SMS and is recorded on the ledger.</p>
<?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
<form method="post" action="/health/open" class="form card">
  <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
  <label>Patient's NIN <input name="nin" inputmode="numeric" maxlength="11" autocomplete="off" value="<?= $e($old['nin'] ?? '') ?>"></label>
  <details><summary>Or paste the code from the patient's digital ID</summary>
    <label>Digital ID code <textarea name="id_token" rows="3" class="mono token"><?= $e($old['id_token'] ?? '') ?></textarea></label>
  </details>
  <fieldset>
    <legend>Why are you opening it?</legend>
    <label class="choice"><input type="radio" name="mode" value="ROUTINE" <?= ($old['mode'] ?? 'ROUTINE') === 'ROUTINE' ? 'checked' : '' ?>>
      <span><strong>Routine care</strong><br><span class="hint">Emergency details, plus records from other hospitals if the patient allows sharing.</span></span></label>
    <label class="choice"><input type="radio" name="mode" value="EMERGENCY" <?= ($old['mode'] ?? '') === 'EMERGENCY' ? 'checked' : '' ?>>
      <span><strong>Emergency (break-glass)</strong><br><span class="hint">Full history without consent. Only when the patient cannot consent and delay would cause harm.</span></span></label>
  </fieldset>
  <label>Reason <span class="hint">The patient will read this</span>
    <input name="reason" maxlength="200" required value="<?= $e($old['reason'] ?? '') ?>" placeholder="Outpatient consultation"></label>
  <button class="primary">Open record</button>
</form>
