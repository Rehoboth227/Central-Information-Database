<?php /** @var array $person */ ?>
<h1>Hello, <?= $e($person['first_name']) ?></h1>
<div class="grid two">
  <article class="card">
    <h2 class="h3">Your record</h2>
    <dl>
      <dt>NIN</dt><dd class="mono">•••••••<?= $e(substr($person['nin'], -4)) ?></dd>
      <dt>Status</dt><dd><?= $person['status'] === 'active' ? 'Active' : 'Provisional — being checked' ?></dd>
    </dl>
  </article>
  <article class="card">
    <h2 class="h3">See everything</h2>
    <p>You signed in with an SMS code. To see your full record, who has looked at it and your digital ID, add a passkey or an authenticator app. This protects you if someone takes over your phone number.</p>
    <p><a class="button" href="/security/setup">Add a passkey or app</a></p>
  </article>
</div>
