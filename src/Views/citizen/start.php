<?php /** @var ?string $error @var string $nin @var string $dob */ ?>
<section class="narrow">
  <h1>Sign in to your Nigeria ID</h1>
  <p class="lead">See your record, who has looked at it, and your digital ID card.</p>
  <?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>
  <form method="post" action="/citizen" class="form">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <label>NIN <span class="hint">11 digits</span>
      <input name="nin" inputmode="numeric" autocomplete="off" maxlength="11" pattern="[0-9]{11}" required value="<?= $e($nin) ?>">
    </label>
    <label>Date of birth <input name="dob" type="date" required value="<?= $e($dob) ?>"></label>
    <button class="primary">Send me a code by SMS</button>
  </form>
  <p class="hint">No smartphone? Dial the pilot code *000*1# on any phone to check your NIN status.</p>
</section>
