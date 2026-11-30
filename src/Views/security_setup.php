<?php /** @var array $account @var bool $forced @var bool $hasTotp @var ?string $totpUri @var array $passkeys @var ?string $error */ ?>
<h1><?= $t('setup.title') ?></h1>
<p class="lead"><?= $forced ? $t('setup.lead.forced') : $t('setup.lead') ?></p>
<?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
<p id="passkey-msg" class="banner bad" role="alert" hidden data-unsupported="<?= $t('passkey.unsupported') ?>" data-cancelled="<?= $t('passkey.cancelled') ?>"></p>

<div class="grid two">
  <article class="card">
    <h2 class="h3"><?= $t('setup.passkey.title') ?> <span class="pill good"><?= $t('setup.recommended') ?></span></h2>
    <p><?= $t('setup.passkey.text') ?></p>
    <?php if ($passkeys): ?>
      <ul class="plain">
        <?php foreach ($passkeys as $pk): ?>
          <li><?= $e($pk['label']) ?> <span class="hint"><?= $t('setup.passkey.added', ['date' => substr($pk['created_at'], 0, 10)]) ?><?= $pk['last_used_at'] ? ', ' . $t('setup.passkey.used', ['date' => substr($pk['last_used_at'], 0, 10)]) : '' ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <label class="stack"><?= $t('setup.passkey.name') ?> <input id="passkey-label" value="<?= $t('setup.passkey.default') ?>" maxlength="60"></label>
    <p><button type="button" class="primary" data-passkey="register"><?= $t('setup.passkey.add') ?></button></p>
  </article>

  <article class="card">
    <h2 class="h3"><?= $t('setup.app.title') ?></h2>
    <?php if ($hasTotp): ?>
      <p class="pill good"><?= $t('setup.app.done') ?></p>
      <p><?= $t('setup.app.done_text') ?></p>
    <?php elseif ($totpUri): ?>
      <p><?= $t('setup.app.scan') ?></p>
      <div class="qr" data-qr="<?= $e($totpUri) ?>" role="img" aria-label="<?= $t('setup.app.qr_label') ?>"></div>
      <details><summary><?= $t('setup.app.manual') ?></summary><p class="mono"><?= $e(preg_replace('/.*secret=([A-Z2-7]+).*/', '$1', $totpUri)) ?></p></details>
      <form method="post" action="/security/totp" class="form">
        <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
        <label><?= $t('setup.app.code') ?> <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required></label>
        <button class="primary"><?= $t('setup.app.confirm') ?></button>
      </form>
    <?php else: ?>
      <p><?= $t('setup.app.text') ?></p>
      <p><a class="button" href="/security/setup?totp=1"><?= $t('setup.app.start') ?></a></p>
    <?php endif; ?>
  </article>
</div>
<script src="/assets/vendor/qrcode-generator-1.4.4.js" defer></script>
<script src="/assets/js/qr.js" defer></script>
<script src="/assets/js/passkey.js" defer></script>
