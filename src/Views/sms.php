<?php /** @var array $rows */ ?>
<h1>SMS inbox (pilot)</h1>
<p class="lead">Messages the platform would send to phones. In production they go to a licensed SMS aggregator instead. This page exists only in development mode.</p>
<div class="table-scroll">
<table class="list">
  <thead><tr><th scope="col">When</th><th scope="col">To</th><th scope="col">Message</th></tr></thead>
  <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= $e(substr($r['created_at'], 11, 8)) ?></td><td class="mono"><?= $e($r['phone']) ?></td><td><?= $e($r['body']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="3">No messages yet.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
