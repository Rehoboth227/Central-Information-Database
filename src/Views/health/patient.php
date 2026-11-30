<?php /** @var array $grant @var array $record @var ?string $error */
$p = $record['person'];
$profile = $record['profile'];
$age = (new DateTime($p['date_of_birth']))->diff(new DateTime())->y;
$list = fn (?string $pg) => $pg === null ? [] : array_values(array_filter(array_map(fn ($x) => trim($x, '" '), explode(',', trim($pg, '{}')))));
$allergies = $list($profile['allergies'] ?? null);
$chronic = $list($profile['chronic_conditions'] ?? null);
?>
<div class="row spread">
  <p><a href="/health">← Patients</a></p>
  <form method="post" action="/health/close" class="inline"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><button class="secondary">Close record</button></form>
</div>
<?php if ($grant['mode'] === 'EMERGENCY'): ?>
  <p class="banner warn" role="status">Emergency access: the patient has been told by SMS. Reason recorded: “<?= $e($grant['reason']) ?>”.</p>
<?php endif; ?>
<?php if ($grant['redirected']): ?><p class="banner warn">The NIN given was a duplicate record; you are seeing the record it was merged into.</p><?php endif; ?>
<?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
<h1><?= $e(trim($p['first_name'] . ' ' . $p['middle_name'] . ' ' . $p['last_name'])) ?></h1>
<p class="lead"><?= $e($age) ?> years · <?= $p['sex'] === 'M' ? 'Male' : 'Female' ?> · NIN <?= $e($p['nin']) ?></p>

<div class="grid">
  <article class="card emergency">
    <h2 class="h3">Emergency details</h2>
    <dl>
      <dt>Blood group</dt><dd class="value"><?= $e($profile['blood_group'] ?? 'Not recorded') ?></dd>
      <dt>Genotype</dt><dd class="value"><?= $e($profile['genotype'] ?? 'Not recorded') ?></dd>
      <dt>Allergies</dt><dd class="<?= $allergies ? 'alert' : '' ?>"><?= $allergies ? $e(implode(', ', $allergies)) : 'None recorded' ?></dd>
      <dt>Conditions</dt><dd><?= $chronic ? $e(implode(', ', $chronic)) : 'None recorded' ?></dd>
    </dl>
  </article>
  <article class="card">
    <h2 class="h3">Family to contact</h2>
    <?php if ($record['family']): ?>
      <ul class="plain">
        <?php foreach ($record['family'] as $f): ?><li><?= $e($f['relation']) ?>: <?= $e($f['name']) ?> · <a href="tel:<?= $e($f['phone']) ?>"><?= $e($f['phone']) ?></a></li><?php endforeach; ?>
      </ul>
    <?php else: ?><p>No linked family with a phone number.</p><?php endif; ?>
    <?php if ($p['phone']): ?><p class="hint">Patient's own phone: <?= $e($p['phone']) ?></p><?php endif; ?>
  </article>
</div>

<section aria-labelledby="hist-h">
  <h2 id="hist-h">Past visits</h2>
  <?php if ($record['hiddenCount'] > 0): ?>
    <p class="banner warn"><?= $e($record['hiddenCount']) ?> visit<?= $record['hiddenCount'] === 1 ? '' : 's' ?> at other facilities hidden: the patient has not allowed sharing between hospitals. Use emergency access only if the patient cannot consent.</p>
  <?php endif; ?>
  <div class="table-scroll">
    <table class="list">
      <thead><tr><th scope="col">Date</th><th scope="col">Where</th><th scope="col">Type</th><th scope="col">Complaint</th><th scope="col">Diagnosis</th></tr></thead>
      <tbody>
        <?php foreach ($record['encounters'] as $v): $r = $v['resource']; ?>
          <tr>
            <td><?= $e(substr($v['occurred_at'], 0, 10)) ?></td>
            <td><?= $e($v['facility_name']) ?></td>
            <td><?= $e(ucfirst(strtolower($v['encounter_type']))) ?><?= $v['emergency'] ? ' <span class="tag">break-glass</span>' : '' ?></td>
            <td><?= $e($r['reasonCode'][0]['text'] ?? '') ?></td>
            <td><?= $e($r['diagnosis'][0]['condition']['display'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$record['encounters']): ?><tr><td colspan="5">No visits to show.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<section aria-labelledby="add-h">
  <h2 id="add-h">Record this visit</h2>
  <form method="post" class="form card">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <label>Type of visit
      <select name="type"><?php foreach (Cis\Health\HealthRecords::ENCOUNTER_TYPES as $type): ?><option value="<?= $e($type) ?>" <?= $type === ($grant['mode'] === 'EMERGENCY' ? 'EMERGENCY' : 'OUTPATIENT') ? 'selected' : '' ?>><?= $e(ucfirst(strtolower($type))) ?></option><?php endforeach; ?></select>
    </label>
    <label>Complaint <input name="complaint" maxlength="500" required></label>
    <label>Diagnosis <input name="diagnosis" maxlength="500" required></label>
    <label>Treatment <span class="hint">optional</span><textarea name="treatment" rows="2" maxlength="1000"></textarea></label>
    <label>New allergy found <span class="hint">optional — added to the emergency details</span><input name="allergy" maxlength="80"></label>
    <button class="primary">Save visit</button>
  </form>
</section>
