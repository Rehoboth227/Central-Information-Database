<?php /** @var ?string $error @var string $nin @var string $dob */ ?>
<section class="narrow">
  <h1><?= $t('signin.title') ?></h1>
  <p class="lead"><?= $t('signin.lead') ?></p>
  <?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
  <form method="post" action="/citizen" class="form">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <label><?= $t('signin.nin') ?> <span class="hint"><?= $t('signin.nin_hint') ?></span>
      <input name="nin" inputmode="numeric" autocomplete="off" maxlength="11" pattern="[0-9]{11}" required value="<?= $e($nin) ?>">
    </label>
    <label><?= $t('signin.dob') ?> <input name="dob" type="date" required value="<?= $e($dob) ?>"></label>
    <button class="primary"><?= $t('signin.send') ?></button>
  </form>
  <p class="hint"><?= $t('signin.ussd_hint') ?></p>
</section>
