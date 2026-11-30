<?php /** @var ?string $error @var bool $hasTotp @var bool $hasPasskey */ ?>
<section class="narrow">
  <h1>Confirm it is you</h1>
  <p class="lead">Use the passkey on your device, or a code from your authenticator app.</p>
  <?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
  <p id="passkey-msg" class="banner bad" role="alert" hidden></p>
  <?php if ($hasPasskey): ?>
    <p><button type="button" class="primary" data-passkey="login">Use my passkey</button></p>
  <?php endif; ?>
  <?php if ($hasTotp): ?>
    <form method="post" action="/login/verify" class="form">
      <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
      <label>Authenticator code <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required></label>
      <button class="<?= $hasPasskey ? 'secondary' : 'primary' ?>">Continue</button>
    </form>
  <?php endif; ?>
  <p class="hint">Lost your device? Visit an enrolment centre with your NIN slip; a registrar can reset your sign-in.</p>
</section>
<script src="/assets/js/passkey.js" defer></script>
