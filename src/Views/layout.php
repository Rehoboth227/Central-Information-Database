<?php /** @var string $content @var string $title @var ?array $user @var callable $e @var callable $t @var string $csrf @var ?string $flash */ ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf" content="<?= $e($csrf) ?>">
  <title><?= $e($title !== '' ? $title . ' · ' : '') ?><?= $t('app.name') ?></title>
  <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
  <header class="masthead">
    <div class="wrap">
      <a class="brand" href="/"><?= $t('app.name') ?></a>
      <nav aria-label="Main">
        <?php if ($user && $user['role'] === 'CITIZEN'): ?>
          <a href="/me">My record</a>
          <a href="/me/id">ID card</a>
          <a href="/security/setup">Sign-in security</a>
        <?php elseif ($user): ?>
          <?php if ($user['role'] === 'ADMIN'): ?><a href="/admin/status">System status</a><?php endif; ?>
          <?php if (in_array($user['role'], ['REGISTRAR', 'ADMIN'], true)): ?><a href="/registrar">Registrar</a><a href="/kit/">Enrolment kit</a><?php endif; ?>
          <?php if ($user['role'] === 'DOCTOR'): ?><a href="/health">Patients</a><?php endif; ?>
          <?php if ($user['role'] === 'SECURITY'): ?><a href="/security">Lookups and flags</a><?php endif; ?>
          <?php if ($user['role'] === 'BORDER'): ?><a href="/border">Border check</a><?php endif; ?>
          <?php if ($user['role'] === 'COURT'): ?><a href="/court">Court</a><?php endif; ?>
          <a href="/security/setup">Sign-in security</a>
        <?php endif; ?>
        <a href="/verify/">Verify an ID</a>
        <?php if ($user): ?>
          <span class="who"><?= $e($user['name']) ?><?= $user['role'] !== 'CITIZEN' ? ' · ' . $e(strtoupper($user['node'] ?? '')) : '' ?></span>
          <form method="post" action="/logout" class="inline"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><button class="link">Sign out</button></form>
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
