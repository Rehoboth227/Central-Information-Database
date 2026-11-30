<?php /** @var array $status @var callable $t @var callable $e @var string $lang */ ?>
<!doctype html>
<html lang="<?= $e($lang) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $t('status.title') ?> · <?= $t('app.name') ?></title>
  <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
  <header class="masthead">
    <div class="wrap">
      <p class="brand"><?= $t('app.name') ?></p>
      <p class="pilot"><?= $t('app.pilot') ?></p>
    </div>
  </header>
  <main class="wrap">
    <h1><?= $t('status.title') ?></h1>
    <p class="lead"><?= $t('status.lead') ?></p>

    <section aria-labelledby="ledger-h">
      <h2 id="ledger-h"><?= $t('status.ledger') ?></h2>
      <p class="banner <?= $status['ledger']['ok'] ? 'good' : 'bad' ?>" role="status">
        <?php $altered = array_keys(array_filter($status['ledger']['nodes'], fn ($n) => !$n['ok'] && !str_starts_with((string) $n['error'], 'unreachable'))); ?>
        <?= $altered ? $t('status.tampered', ['nodes' => implode(', ', $altered)]) : ($status['ledger']['in_sync'] ? $t('status.in_sync') : $t('status.out_of_sync')) ?>
      </p>
      <div class="grid">
        <?php foreach ($status['ledger']['nodes'] as $node): ?>
          <article class="card">
            <h3><?= $e($node['label']) ?></h3>
            <p class="pill <?= $node['ok'] ? 'good' : 'bad' ?>"><?= $node['ok'] ? $t('status.verified') : $t('status.broken') ?></p>
            <dl>
              <dt><?= $t('status.height') ?></dt><dd><?= $e($node['height'] ?? '–') ?></dd>
              <dt><?= $t('status.head') ?></dt><dd class="mono"><?= $e(substr((string) $node['head'], 0, 16)) ?>…</dd>
            </dl>
            <?php if ($node['error']): ?><p class="err"><?= $e($node['error']) ?></p><?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    </section>

    <section aria-labelledby="db-h">
      <h2 id="db-h"><?= $t('status.databases') ?></h2>
      <div class="grid">
        <?php foreach ($status['databases'] as $db): ?>
          <article class="card">
            <h3><?= $e($db['label']) ?></h3>
            <p class="pill <?= $db['online'] ? 'good' : 'bad' ?>"><?= $db['online'] ? $t('status.online') : $t('status.offline') ?></p>
            <?php if ($db['tables']): ?>
              <table>
                <thead><tr><th scope="col"><?= $t('status.tables') ?></th><th scope="col" class="num"><?= $t('status.rows') ?></th></tr></thead>
                <tbody>
                  <?php foreach ($db['tables'] as $table => $rows): ?>
                    <tr><td class="mono"><?= $e($table) ?></td><td class="num"><?= $e(number_format($rows)) ?></td></tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    </section>

    <p class="notice"><?= $t('status.notice') ?></p>
  </main>
  <script src="/assets/js/app.js" defer></script>
</body>
</html>
