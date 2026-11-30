<?php /** @var array $r */ $p = $r['person']; ?>
<p><a href="/security">← Security</a></p>
<p class="banner warn">Sealed lookup under order <?= $e($r['order']['reference']) ?> (<?= $e($r['order']['court']) ?>), valid to <?= $e($r['order']['expires_on']) ?>. Recorded in the sealed log for court review.</p>
<h1><?= $e(trim($p['first_name'] . ' ' . $p['middle_name'] . ' ' . $p['last_name'])) ?></h1>
<div class="grid two">
  <article class="card">
    <h2 class="h3">Identity</h2>
    <dl>
      <dt>NIN</dt><dd class="mono"><?= $e($p['nin']) ?></dd>
      <dt>Born</dt><dd><?= $e($p['date_of_birth']) ?> · <?= $p['sex'] === 'M' ? 'Male' : 'Female' ?></dd>
      <dt>State of origin</dt><dd><?= $e($p['birth_state'] ?? '–') ?></dd>
      <dt>Address</dt><dd><?= $e(trim(($p['street'] ?? '') . ', ' . ($p['lga'] ?? '') . ', ' . ($p['state'] ?? ''), ', ')) ?></dd>
      <dt>Phone</dt><dd><?= $e($p['phone'] ?? '–') ?></dd>
      <dt>Banks (BVN)</dt><dd><?= $e($p['banks'] ?: 'None linked') ?></dd>
      <dt>Status</dt><dd><?= $e($p['status']) ?></dd>
    </dl>
  </article>
  <article class="card">
    <h2 class="h3">Family</h2>
    <ul class="plain"><?php foreach ($r['relatives'] as $f): ?><li><?= $e($f['relation']) ?>: <?= $e($f['name']) ?> <span class="mono hint"><?= $e($f['nin']) ?></span></li><?php endforeach; ?></ul>
    <?php if (!$r['relatives']): ?><p>No linked family.</p><?php endif; ?>
    <h2 class="h3">Flags in force</h2>
    <ul class="plain"><?php foreach ($r['flags'] as $f): ?><li><?= $e(str_replace('_', ' ', strtolower($f['flag_type']))) ?> · <?= $e($f['agency']) ?> · ends <?= $e($f['expires_on']) ?></li><?php endforeach; ?></ul>
    <?php if (!$r['flags']): ?><p>None.</p><?php endif; ?>
  </article>
</div>
<p class="hint">Health, tax and education records are not available here. They need their own court order to the agency that holds them.</p>
