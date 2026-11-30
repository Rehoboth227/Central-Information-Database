<?php
/** @var array $snap @var string $area @var array $dims @var array $areas @var array $lgas */
$pop = $dims['POPULATION']['ALL'] ?? 0;
$pct = fn (int $n, int $of) => $of > 0 ? number_format(100 * $n / $of, 1) . '%' : '–';
$num = fn (int $n) => number_format($n);
// Bars are inline SVG: the site's Content-Security-Policy forbids inline style attributes.
$bar = fn (float $w, string $cls = '', bool $right = false) => '<svg class="bar ' . $cls . '" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true" focusable="false">'
    . '<rect x="' . ($right ? round(100 - $w, 2) : 0) . '" width="' . round(max($w, 0.6), 2) . '" height="10" rx="1"/></svg>';
$areaName = fn (string $a) => $t('stats.area.' . $a);
$cat = fn (string $dim, string $c) => in_array($dim, ['BLOOD_GROUP', 'GENOTYPE', 'AGE_BAND'], true) && !in_array($c, ['NOT_RECORDED', 'SUPPRESSED'], true)
    ? $e($c) : $t('stats.cat.' . $c);
$bars = function (string $dim, array $order = []) use ($dims, $e, $t, $cat, $pct, $num, $bar) {
    $rows = $dims[$dim] ?? [];
    if ($order) {
        $rows = array_replace(array_intersect_key(array_flip($order), $rows), $rows);
    }
    $total = array_sum($rows);
    $max = max($rows ?: [1]);
    $html = '<table class="bars"><tbody>';
    foreach ($rows as $c => $n) {
        $html .= '<tr><th scope="row">' . $cat($dim, (string) $c) . '</th><td class="bar-cell">' . $bar(100 * $n / $max, $c === 'SUPPRESSED' ? 'muted' : '') . '</td>'
            . '<td class="num">' . $num($n) . '</td><td class="num hint">' . $pct($n, $total) . '</td></tr>';
    }
    return $html . '</tbody></table>';
};
$adults = ($dims['AGE_GROUP']['18_64'] ?? 0) + ($dims['AGE_GROUP']['65_PLUS'] ?? 0);
$carriers = ($dims['GENOTYPE']['AS'] ?? 0) + ($dims['GENOTYPE']['AC'] ?? 0);
$genotyped = array_sum(array_diff_key($dims['GENOTYPE'] ?? [], ['NOT_RECORDED' => 0, 'SUPPRESSED' => 0]));
?>
<h1><?= $t('stats.title') ?></h1>
<p class="lead"><?= $t('stats.lead', ['date' => substr($snap['taken_at'], 0, 10)]) ?></p>

<nav class="chips" aria-label="<?= $t('stats.area_label') ?>">
  <?php foreach (Cis\Web\StatsController::AREAS as $a): ?>
    <a href="/stats?area=<?= $e($a) ?>" <?= $a === $area ? 'aria-current="page"' : '' ?>><?= $areaName($a) ?></a>
  <?php endforeach; ?>
</nav>

<div class="grid kpis">
  <article class="card"><h2 class="h3"><?= $t('stats.kpi.registered') ?></h2><p class="big"><?= $num($pop) ?></p></article>
  <article class="card"><h2 class="h3"><?= $t('stats.kpi.under18') ?></h2><p class="big"><?= $pct($dims['AGE_GROUP']['UNDER_18'] ?? 0, $pop) ?></p></article>
  <article class="card"><h2 class="h3"><?= $t('stats.kpi.women') ?></h2><p class="big"><?= $pct($dims['SEX']['F'] ?? 0, $pop) ?></p></article>
  <article class="card"><h2 class="h3"><?= $t('stats.kpi.banked') ?></h2><p class="big"><?= $pct($dims['BVN_LINKED']['YES'] ?? 0, $adults) ?></p><p class="hint"><?= $t('stats.kpi.banked_hint') ?></p></article>
</div>

<?php if ($area === 'all' && $areas): ?>
<section aria-labelledby="areas-h">
  <h2 id="areas-h"><?= $t('stats.by_territory') ?></h2>
  <table class="bars"><tbody>
    <?php $max = max($areas); foreach ($areas as $node => $n): ?>
      <tr><th scope="row"><a href="/stats?area=<?= $e($node) ?>"><?= $areaName($node) ?></a></th><td class="bar-cell"><?= $bar(100 * $n / $max) ?></td><td class="num"><?= $num((int) $n) ?></td><td class="num hint"><?= $pct((int) $n, $pop) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table>
</section>
<?php endif; ?>

