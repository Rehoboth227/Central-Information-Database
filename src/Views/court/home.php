<?php /** @var ?string $error @var array $old @var array $orders @var array $sealed @var array $flags @var array $redress */
$A = Cis\Security\CourtOrders::AGENCIES; $S = Cis\Security\CourtOrders::SCOPES;
?>
<h1>Court · <?= $e($user['agency']) ?></h1>
<p class="lead">Orders that authorise security work, the sealed log of every lookup made under them, flags in force, and requests to lift restrictions.</p>
<?php if ($error): ?><p class="banner bad" role="alert"><?= $e($error) ?></p><?php endif; ?>

<?php if ($redress): ?>
<section aria-labelledby="redress-h">
  <h2 id="redress-h">Requests to lift restrictions <span class="pill bad"><?= count($redress) ?></span></h2>
  <?php foreach ($redress as $r): ?>
    <form method="post" class="form card">
      <input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="redress"><input type="hidden" name="id" value="<?= $e($r['id']) ?>">
      <p><strong>NIN <?= $e($r['nin']) ?></strong> · submitted <?= $e(substr($r['submitted_at'], 0, 10)) ?> · flags in force: <?= $e($r['active_flags']) ?>
        <?= $r['justice_reference'] ? ' · Justice Department reference ' . $e($r['justice_reference']) : ' · no Justice Department reference' ?></p>
      <blockquote><?= $e($r['statement']) ?></blockquote>
      <div class="row">
        <label class="choice"><input type="radio" name="decision" value="GRANTED" required> Grant — lift all flags</label>
        <label class="choice"><input type="radio" name="decision" value="REFUSED"> Refuse</label>
      </div>
      <label>Reason <input name="note" required></label>
      <button class="primary">Record decision</button>
    </form>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<section aria-labelledby="new-h">
  <h2 id="new-h">Issue an order</h2>
  <form method="post" class="form card">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="create">
    <div class="grid two">
      <label>Reference <input name="reference" required placeholder="FHC/ABJ/CS/101/2026" value="<?= $e($old['reference'] ?? '') ?>"></label>
      <label>Person's NIN <input name="subject_nin" inputmode="numeric" maxlength="11" required value="<?= $e($old['subject_nin'] ?? '') ?>"></label>
      <label>Agency <select name="agency"><?php foreach ($A as $k => $v): ?><option value="<?= $e($k) ?>"><?= $e($v) ?></option><?php endforeach; ?></select></label>
      <label>Allows <select name="scope"><?php foreach ($S as $k => $v): ?><option value="<?= $e($k) ?>"><?= $e($v) ?></option><?php endforeach; ?></select></label>
      <label>Ends on <span class="hint">at most a year; renew if needed</span><input type="date" name="expires_on" required min="<?= $e(date('Y-m-d', strtotime('+1 day'))) ?>" max="<?= $e(date('Y-m-d', strtotime('+365 days'))) ?>"></label>
    </div>
    <button class="primary">Issue order</button>
  </form>
</section>

<section aria-labelledby="orders-h">
  <h2 id="orders-h">Orders</h2>
  <div class="table-scroll"><table class="list">
    <thead><tr><th scope="col">Reference</th><th scope="col">NIN</th><th scope="col">Agency</th><th scope="col">Allows</th><th scope="col">Ends</th><th scope="col">Lookups</th><th scope="col">State</th></tr></thead>
    <tbody>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td class="mono"><?= $e($o['reference']) ?></td><td class="mono"><?= $e($o['nin']) ?></td><td><?= $e($o['issued_for_agency']) ?></td>
          <td><?= $e(str_replace('_', ' ', strtolower($o['scope']))) ?></td><td><?= $e($o['expires_on']) ?></td><td class="num"><?= $e($o['uses']) ?></td>
          <td>
            <?php if ($o['in_force']): ?>
              <form method="post" class="inline-form"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="revoke"><input type="hidden" name="reference" value="<?= $e($o['reference']) ?>">
                <input name="reason" placeholder="Reason" required aria-label="Reason for revoking"><button class="secondary">Revoke</button></form>
            <?php else: ?><?= $o['revoked_at'] ? 'Revoked' : 'Expired' ?><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$orders): ?><tr><td colspan="7">No orders yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

<section aria-labelledby="flags-h">
  <h2 id="flags-h">Flags in force</h2>
  <div class="table-scroll"><table class="list">
    <thead><tr><th scope="col">NIN</th><th scope="col">Kind</th><th scope="col">Agency</th><th scope="col">Order</th><th scope="col">Review by</th><th scope="col">Ends</th></tr></thead>
    <tbody>
      <?php foreach ($flags as $f): ?>
        <tr><td class="mono"><?= $e($f['nin']) ?></td><td><?= $e(str_replace('_', ' ', strtolower($f['flag_type']))) ?></td><td><?= $e($f['agency']) ?></td>
          <td class="mono"><?= $e($f['court_reference']) ?></td><td><?= $e($f['review_on']) ?><?= $f['overdue'] ? ' <span class="tag">overdue</span>' : '' ?></td><td><?= $e($f['expires_on']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$flags): ?><tr><td colspan="6">None.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>

<section aria-labelledby="sealed-h">
  <h2 id="sealed-h">Sealed log</h2>
  <p class="hint">Every security lookup and every border match. The people concerned cannot see these entries.</p>
  <div class="table-scroll"><table class="list">
    <thead><tr><th scope="col">When</th><th scope="col">Agency</th><th scope="col">NIN</th><th scope="col">Order</th><th scope="col">Purpose</th></tr></thead>
    <tbody>
      <?php foreach ($sealed as $s): ?>
        <tr><td><?= $e(substr($s['at'], 0, 16)) ?></td><td><?= $e($s['agency']) ?></td><td class="mono"><?= $e($s['nin']) ?></td><td class="mono"><?= $e($s['court_reference']) ?></td><td><?= $e($s['purpose']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$sealed): ?><tr><td colspan="5">Empty.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
