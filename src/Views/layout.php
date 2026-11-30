<?php /** @var string $content @var string $title @var ?array $user @var callable $e @var callable $t @var string $csrf @var ?string $flash */ ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $e($title !== '' ? $title . ' · ' : '') ?><?= $t('app.name') ?></title>
  <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
  <header class="masthead">
    <div class="wrap">
      <a class="brand" href="/"><?= $t('app.name') ?></a>
      <nav aria-label="Main">
        <?php if ($user): ?>
          <a href="/registrar">Registrar</a>
          <a href="/kit/">Enrolment kit</a>
          <span class="who"><?= $e($user['name']) ?> · <?= $e(strtoupper($user['node'] ?? '')) ?></span>
          <form method="post" action="/logout" class="inline"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><button class="link">Sign out</button></form>
        <?php else: ?>
          <a href="/login">Sign in</a>
        <?php endif; ?>
      </nav>
    </div>
  </header>
  <main class="wrap">
    <?php if ($flash): ?><p class="banner good" role="status"><?= $e($flash) ?></p><?php endif; ?>
    <?= $content ?>
    <p class="notice"><?= $t('status.notice') ?></p>
  </main>
</body>
</html>
