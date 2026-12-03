<?php
use Beyan\Auth;
use Beyan\Frameworks;
$tab = static fn (string $k, string $l) => '<a href="/compliance/' . e($fw['code']) . ($k ? '?state=' . $k : '') . '"' . ($state === $k ? ' class="on"' : '') . '>' . e($l) . '</a>';
?>
<p class="crumbs"><a href="/compliance">Mevzuat eşleme</a></p>
<div class="page-head">
  <div>
    <h1><?= e($fw['name']) ?></h1>
    <p class="muted"><?= e($fw['issuer']) ?> · <?= e($fw['version_label']) ?><?= (int) $fw['is_active'] ? '' : ' · <b>izlenmiyor</b>' ?></p>
    <?php if ($fw['description']): ?><p class="small"><?= e($fw['description']) ?></p><?php endif; ?>
  </div>
  <div class="actions">
    <a class="btn" href="/compliance/<?= e($fw['code']) ?>.csv">CSV</a>
    <a class="btn" href="/compliance/<?= e($fw['code']) ?>/print">Uyum raporu</a>
    <?php if (Auth::can('admin')): ?>
      <a class="btn" href="/compliance/<?= e($fw['code']) ?>/import">İçe aktar</a>
      <form method="post" action="/compliance/<?= e($fw['code']) ?>/toggle"><?= csrf_field() ?><button class="btn btn-ghost"><?= (int) $fw['is_active'] ? 'İzlemeyi durdur' : 'İzle' ?></button></form>
    <?php endif; ?>
  </div>
</div>

<section class="kpis">
  <span class="kpi"><span class="kpi-label">Kapsama</span><span class="kpi-value">%<?= (int) $sum['pct'] ?></span><span class="kpi-note"><?= (int) $sum['total'] ?> gereksinim</span></span>
  <?php foreach (['met', 'partial', 'gap', 'unmapped'] as $k): [$l, $tone] = Frameworks::STATES[$k]; ?>
    <a class="kpi<?= $k === 'gap' && $sum['gap'] ? ' kpi-crit' : ($k === 'unmapped' && $sum['unmapped'] ? ' kpi-warn' : '') ?>" href="/compliance/<?= e($fw['code']) ?>?state=<?= $k ?>"><span class="kpi-label"><?= e($l) ?></span><span class="kpi-value"><?= (int) $sum[$k] ?></span></a>
  <?php endforeach; ?>
  <a class="kpi<?= $sum['conflicts'] ? ' kpi-crit' : '' ?>" href="/compliance/<?= e($fw['code']) ?>?state=conflict"><span class="kpi-label">SoA ile çelişki</span><span class="kpi-value"><?= (int) $sum['conflicts'] ?></span></a>
</section>

<nav class="tabs">
  <?= $tab('', 'Tümü') ?><?= $tab('gap', 'Boşluk') ?><?= $tab('partial', 'Kısmen') ?><?= $tab('met', 'Karşılanıyor') ?><?= $tab('unmapped', 'Eşlenmemiş') ?><?= $tab('na', 'Kapsam dışı') ?><?= $tab('conflict', 'Çelişki') ?>
</nav>

<?php if (!$groups): ?><section class="card empty"><p class="muted">Bu süzgece uyan gereksinim yok.</p></section><?php endif; ?>
<?php foreach ($groups as $g => $list): ?>
  <section class="card">
    <h2><?= e($g) ?></h2>
    <table class="list compact">
      <thead><tr><th>Ref</th><th>Gereksinim</th><th>Ek A / madde</th><th class="wide">Kapsama</th><th>Durum</th></tr></thead>
      <tbody>
      <?php foreach ($list as $r): [$l, $tone] = Frameworks::STATES[$r['state']]; ?>
        <tr<?= $r['conflicts'] ? ' class="row-crit"' : '' ?>>
          <td class="code nowrap"><a href="/compliance/<?= e($fw['code']) ?>/<?= (int) $r['id'] ?>"><?= e($r['ref']) ?></a></td>
          <td><?= e($r['title']) ?><?php if ($r['note']): ?><div class="muted small"><?= e(mb_strimwidth($r['note'], 0, 120, '…')) ?></div><?php endif; ?></td>
          <td class="codes small">
            <?php foreach ($r['controls'] as $c): ?><a href="/controls/<?= e($c['code']) ?>" class="<?= in_array($c['code'], $r['conflicts'], true) ? 'penalty' : '' ?>" title="<?= e($c['title']) ?>"><?= e($c['code']) ?></a><?php endforeach; ?>
            <?php foreach ($r['clauses'] as $c): ?><a href="/clauses/<?= e($c['code']) ?>" title="<?= e($c['title']) ?>">M.<?= e($c['code']) ?></a><?php endforeach; ?>
          </td>
          <td><?= $r['state'] === 'na' ? '<span class="muted small">—</span>' : pct_bar((int) $r['pct']) ?></td>
          <td class="nowrap"><span class="badge t-<?= $tone ?>"><?= e($l) ?></span><?= $r['state'] !== 'na' && $r['state'] !== 'unmapped' ? ' <span class="small">%' . (int) $r['pct'] . '</span>' : '' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
<?php endforeach; ?>
