<?php /** @var ?string $token @var ?array $claims @var ?string $error */
$s = $claims['vc']['credentialSubject'] ?? null;
?>
<p><a href="/me"><?= $t('id.back') ?></a></p>
<h1><?= $t('id.title') ?></h1>
<p class="lead"><?= $t('id.lead') ?></p>
<?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>

<?php if ($token): ?>
  <article class="idcard" aria-label="<?= $t('id.title') ?>">
    <header><strong><?= $t('id.country') ?></strong><span><?= $t('id.kind') ?></span></header>
    <div class="idbody">
      <dl>
        <dt><?= $t('id.surname') ?></dt><dd><?= $e(strtoupper($s['family_name'])) ?></dd>
        <dt><?= $t('id.given') ?></dt><dd><?= $e(trim($s['given_name'] . ' ' . ($s['middle_name'] ?? ''))) ?></dd>
        <dt><?= $t('id.dob') ?></dt><dd><?= $e($s['birthdate']) ?></dd>
        <dt><?= $t('id.sex') ?></dt><dd><?= $e($s['sex']) ?></dd>
        <dt><?= $t('id.nin') ?></dt><dd class="mono"><?= $e($s['nin']) ?></dd>
        <dt><?= $t('id.valid') ?></dt><dd><?= $e(gmdate('Y-m-d', $claims['exp'])) ?></dd>
      </dl>
      <div class="qr" data-qr="<?= $e($token) ?>" data-qr-level="L" role="img" aria-label="<?= $t('id.qr_label') ?>"></div>
    </div>
  </article>
  <p class="row"><button type="button" class="primary" id="print-card"><?= $t('id.print') ?></button></p>
  <details><summary><?= $t('id.copy') ?></summary><textarea readonly rows="5" class="mono token"><?= $e($token) ?></textarea></details>
  <p class="hint"><?= $t('id.note') ?></p>
  <script src="/assets/vendor/qrcode-generator-1.4.4.js" defer></script>
  <script src="/assets/js/qr.js" defer></script>
  <script src="/assets/js/print.js" defer></script>
<?php else: ?>
  <form method="post" class="form">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <button class="primary"><?= $t('id.get') ?></button>
  </form>
  <p class="hint"><?= $t('id.get_note') ?></p>
<?php endif; ?>
