<?php /** @var array $flags @var ?string $error @var array $old */
$agency = $user['agency'];
$today = date('Y-m-d');
?>
<h1>Security · <?= $e(Cis\Security\CourtOrders::AGENCIES[$agency] ?? $agency) ?></h1>
<p class="lead">Every lookup and every flag must cite a court order for this person, for your agency, for that purpose. Lookups are kept in a sealed log that the court reviews.</p>
<?php if ($error): ?><p class="banner bad" role="alert">Refused: <?= $e($error) ?></p><?php endif; ?>

<div class="grid two">
  <form method="post" action="/security/lookup" class="form card">
    <h2 class="h3">Look up a person</h2>
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <label>NIN <input name="nin" inputmode="numeric" maxlength="11" required value="<?= $e(($old['form'] ?? '') === 'lookup' ? ($old['nin'] ?? '') : '') ?>"></label>
    <label>Court order reference <input name="court_reference" required value="<?= $e(($old['form'] ?? '') === 'lookup' ? ($old['court_reference'] ?? '') : '') ?>"></label>
    <label>Purpose <span class="hint">case number or investigation</span><input name="purpose" required maxlength="200"></label>
    <input type="hidden" name="form" value="lookup">
    <button class="primary">Look up</button>
  </form>

  <form method="post" action="/security/flags" class="form card">
    <h2 class="h3">Set a flag</h2>
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <label>NIN <input name="nin" inputmode="numeric" maxlength="11" required></label>
    <label>Kind
      <select name="flag_type">
        <option value="TRAVEL_BAN">Travel ban — stop at the border</option>
        <option value="WATCHLIST">Watchlist — refer to an officer</option>
        <option value="MISSING_PERSON">Missing person</option>
      </select>
    </label>
    <label>Court order reference <input name="court_reference" required></label>
    <label>Reason <span class="hint">seen only by your agency and the court</span><textarea name="reason" rows="2" required></textarea></label>
    <div class="row">
      <label>Review by <input type="date" name="review_on" required min="<?= $e($today) ?>"></label>
      <label>Ends on <input type="date" name="expires_on" required min="<?= $e($today) ?>"></label>
    </div>
    <button class="primary">Set flag</button>
  </form>
</div>

<section aria-labelledby="flags-h" id="flags">
  <h2 id="flags-h">Your agency's flags</h2>
  <div class="table-scroll">
    <table class="list">
      <thead><tr><th scope="col">NIN</th><th scope="col">Kind</th><th scope="col">Order</th><th scope="col">Review</th><th scope="col">Ends</th><th scope="col">State</th><th scope="col"></th></tr></thead>
      <tbody>
        <?php foreach ($flags as $f): ?>
          <tr>
            <td class="mono"><?= $e($f['nin']) ?></td>
            <td><?= $e(str_replace('_', ' ', strtolower($f['flag_type']))) ?></td>
            <td class="mono"><?= $e($f['court_reference']) ?></td>
            <td><?= $e($f['review_on']) ?><?= $f['review_overdue'] && $f['in_force'] ? ' <span class="tag">overdue</span>' : '' ?></td>
            <td><?= $e($f['expires_on']) ?></td>
            <td><?= $f['removed_at'] ? 'Removed' : ($f['in_force'] ? '<span class="pill bad">In force</span>' : ($f['order_revoked'] ? 'Order revoked' : 'Expired')) ?></td>
            <td>
              <?php if (!$f['removed_at']): ?>
                <form method="post" action="/security/flags/<?= $e($f['id']) ?>/remove" class="inline-form">
                  <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                  <input name="reason" placeholder="Reason" required aria-label="Reason for removal">
                  <button class="secondary">Remove</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$flags): ?><tr><td colspan="7">No flags.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
