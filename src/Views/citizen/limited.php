<?php /** @var array $person */ ?>
<h1><?= $t('me.hello', ['name' => $person['first_name']]) ?></h1>
<div class="grid two">
  <article class="card">
    <h2 class="h3"><?= $t('limited.record') ?></h2>
    <dl>
      <dt><?= $t('me.nin') ?></dt><dd class="mono">•••••••<?= $e(substr($person['nin'], -4)) ?></dd>
      <dt><?= $t('me.status') ?></dt><dd><?= $person['status'] === 'active' ? $t('me.status.active') : $t('me.status.provisional') ?></dd>
    </dl>
  </article>
  <article class="card">
    <h2 class="h3"><?= $t('limited.title') ?></h2>
    <p><?= $t('limited.text') ?></p>
    <p><a class="button" href="/security/setup"><?= $t('limited.button') ?></a></p>
  </article>
</div>
