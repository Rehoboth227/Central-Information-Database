<?php /** @var bool $dev */ ?>
<h1>Nigeria Unified Identity Platform</h1>
<p class="lead">One identity, held safely: each agency keeps its own data, every look is recorded, and you can see who looked.</p>
<div class="grid">
  <article class="card">
    <h2 class="h3">Your Nigeria ID</h2>
    <p>See your record, who has looked at it, and get your digital ID card.</p>
    <p><a class="button" href="/citizen">Sign in with your NIN</a></p>
  </article>
  <article class="card">
    <h2 class="h3">Check an ID card</h2>
    <p>For banks, hospitals and officers. Works without internet.</p>
    <p><a class="button" href="/verify/">Verify a card</a></p>
  </article>
  <article class="card">
    <h2 class="h3">Officers</h2>
    <p>Registrars and agency staff. A second factor is required.</p>
    <p><a class="button" href="/login">Officer sign-in</a></p>
  </article>
  <article class="card">
    <h2 class="h3">Enrolment kit</h2>
    <p>Register people where there is no network.</p>
    <p><a class="button" href="/kit/">Open the kit</a></p>
  </article>
  <?php if ($dev): ?>
    <article class="card">
      <h2 class="h3">Pilot tools</h2>
      <p>Simulated phone network for demonstrations.</p>
      <p><a href="/ussd/">USSD simulator (pilot code *000*1#)</a><br><a href="/dev/sms">SMS inbox</a></p>
    </article>
  <?php endif; ?>
</div>
