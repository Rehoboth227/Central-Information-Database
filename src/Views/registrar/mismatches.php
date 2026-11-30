<?php
/** @var array $rows @var int $total @var int $page @var int $per @var ?string $kind */
$label = ['NAME_SPELLING' => 'Name spelling', 'NAME_ORDER' => 'Name order', 'DOB' => 'Date of birth', 'PHONE' => 'Phone', 'OTHER' => 'Other'];
?>
<p><a href="/registrar">← Registrar</a></p>
<h1>Mismatch queue</h1>
<p class="lead"><?= $e(number_format($total)) ?> open<?= $kind ? ' · ' . $e($label[$kind]) : '' ?>. Each one needs a decision backed by evidence.</p>
<nav class="chips" aria-label="Filter by kind">
  <a href="/registrar/mismatches" <?= $kind === null ? 'aria-current="page"' : '' ?>>All</a>
  <?php foreach ($label as $k => $l): ?><a href="?kind=<?= $e($k) ?>" <?= $kind === $k ? 'aria-current="page"' : '' ?>><?= $e($l) ?></a><?php endforeach; ?>
</nav>
<div class="table-scroll">
<table class="list">
  <thead><tr><th scope="col">#</th><th scope="col">Kind</th><th scope="col">NIMC says</th><th scope="col">Bank (BVN) says</th><th scope="col">Territory</th></tr></thead>
  <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="/registrar/mismatches/<?= $e($r['id']) ?>">#<?= $e($r['id']) ?></a></td>
        <td><?= $e($label[$r['mismatch_kind']]) ?></td>
        <td><?= $e($r['nimc_value']) ?></td>
        <td><?= $e($r['bvn_value']) ?></td>
        <td><?= $e(strtoupper($r['home_node'])) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5">Nothing waiting. Well done.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?php $query = $kind ? ['kind' => $kind] : []; require __DIR__ . '/_pager.php'; ?>
