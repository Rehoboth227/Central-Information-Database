<?php /** @var ?string $error @var string $username */ ?>
<section class="narrow">
  <h1>Sign in</h1>
  <p class="lead">For registrars and officers. Every sign-in and every record you open is logged.</p>
  <?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
  <form method="post" action="/login" class="form">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <label>Username <input name="username" autocomplete="username" required value="<?= $e($username) ?>"></label>
    <label>Password <input name="password" type="password" autocomplete="current-password" required></label>
    <button class="primary">Sign in</button>
  </form>
</section>
