<?php /** @var ?string $error @var bool $hasTotp @var bool $hasPasskey */ ?>
<section class="narrow">
  <h1><?= $t('second.title') ?></h1>
  <p class="lead"><?= $t('second.lead') ?></p>
  <?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
  <p id="passkey-msg" class="banner bad" role="alert" hidden data-unsupported="<?= $t('passkey.unsupported') ?>" data-cancelled="<?= $t('passkey.cancelled') ?>"></p>
  <?php if ($hasPasskey): ?>
    <p><button type="button" class="primary" data-passkey="login"><?= $t('second.passkey') ?></button></p>
  <?php endif; ?>
  <?php if ($hasTotp): ?>
    <form method="post" action="/login/verify" class="form">
      <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
      <label><?= $t('second.code') ?> <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required></label>
      <button class="<?= $hasPasskey ? 'secondary' : 'primary' ?>"><?= $t('second.continue') ?></button>
    </form>
  <?php endif; ?>
  <p class="hint"><?= $t('second.lost') ?></p>
</section>
<script src="/assets/js/passkey.js" defer></script>
