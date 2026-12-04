<?php
use Beyan\Assets;
use Beyan\Auth;
$qs = static fn (array $over): string => '/inventory?' . http_build_query(array_filter(array_merge($f, $over), static fn ($v) => $v !== '' && $v !== null));
?>
<div class="page-head">
  <div>
    <h1>Varlık envanteri</h1>
    <p class="muted">Korunması gereken her şey: bilgiler, yazılımlar, cihazlar, hizmetler, binalar (Ek A 5.9–5.13). Kritiklik; gizlilik, bütünlük ve erişilebilirlik değerlerinin en yükseğidir.</p>
  </div>
  <div class="actions">
    <a class="btn" href="/inventory.csv">CSV indir</a>
    <?php if (Auth::can('edit')): ?><a class="btn btn-primary" href="/inventory/new">Yeni varlık</a><?php endif; ?>
  </div>
</div>

<section class="kpis five">
  <a class="kpi" href="/inventory"><span class="kpi-label">Kullanımda</span><span class="kpi-value"><?= (int) ($stats['total'] ?? 0) ?></span></a>
  <span class="kpi"><span class="kpi-label">Yüksek kritik</span><span class="kpi-value"><?= (int) ($stats['critical_n'] ?? 0) ?></span></span>
  <a class="kpi" href="/inventory?pd=1"><span class="kpi-label">Kişisel veri içeren</span><span class="kpi-value"><?= (int) ($stats['pd_n'] ?? 0) ?></span></a>
  <span class="kpi <?= (int) ($stats['unassessed_n'] ?? 0) ? 'kpi-warn' : '' ?>"><span class="kpi-label">Risk değerlendirmesiz</span><span class="kpi-value"><?= (int) ($stats['unassessed_n'] ?? 0) ?></span></span>
  <span class="kpi <?= (int) ($stats['review_due_n'] ?? 0) ? 'kpi-warn' : '' ?>"><span class="kpi-label">Gözden geçirme gecikmiş</span><span class="kpi-value"><?= (int) ($stats['review_due_n'] ?? 0) ?></span></span>
</section>

<nav class="tabs">
  <?php foreach (['active' => 'Kullanımda', 'retired' => 'Emekli', 'all' => 'Tümü'] as $k => $l): ?>
    <a href="<?= e($qs(['status' => $k])) ?>"<?= $f['status'] === $k ? ' class="on"' : '' ?>><?= e($l) ?></a>
  <?php endforeach; ?>
</nav>

<form class="filters" method="get" action="/inventory">
  <input type="hidden" name="status" value="<?= e($f['status']) ?>">
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Kod, ad, konum">
  <select name="type"><?= options(Assets::TYPES, $f['type'], 'Tüm türler') ?></select>
  <select name="class"><?= options(Assets::CLASSES, $f['class'], 'Tüm sınıflar') ?></select>
  <select name="owner"><?= user_options(id_or_null($f['owner']), true, 'Tüm sahipler') ?></select>
  <label class="check"><input type="checkbox" name="pd" value="1"<?= $f['pd'] === '1' ? ' checked' : '' ?>> Kişisel veri</label>
  <button class="btn">Süz</button>
</form>

<p class="count muted"><?= count($rows) ?> varlık</p>
<?php if (!$rows): ?>
  <section class="card empty"><p class="muted">Bu süzgece uyan varlık yok.</p></section>
<?php else: ?>
<div class="table-wrap">
  <table class="list">
    <thead><tr><th>Kod</th><th>Varlık</th><th>Tür</th><th>Sahip</th><th>Sınıf</th><th class="num">G·B·E</th><th>Kritiklik</th><th class="num">Risk</th><th>Durum</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $a): ?>
      <tr>
        <td class="code"><a href="/inventory/<?= e($a['code']) ?>"><?= e($a['code']) ?></a></td>
        <td><?= e($a['name']) ?>
          <?php if ($a['personal_data']): ?> <span class="badge t-<?= $a['special_category'] ? 'crit' : 'low' ?>"><?= $a['special_category'] ? 'Özel nitelikli KV' : 'Kişisel veri' ?></span><?php endif; ?>
          <?php if ($a['location'] || $a['supplier_name']): ?><div class="muted small"><?= e(implode(' · ', array_filter([$a['location'], $a['supplier_name']]))) ?></div><?php endif; ?></td>
        <td class="small"><?= e(Assets::TYPES[$a['asset_type']]) ?></td>
        <td class="nowrap"><?= e($a['owner_name']) ?></td>
        <td><?= status_badge('class', $a['classification']) ?></td>
        <td class="num nowrap"><?= (int) $a['conf'] ?>·<?= (int) $a['integ'] ?>·<?= (int) $a['avail'] ?></td>
        <td><?= status_badge('crit3', (string) $a['criticality']) ?></td>
        <td class="num"><?= $a['risk_n'] ? '<a href="/risks?asset=' . (int) $a['id'] . '&amp;status=active">' . (int) $a['risk_n'] . '</a> ' . risk_score((int) $a['max_risk']) : '<span class="muted">0</span>' ?></td>
        <td><?= status_badge('asset', $a['status']) ?><?= $a['review_due'] ? ' <span class="badge t-part">Gözden geçir</span>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
