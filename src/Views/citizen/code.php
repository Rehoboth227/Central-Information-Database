<?php /** @var ?string $error @var string $phone */ ?>
<section class="narrow">
  <h1>Enter your code</h1>
  <p class="lead">We sent a 6-digit code to <?= $e($phone) ?>. It expires in 5 minutes.</p>
  <?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
  <form method="post" action="/citizen/code" class="form">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <label>Code <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required autofocus></label>
    <button class="primary">Continue</button>
  </form>
  <p><a href="/citizen">Send a new code</a></p>
</section>
