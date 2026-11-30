<?php
/** @var ?string $scope @var array $kinds @var array $dups @var array $people @var array $packets */
$label = ['NAME_SPELLING' => 'Name spelt differently', 'NAME_ORDER' => 'First and last name swapped', 'DOB' => 'Date of birth differs', 'PHONE' => 'Phone number differs', 'OTHER' => 'Other'];
?>
<h1>Registrar</h1>
<p class="lead"><?= $scope ? $e(ucfirst($scope === 'fct' ? 'FCT' : $scope)) . ' territory' : 'All territories' ?>: records waiting for a decision.</p>

<div class="grid">
  <article class="card">
    <h2 class="h3">NIN and BVN mismatches</h2>
    <p class="big"><?= $e(number_format(array_sum($kinds))) ?></p>
    <table>
      <tbody>
        <?php foreach ($kinds as $kind => $n): ?>
          <tr><td><a href="/registrar/mismatches?kind=<?= $e($kind) ?>"><?= $e($label[$kind] ?? $kind) ?></a></td><td class="num"><?= $e($n) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p><a class="button" href="/registrar/mismatches">Open the queue</a></p>
  </article>
  <article class="card">
    <h2 class="h3">Possible duplicates</h2>
    <p class="big"><?= $e(number_format(array_sum($dups))) ?></p>
    <table>
      <tbody>
        <tr><td>Fingerprints match</td><td class="num"><?= $e($dups['BIOMETRIC'] ?? 0) ?></td></tr>
        <tr><td>Name and birth date match</td><td class="num"><?= $e($dups['DEMOGRAPHIC'] ?? 0) ?></td></tr>
      </tbody>
    </table>
    <p><a class="button" href="/registrar/duplicates">Review duplicates</a></p>
  </article>
  <article class="card">
    <h2 class="h3">Offline enrolments</h2>
    <table>
      <tbody>
        <?php foreach ($packets as $node => $counts): ?>
          <tr><td><?= $e(strtoupper($node)) ?></td><td class="num"><?= $counts === null ? 'offline' : $e(($counts['RECEIVED'] ?? 0) . ' waiting · ' . ($counts['ACCEPTED'] ?? 0) . ' issued') ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p><a class="button" href="/registrar/enrolments">Process enrolments</a></p>
  </article>
  <article class="card">
    <h2 class="h3">Records</h2>
    <table>
      <tbody>
        <?php foreach ($people as $status => $n): ?>
          <tr><td><?= $e(ucfirst($status)) ?></td><td class="num"><?= $e(number_format($n)) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </article>
</div>
