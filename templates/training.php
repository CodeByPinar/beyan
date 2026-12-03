<?php
use Beyan\Auth;
use Beyan\Training;
$pct = (int) $m['pct'];
?>
<div class="page-head">
  <div>
    <h1>Eğitim ve farkındalık</h1>
    <p class="muted">Yetkinlik ve farkındalık (madde 7.2, 7.3; Ek A 6.3). Hücre "geçerli" sayılır ancak son başarılı kaydın süresi dolmamışsa.</p>
  </div>
  <div class="actions">
    <a class="btn" href="/training/matrix.csv<?= $dept ? '?dept=' . e(rawurlencode($dept)) : '' ?>">CSV indir</a>
    <?php if (Auth::can('edit')): ?><a class="btn btn-primary" href="/trainings">Tamamlama kaydet</a><?php endif; ?>
  </div>
</div>
<?= Beyan\View::partial('_training_tabs', ['on' => 'matrix']) ?>

<section class="kpis">
  <span class="kpi <?= $pct < $target ? ($pct < $target - 20 ? 'kpi-crit' : 'kpi-warn') : '' ?>"><span class="kpi-label">Eğitim uyumu</span><span class="kpi-value">%<?= $pct ?></span><span class="kpi-note">hedef %<?= (int) $target ?> · <?= (int) $m['compliant'] ?>/<?= (int) $m['required'] ?> zorunlu hücre</span></span>
  <a class="kpi <?= $ackPct < $target ? 'kpi-warn' : '' ?>" href="/acks"><span class="kpi-label">Politika onayı</span><span class="kpi-value">%<?= (int) $ackPct ?></span><span class="kpi-note"><?= count($acks) ?> belge</span></a>
  <a class="kpi" href="/people"><span class="kpi-label">Etkin personel</span><span class="kpi-value"><?= (int) $people ?></span></a>
  <a class="kpi" href="/trainings"><span class="kpi-label">Zorunlu eğitim</span><span class="kpi-value"><?= count($m['trainings']) ?></span></a>
</section>

<?php if ($m['byDept']): ?>
<section class="card">
  <h2>Departmanlara göre</h2>
  <table class="list compact">
    <thead><tr><th>Departman</th><th class="num">Uyum</th><th class="wide"></th></tr></thead>
    <tbody>
    <?php foreach ($m['byDept'] as $d => [$ok, $n]): $p = $n ? (int) round($ok * 100 / $n) : 100; ?>
      <tr><td><a href="/training?dept=<?= e(rawurlencode($d)) ?>"><?= e($d) ?></a></td><td class="num">%<?= $p ?> <span class="muted small"><?= $ok ?>/<?= $n ?></span></td><td><?= pct_bar($p) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>

<form class="filters" method="get" action="/training">
  <select name="dept"><?= options(array_combine($depts, $depts) ?: [], $dept, 'Tüm departmanlar') ?></select>
  <button class="btn">Süz</button>
</form>

<?php if (!$m['trainings'] || !$m['people']): ?>
  <section class="card empty"><p class="muted">Matris için en az bir zorunlu eğitim ve bir etkin personel gerekir.
    <?php if (Auth::can('edit')): ?><a href="/trainings/new">Eğitim tanımla</a> · <a href="/people/import">Personel içe aktar</a><?php endif; ?></p></section>
<?php else: ?>
<div class="table-wrap">
  <table class="list matrix">
    <thead>
      <tr><th>Personel</th><th>Departman</th>
        <?php foreach ($m['trainings'] as $t): [$ok, $n] = $m['byTraining'][$t['id']] ?? [0, 0]; ?>
          <th class="center"><a href="/trainings/<?= e($t['code']) ?>" title="<?= e($t['title']) ?>"><?= e($t['code']) ?></a><div class="muted small"><?= e(mb_strimwidth($t['title'], 0, 22, '…')) ?></div><div class="small"><?= $n ? '%' . (int) round($ok * 100 / $n) : '—' ?></div></th>
        <?php endforeach; ?>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($m['people'] as $pe): ?>
      <tr>
        <td class="nowrap"><a href="/people/<?= (int) $pe['id'] ?>"><?= e($pe['name']) ?></a> <span class="muted small"><?= e($pe['sicil']) ?></span></td>
        <td class="small"><?= e($pe['department']) ?></td>
        <?php foreach ($m['trainings'] as $t): $c = $m['cells'][$pe['id']][$t['id']] ?? null; ?>
          <?php if ($c === null): ?><td class="center cell-na" title="Kapsam dışı">·</td>
          <?php else: [$lbl, $tone] = Training::CELL[$c['state']]; ?>
            <td class="center"><span class="dotcell t-<?= $tone ?>" title="<?= e($lbl . ($c['date'] ? ' · ' . fmt_date($c['date']) : '') . ($c['expires'] ? ' · bitiş ' . fmt_date($c['expires']) : '')) ?>"><?= e($lbl) ?></span></td>
          <?php endif; ?>
        <?php endforeach; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<p class="muted small"><?php foreach (Training::CELL as [$l, $t]): ?><span class="dotcell t-<?= $t ?>"><?= e($l) ?></span> <?php endforeach; ?> · "Süresi doluyor": 30 gün içinde</p>
<?php endif; ?>
