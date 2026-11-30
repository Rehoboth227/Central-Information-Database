<?php
/** @var array $person @var array $log @var array $consents @var ?array $sensitive @var array $openMismatches @var array $bvn @var mixed $health @var ?array $card */
$who = fn (array $r) => match ($r['actor_role']) {
    'REGISTRAR' => 'Registrar, ' . ($r['actor_agency'] ?: 'NIMC'),
    'DOCTOR' => 'Health worker, ' . ($r['actor_agency'] ?: 'hospital'),
    'STATE_AGENT' => 'State official, ' . ($r['actor_agency'] ?: 'state government'),
    'PUBLIC_VERIFIER' => 'Someone checking your digital ID',
    'BORDER' => 'Immigration border desk',
    default => ucfirst(strtolower(str_replace('_', ' ', $r['actor_role']))) . ($r['actor_agency'] ? ', ' . $r['actor_agency'] : ''),
};
$fieldName = ['first_name' => 'first name', 'middle_name' => 'middle name', 'last_name' => 'last name', 'date_of_birth' => 'date of birth', 'phone' => 'phone number', 'name_order' => 'order of your names'];
?>
<h1>Hello, <?= $e($person['first_name']) ?></h1>
<p class="lead">This is everything the identity system holds about you, and every time someone looked at it.</p>

<?php if ($openMismatches): ?>
  <p class="banner warn" role="status">Your bank holds a different <?= $e(implode(', ', array_map(fn ($f) => $fieldName[$f] ?? $f, $openMismatches))) ?> from your NIN record. A registrar will check it; you may be asked to show a document.</p>
<?php endif; ?>

<div class="grid two">
  <article class="card">
    <h2 class="h3">Your identity record</h2>
    <dl>
      <dt>NIN</dt><dd class="mono"><?= $e($person['nin']) ?></dd>
      <dt>Name</dt><dd><?= $e(trim($person['first_name'] . ' ' . $person['middle_name'] . ' ' . $person['last_name'])) ?></dd>
      <dt>Born</dt><dd><?= $e($person['date_of_birth']) ?></dd>
      <dt>Sex</dt><dd><?= $person['sex'] === 'M' ? 'Male' : 'Female' ?></dd>
      <dt>State of origin</dt><dd><?= $e($person['birth_state'] ?? '–') ?></dd>
      <dt>Address</dt><dd><?= $e(trim(($person['street'] ?? '') . ', ' . ($person['lga'] ?? '') . ', ' . ($person['state'] ?? ''), ', ')) ?></dd>
      <dt>Phone</dt><dd><?= $e($person['phone'] ?? '–') ?></dd>
      <dt>Email</dt><dd><?= $e($person['email'] ?: '–') ?></dd>
      <dt>Status</dt><dd><?= $person['status'] === 'active' ? 'Active' : 'Provisional — being checked' ?></dd>
    </dl>
    <p class="hint">Something wrong? Bring a document to any enrolment centre; the change is recorded with the evidence.</p>
  </article>

  <article class="card">
    <h2 class="h3">Linked records</h2>
    <dl>
      <dt>Bank (BVN)</dt>
      <dd><?php if (!$bvn): ?>Not linked<?php else: foreach ($bvn as $b): ?><?= $e($b['bank']) ?> — <?= $b['verified'] ? 'details match' : 'being checked' ?><br><?php endforeach; endif; ?></dd>
      <dt>Health</dt>
      <dd>
        <?php if ($health === false): ?>Health service unavailable right now
        <?php elseif ($health === null): ?>No health profile yet
        <?php else: ?>Blood group <?= $e($health['blood_group'] ?? '–') ?>, genotype <?= $e($health['genotype'] ?? '–') ?>
          <?php $cond = trim((string) $health['chronic_conditions'], '{}'); if ($cond !== ''): ?><br><?= $e(str_replace('"', '', $cond)) ?><?php endif; ?>
        <?php endif; ?>
      </dd>
      <dt>Optional answers</dt>
      <dd>Religion: <?= $sensitive && $sensitive['religion_given'] ? 'given' : 'not given' ?> · Income: <?= $sensitive && $sensitive['income_given'] ? 'given' : 'not given' ?><br>
        <span class="hint">Encrypted, never shown on any screen, used only in anonymous totals.</span></dd>
      <dt>Digital ID</dt>
      <dd><?= $card ? 'Issued ' . $e(substr($card['issued_at'], 0, 10)) . ', valid to ' . $e(substr($card['expires_at'], 0, 10)) : 'Not issued yet' ?><br><a href="/me/id">Get my digital ID card</a></dd>
    </dl>
  </article>
</div>

<section aria-labelledby="log-h">
  <h2 id="log-h">Who has looked at your record</h2>
  <p class="hint">Every look is recorded and cannot be deleted. Investigations by security agencies under a court order are recorded separately and reviewed by a court.</p>
  <div class="table-scroll">
    <table class="list">
      <thead><tr><th scope="col">When</th><th scope="col">Who</th><th scope="col">Why</th></tr></thead>
      <tbody>
        <?php foreach ($log as $r): ?>
          <tr><td><?= $e(substr($r['at'], 0, 16)) ?></td><td><?= $e($who($r)) ?></td><td><?= $e($r['purpose']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$log): ?><tr><td colspan="3">Nobody has looked at your record yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<p class="hint">Stopped at a border after a case against you was resolved? <a href="/me/redress">Ask the court to lift the restriction</a>.</p>

<section aria-labelledby="consents" id="consents">
  <h2 id="consents-h">Your choices</h2>
  <form method="post" action="/me/consents" class="form card">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <?php foreach (Cis\Web\MeController::CONSENTS as $scope => [$label, $help]): ?>
      <label class="choice"><input type="checkbox" name="consent[<?= $e($scope) ?>]" <?= !empty($consents[$scope]) ? 'checked' : '' ?>>
        <span><strong><?= $e($label) ?></strong><br><span class="hint"><?= $e($help) ?></span></span></label>
    <?php endforeach; ?>
    <?php if ($sensitive && $sensitive['religion_given']): ?>
      <label class="choice"><input type="checkbox" name="religion_in_stats" <?= $sensitive['religion_in_stats'] ? 'checked' : '' ?>>
        <span><strong>Count my religion in national statistics</strong><br><span class="hint">Only ever as part of totals of 10 people or more.</span></span></label>
    <?php endif; ?>
    <button class="primary">Save my choices</button>
  </form>
</section>
