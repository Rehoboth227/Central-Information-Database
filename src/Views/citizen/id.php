<?php /** @var ?string $token @var ?array $claims @var ?string $error */
$s = $claims['vc']['credentialSubject'] ?? null;
?>
<p><a href="/me">← Your record</a></p>
<h1>Digital ID card</h1>
<p class="lead">A card with a QR code signed by the identity service. Banks, hospitals and officers can check it with no internet.</p>
<?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>

<?php if ($token): ?>
  <article class="idcard" aria-label="Digital ID card">
    <header><strong>FEDERAL REPUBLIC OF NIGERIA</strong><span>National Identity · Pilot</span></header>
    <div class="idbody">
      <dl>
        <dt>Surname</dt><dd><?= $e(strtoupper($s['family_name'])) ?></dd>
        <dt>Given names</dt><dd><?= $e(trim($s['given_name'] . ' ' . ($s['middle_name'] ?? ''))) ?></dd>
        <dt>Date of birth</dt><dd><?= $e($s['birthdate']) ?></dd>
        <dt>Sex</dt><dd><?= $e($s['sex']) ?></dd>
        <dt>NIN</dt><dd class="mono"><?= $e($s['nin']) ?></dd>
        <dt>Valid until</dt><dd><?= $e(gmdate('Y-m-d', $claims['exp'])) ?></dd>
      </dl>
      <div class="qr" data-qr="<?= $e($token) ?>" data-qr-level="L" role="img" aria-label="Signed QR code"></div>
    </div>
  </article>
  <p class="row"><button type="button" class="primary" id="print-card">Print or save as PDF</button></p>
  <details><summary>Copy the code as text</summary><textarea readonly rows="5" class="mono token"><?= $e($token) ?></textarea></details>
  <p class="hint">Getting a new card cancels earlier ones. Anyone can check this card at <a href="/verify/">/verify</a>.</p>
  <script src="/assets/vendor/qrcode-generator-1.4.4.js" defer></script>
  <script src="/assets/js/qr.js" defer></script>
  <script src="/assets/js/print.js" defer></script>
<?php else: ?>
  <form method="post" class="form">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <button class="primary">Get my digital ID card</button>
  </form>
  <p class="hint">Valid for one year. Getting a new card cancels earlier ones.</p>
<?php endif; ?>
