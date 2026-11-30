<?php /** @var array $rows @var int $total @var int $page @var int $per */ ?>
<p><a href="/registrar">← Registrar</a></p>
<h1>Possible duplicates</h1>
<p class="lead"><?= $e(number_format($total)) ?> open. Nothing is merged until a registrar confirms it.</p>
<div class="table-scroll">
<table class="list">
  <thead><tr><th scope="col">#</th><th scope="col">Score</th><th scope="col">Evidence</th><th scope="col">Record A</th><th scope="col">Record B</th></tr></thead>
  <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="/registrar/duplicates/<?= $e($r['id']) ?>">#<?= $e($r['id']) ?></a></td>
        <td class="num"><?= $e($r['match_score']) ?>%</td>
        <td><?= $r['method'] === 'BIOMETRIC' ? 'Fingerprints' : 'Name and birth date' ?></td>
        <td><?= $e($r['a_name']) ?> <span class="tag"><?= $e(strtoupper($r['a_node'])) ?></span></td>
        <td><?= $e($r['b_name']) ?> <span class="tag"><?= $e(strtoupper($r['b_node'])) ?></span></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5">Nothing waiting.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?php $query = []; require __DIR__ . '/_pager.php'; ?>
