<?php /** @var ?string $error @var string $phone */ ?>
<section class="narrow">
  <h1><?= $t('code.title') ?></h1>
  <p class="lead"><?= $t('code.lead', ['phone' => $phone]) ?></p>
  <?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
  <form method="post" action="/citizen/code" class="form">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <label><?= $t('code.label') ?> <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required autofocus></label>
    <button class="primary"><?= $t('code.continue') ?></button>
  </form>
  <p><a href="/citizen"><?= $t('code.resend') ?></a></p>
</section>
