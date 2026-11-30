<?php /** @var string $content @var string $title @var ?array $user @var callable $e @var callable $t @var string $csrf @var ?string $flash @var string $lang */
$here = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$officer = $user && $user['role'] !== 'CITIZEN';
?>
<!doctype html>
<html lang="<?= $e($lang) ?>">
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
          <a href="/me"><?= $t('nav.my_record') ?></a>
          <a href="/me/id"><?= $t('nav.id_card') ?></a>
          <a href="/security/setup"><?= $t('nav.security') ?></a>
        <?php elseif ($officer): ?>
          <?php if ($user['role'] === 'ADMIN'): ?><a href="/admin/status">System status</a><?php endif; ?>
          <?php if (in_array($user['role'], ['REGISTRAR', 'ADMIN'], true)): ?><a href="/registrar">Registrar</a><a href="/kit/">Enrolment kit</a><?php endif; ?>
          <?php if ($user['role'] === 'DOCTOR'): ?><a href="/health">Patients</a><?php endif; ?>
          <?php if ($user['role'] === 'SECURITY'): ?><a href="/security">Lookups and flags</a><?php endif; ?>
          <?php if ($user['role'] === 'BORDER'): ?><a href="/border">Border check</a><?php endif; ?>
          <?php if ($user['role'] === 'COURT'): ?><a href="/court">Court</a><?php endif; ?>
          <a href="/security/setup">Sign-in security</a>
        <?php endif; ?>
        <a href="/stats"><?= $t('nav.stats') ?></a>
        <a href="/verify/"><?= $t('nav.verify') ?></a>
        <?php if ($user): ?>
          <span class="who"><?= $e($user['name']) ?><?= $officer ? ' · ' . $e(strtoupper($user['node'] ?? '')) : '' ?></span>
          <form method="post" action="/logout" class="inline"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><button class="link"><?= $t('nav.sign_out') ?></button></form>
        <?php endif; ?>
      </nav>
    </div>
  </header>
  <?php if (!$officer): ?>
    <nav class="langbar" aria-label="<?= $t('nav.language') ?>">
      <div class="wrap">
        <?php foreach (Cis\Core\Lang::NAMES as $code => $name): ?>
          <a href="<?= $e($here) ?>?lang=<?= $e($code) ?>" lang="<?= $e($code) ?>" <?= $code === $lang ? 'aria-current="true"' : '' ?>><?= $e($name) ?></a>
        <?php endforeach; ?>
      </div>
    </nav>
  <?php endif; ?>
  <main class="wrap">
    <?php if ($flash): ?><p class="banner good" role="status"><?= $e($flash) ?></p><?php endif; ?>
    <?= $content ?>
    <p class="notice"><?= $t('status.notice') ?></p>
  </main>
</body>
</html>
