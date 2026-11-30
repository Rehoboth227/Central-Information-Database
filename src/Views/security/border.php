<?php /** @var ?string $outcome @var ?string $error */ ?>
<h1>Border check</h1>
<p class="lead">Scan or enter the traveller's ID. You will only see whether they may pass. Details stay with the agency and the court.</p>
<?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
<?php if ($outcome === 'CLEAR'): ?>
  <section class="card result good" aria-live="polite"><p class="verdict-clear">Clear</p><p>No restriction. The traveller may proceed.</p></section>
<?php elseif ($outcome === 'REFER'): ?>
  <section class="card result bad" aria-live="polite"><p class="verdict-refer">Refer to officer</p><p>Ask the traveller to wait and call the duty officer. Do not tell the traveller why: you do not know, and the reason is confidential.</p></section>
<?php endif; ?>
<form method="post" class="form card">
  <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
  <label>NIN <input name="nin" inputmode="numeric" maxlength="11" autofocus></label>
  <details><summary>Or paste the code from the digital ID</summary><label>Digital ID code <textarea name="id_token" rows="3" class="mono token"></textarea></label></details>
  <button class="primary">Check</button>
</form>
