<?php /** @var int $total @var int $page @var int $per @var array $query */
$pages = max(1, (int) ceil($total / $per));
if ($pages > 1): ?>
<nav class="pager" aria-label="Pages">
  <?php if ($page > 1): ?><a href="?<?= $e(http_build_query($query + ['page' => $page - 1])) ?>">Previous</a><?php endif; ?>
  <span>Page <?= $e($page) ?> of <?= $e($pages) ?></span>
  <?php if ($page < $pages): ?><a href="?<?= $e(http_build_query($query + ['page' => $page + 1])) ?>">Next</a><?php endif; ?>
</nav>
<?php endif; ?>
