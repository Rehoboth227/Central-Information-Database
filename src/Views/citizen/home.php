<?php
/** @var array $person @var array $log @var array $consents @var ?array $sensitive @var array $openMismatches @var array $bvn @var mixed $health @var ?array $card */
$who = fn (array $r) => match ($r['actor_role']) {
    'REGISTRAR' => $t('who.registrar', ['agency' => $r['actor_agency'] ?: 'NIMC']),
    'DOCTOR' => $t('who.doctor', ['agency' => $r['actor_agency'] ?: '–']),
    'STATE_AGENT' => $t('who.state', ['agency' => $r['actor_agency'] ?: '–']),
    'PUBLIC_VERIFIER' => $t('who.verifier'),
    'BORDER' => $t('who.border'),
    default => $e(ucfirst(strtolower(str_replace('_', ' ', $r['actor_role']))) . ($r['actor_agency'] ? ', ' . $r['actor_agency'] : '')),
};
?>
<h1><?= $t('me.hello', ['name' => $person['first_name']]) ?></h1>
<p class="lead"><?= $t('me.lead') ?></p>

<?php if ($openMismatches): ?>
  <p class="banner warn" role="status"><?= $t('me.mismatch', ['fields' => implode(', ', array_map(fn ($f) => Cis\Core\Lang::t('field.' . $f), $openMismatches))]) ?></p>
<?php endif; ?>

<div class="grid two">
  <article class="card">
    <h2 class="h3"><?= $t('me.record') ?></h2>
    <dl>
      <dt><?= $t('me.nin') ?></dt><dd class="mono"><?= $e($person['nin']) ?></dd>
      <dt><?= $t('me.name') ?></dt><dd><?= $e(trim($person['first_name'] . ' ' . $person['middle_name'] . ' ' . $person['last_name'])) ?></dd>
      <dt><?= $t('me.born') ?></dt><dd><?= $e($person['date_of_birth']) ?></dd>
      <dt><?= $t('me.sex') ?></dt><dd><?= $person['sex'] === 'M' ? $t('me.male') : $t('me.female') ?></dd>
      <dt><?= $t('me.origin') ?></dt><dd><?= $e($person['birth_state'] ?? '–') ?></dd>
      <dt><?= $t('me.address') ?></dt><dd><?= $e(trim(($person['street'] ?? '') . ', ' . ($person['lga'] ?? '') . ', ' . ($person['state'] ?? ''), ', ')) ?></dd>
      <dt><?= $t('me.phone') ?></dt><dd><?= $e($person['phone'] ?? '–') ?></dd>
      <dt><?= $t('me.email') ?></dt><dd><?= $e($person['email'] ?: '–') ?></dd>
      <dt><?= $t('me.status') ?></dt><dd><?= $person['status'] === 'active' ? $t('me.status.active') : $t('me.status.provisional') ?></dd>
    </dl>
    <p class="hint"><?= $t('me.wrong') ?></p>
  </article>

  <article class="card">
    <h2 class="h3"><?= $t('me.linked') ?></h2>
    <dl>
      <dt><?= $t('me.bank') ?></dt>
      <dd><?php if (!$bvn): ?><?= $t('me.bank.none') ?><?php else: foreach ($bvn as $b): ?><?= $e($b['bank']) ?> — <?= $b['verified'] ? $t('me.bank.match') : $t('me.bank.checking') ?><br><?php endforeach; endif; ?></dd>
      <dt><?= $t('me.health') ?></dt>
      <dd>
        <?php if ($health === false): ?><?= $t('me.health.down') ?>
        <?php elseif ($health === null): ?><?= $t('me.health.none') ?>
        <?php else: ?><?= $t('me.health.summary', ['bg' => $health['blood_group'] ?? '–', 'gt' => $health['genotype'] ?? '–']) ?>
          <?php $cond = trim((string) $health['chronic_conditions'], '{}'); if ($cond !== ''): ?><br><?= $e(str_replace('"', '', $cond)) ?><?php endif; ?>
        <?php endif; ?>
      </dd>
      <dt><?= $t('me.optional') ?></dt>
      <dd><?= $t('me.optional.line', [
            'religion' => Cis\Core\Lang::t($sensitive && $sensitive['religion_given'] ? 'me.given' : 'me.not_given'),
            'income' => Cis\Core\Lang::t($sensitive && $sensitive['income_given'] ? 'me.given' : 'me.not_given')]) ?><br>
        <span class="hint"><?= $t('me.optional.hint') ?></span></dd>
      <dt><?= $t('me.digital_id') ?></dt>
      <dd><?= $card ? $t('me.id.issued', ['issued' => substr($card['issued_at'], 0, 10), 'expires' => substr($card['expires_at'], 0, 10)]) : $t('me.id.none') ?><br><a href="/me/id"><?= $t('me.id.get') ?></a></dd>
    </dl>
  </article>
</div>

<section aria-labelledby="log-h">
  <h2 id="log-h"><?= $t('me.log.title') ?></h2>
  <p class="hint"><?= $t('me.log.hint') ?></p>
  <div class="table-scroll">
    <table class="list">
      <thead><tr><th scope="col"><?= $t('me.log.when') ?></th><th scope="col"><?= $t('me.log.who') ?></th><th scope="col"><?= $t('me.log.why') ?></th></tr></thead>
      <tbody>
        <?php foreach ($log as $r): ?>
          <tr><td><?= $e(substr($r['at'], 0, 16)) ?></td><td><?= $who($r) ?></td><td><?= $e($r['purpose']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$log): ?><tr><td colspan="3"><?= $t('me.log.empty') ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<p class="hint"><?= $t('me.redress.link') ?> <a href="/me/redress"><?= $t('me.redress.cta') ?></a>.</p>

<section aria-labelledby="consents-h" id="consents">
  <h2 id="consents-h"><?= $t('me.choices') ?></h2>
  <form method="post" action="/me/consents" class="form card">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <?php foreach (array_keys(Cis\Web\MeController::CONSENTS) as $scope): ?>
      <label class="choice"><input type="checkbox" name="consent[<?= $e($scope) ?>]" <?= !empty($consents[$scope]) ? 'checked' : '' ?>>
        <span><strong><?= $t('consent.' . $scope) ?></strong><br><span class="hint"><?= $t('consent.' . $scope . '.help') ?></span></span></label>
    <?php endforeach; ?>
    <?php if ($sensitive && $sensitive['religion_given']): ?>
      <label class="choice"><input type="checkbox" name="religion_in_stats" <?= $sensitive['religion_in_stats'] ? 'checked' : '' ?>>
        <span><strong><?= $t('consent.religion') ?></strong><br><span class="hint"><?= $t('consent.religion.help') ?></span></span></label>
    <?php endif; ?>
    <button class="primary"><?= $t('me.save') ?></button>
  </form>
</section>