<section aria-labelledby="pyr-h">
  <h2 id="pyr-h"><?= $t('stats.pyramid') ?></h2>
  <p class="hint"><?= $t('stats.pyramid_hint') ?></p>
  <?php $ps = $dims['AGE_SEX'] ?? []; $pmax = max(array_diff_key($ps, ['SUPPRESSED' => 0]) ?: [1]); ?>
  <table class="pyramid">
    <thead><tr><th scope="col" class="num"><?= $t('stats.cat.M') ?></th><th scope="col"><?= $t('stats.age') ?></th><th scope="col"><?= $t('stats.cat.F') ?></th></tr></thead>
    <tbody>
      <?php foreach (array_reverse(Cis\Stats\SnapshotBuilder::AGE_BANDS) as $band): $m = $ps["M:{$band}"] ?? null; $f = $ps["F:{$band}"] ?? null; ?>
        <tr>
          <td class="left"><span class="num-label"><?= $m === null ? '·' : $num($m) ?></span><?= $bar($m ? 100 * $m / $pmax : 0, 'm', true) ?></td>
          <th scope="row"><?= $e($band) ?></th>
          <td><?= $bar($f ? 100 * $f / $pmax : 0, 'f') ?><span class="num-label"><?= $f === null ? '·' : $num($f) ?></span></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php if (isset($ps['SUPPRESSED'])): ?><p class="hint"><?= $t('stats.suppressed_note', ['n' => $num($ps['SUPPRESSED'])]) ?></p><?php endif; ?>
</section>

<?php if ($lgas): ?>
<section aria-labelledby="lga-h">
  <h2 id="lga-h"><?= $t('stats.by_lga') ?></h2>
  <div class="table-scroll">
  <table class="bars">
    <thead><tr><th scope="col"><?= $t('stats.lga') ?></th><th scope="col"></th><th scope="col" class="num"><?= $t('stats.people') ?></th><th scope="col" class="num"><?= $t('stats.kpi.under18') ?></th></tr></thead>
    <tbody>
      <?php $lmax = max(array_map(fn ($x) => $x['ALL'] ?? 0, $lgas) ?: [1]); foreach ($lgas as $lga => $c): if (!isset($c['ALL'])) continue; ?>
        <tr><th scope="row"><?= $e($lga) ?></th><td class="bar-cell"><?= $bar(100 * $c['ALL'] / $lmax) ?></td>
          <td class="num"><?= $num($c['ALL']) ?></td><td class="num hint"><?= isset($c['UNDER_18']) ? $pct($c['UNDER_18'], $c['ALL']) : '·' ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php endif; ?>

<div class="grid two">
  <section class="card" aria-labelledby="geno-h">
    <h2 id="geno-h" class="h3"><?= $t('stats.genotype') ?></h2>
    <p class="hint"><?= $t('stats.genotype_hint', ['carriers' => $pct($carriers, $genotyped), 'ss' => isset($dims['GENOTYPE']['SS']) ? $num($dims['GENOTYPE']['SS']) : '<10']) ?></p>
    <?= $bars('GENOTYPE', ['AA', 'AS', 'AC', 'SS', 'SC', 'CC']) ?>
  </section>
  <section class="card" aria-labelledby="blood-h">
    <h2 id="blood-h" class="h3"><?= $t('stats.blood') ?></h2>
    <?= $bars('BLOOD_GROUP', ['O+', 'A+', 'B+', 'AB+', 'O-', 'A-', 'B-', 'AB-']) ?>
  </section>
  <section class="card" aria-labelledby="inc-h">
    <h2 id="inc-h" class="h3"><?= $t('stats.income') ?></h2>
    <p class="hint"><?= $t('stats.income_hint') ?></p>
    <?= $bars('INCOME', ['BELOW_50K', '50K_150K', '150K_500K', '500K_1_5M', 'ABOVE_1_5M', 'NOT_STATED']) ?>
  </section>
  <section class="card" aria-labelledby="rel-h">
    <h2 id="rel-h" class="h3"><?= $t('stats.religion') ?></h2>
    <p class="hint"><?= $t('stats.religion_hint') ?></p>
    <?= $bars('RELIGION', ['CHRISTIANITY', 'ISLAM', 'TRADITIONAL', 'OTHER', 'NONE', 'NOT_STATED']) ?>
  </section>
</div>

<section class="method" aria-labelledby="m-h">
  <h2 id="m-h" class="h3"><?= $t('stats.method') ?></h2>
  <ul>
    <li><?= $t('stats.method.register') ?></li>
    <li><?= $t('stats.method.small') ?></li>
    <li><?= $t('stats.method.optin') ?></li>
    <li><?= $t('stats.method.ledger') ?></li>
  </ul>
  <p><a class="button" href="/stats/data.csv"><?= $t('stats.download') ?></a></p>
</section>
