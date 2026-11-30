<?php /** @var array $account @var bool $forced @var bool $hasTotp @var ?string $totpUri @var array $passkeys @var ?string $error */ ?>
<h1>Sign-in security</h1>
<p class="lead">
  <?= $forced ? 'Add a second factor to finish signing in. You will need it every time.' : 'Add a passkey or an authenticator app. Either one protects your record even if someone takes over your phone number.' ?>
</p>
<?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
<p id="passkey-msg" class="banner bad" role="alert" hidden></p>

<div class="grid two">
  <article class="card">
    <h2 class="h3">Passkey <span class="pill good">Recommended</span></h2>
    <p>Sign in with your phone's fingerprint, face or screen lock. Nothing to type, and it cannot be phished.</p>
    <?php if ($passkeys): ?>
      <ul class="plain">
        <?php foreach ($passkeys as $pk): ?>
          <li><?= $e($pk['label']) ?> <span class="hint">added <?= $e(substr($pk['created_at'], 0, 10)) ?><?= $pk['last_used_at'] ? ', last used ' . $e(substr($pk['last_used_at'], 0, 10)) : '' ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <label class="stack">Name this device <input id="passkey-label" value="My phone" maxlength="60"></label>
    <p><button type="button" class="primary" data-passkey="register">Add a passkey</button></p>
  </article>

  <article class="card">
    <h2 class="h3">Authenticator app</h2>
    <?php if ($hasTotp): ?>
      <p class="pill good">Set up</p>
      <p>Codes from your authenticator app work for sign-in.</p>
    <?php elseif ($totpUri): ?>
      <p>Scan this with an authenticator app (for example Google Authenticator or Microsoft Authenticator), then enter the 6-digit code it shows.</p>
      <div class="qr" data-qr="<?= $e($totpUri) ?>" role="img" aria-label="QR code for your authenticator app"></div>
      <details><summary>Can't scan? Enter this key</summary><p class="mono"><?= $e(preg_replace('/.*secret=([A-Z2-7]+).*/', '$1', $totpUri)) ?></p></details>
      <form method="post" action="/security/totp" class="form">
        <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
        <label>Code from the app <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required></label>
        <button class="primary">Confirm</button>
      </form>
    <?php else: ?>
      <p>Get 6-digit codes from an app on your phone. Works with no network.</p>
      <p><a class="button" href="/security/setup?totp=1">Set up an authenticator app</a></p>
    <?php endif; ?>
  </article>
</div>
<script src="/assets/vendor/qrcode-generator-1.4.4.js" defer></script>
<script src="/assets/js/qr.js" defer></script>
<script src="/assets/js/passkey.js" defer></script>
