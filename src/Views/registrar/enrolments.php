<?php /** @var array $rows */
$label = ['RECEIVED' => 'Waiting', 'ACCEPTED' => 'NIN issued', 'DUPLICATE' => 'Already registered', 'REJECTED' => 'Rejected', 'PROCESSING' => 'Processing'];
?>
<p><a href="/registrar">← Registrar</a></p>
<h1>Offline enrolments</h1>
<p class="lead">Packets uploaded by enrolment kits. Processing opens each sealed packet, checks fingerprints and look-alikes, then issues a NIN.</p>
<form method="post" action="/registrar/enrolments/process" class="form">
  <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
  <button class="primary">Process waiting packets</button>
</form>
<div class="table-scroll">
<table class="list">
  <thead><tr><th scope="col">Reference</th><th scope="col">Captured</th><th scope="col">Kit · operator</th><th scope="col">Status</th><th scope="col">NIN</th><th scope="col">Notes</th></tr></thead>
  <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="mono"><?= $e($r['reference']) ?></td>
        <td><?= $e(substr($r['captured_at'], 0, 16)) ?></td>
        <td><?= $e($r['kit_id'] . ' · ' . $r['operator']) ?></td>
        <td><span class="pill <?= $r['status'] === 'ACCEPTED' ? 'good' : ($r['status'] === 'RECEIVED' ? '' : 'bad') ?>"><?= $e($label[$r['status']] ?? $r['status']) ?></span></td>
        <td class="mono"><?= $e($r['provisional_nin'] ?? '') ?></td>
        <td><?= $e($r['notes'] ?? '') ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6">No packets yet. Capture people with the <a href="/kit/">enrolment kit</a>.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
