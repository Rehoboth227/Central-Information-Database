<?php /** @var bool $dev */ ?>
<h1><?= $t('app.name') ?></h1>
<p class="lead"><?= $t('home.lead') ?></p>
<div class="grid">
  <?php foreach ([['citizen', '/citizen'], ['verify', '/verify/'], ['stats', '/stats'], ['officer', '/login'], ['kit', '/kit/']] as [$k, $href]): ?>
    <article class="card">
      <h2 class="h3"><?= $t("home.{$k}.title") ?></h2>
      <p><?= $t("home.{$k}.text") ?></p>
      <p><a class="button" href="<?= $e($href) ?>"><?= $t("home.{$k}.button") ?></a></p>
    </article>
  <?php endforeach; ?>
  <?php if ($dev): ?>
    <article class="card">
      <h2 class="h3"><?= $t('home.tools.title') ?></h2>
      <p><?= $t('home.tools.text') ?></p>
      <p><a href="/ussd/"><?= $t('home.tools.ussd') ?></a><br><a href="/dev/sms"><?= $t('home.tools.sms') ?></a></p>
    </article>
  <?php endif; ?>
</div>
