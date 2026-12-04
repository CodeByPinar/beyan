<?php
use Beyan\Auth;
use Beyan\Suppliers;
$qs = static fn (array $over): string => '/suppliers?' . http_build_query(array_filter(array_merge($f, $over), static fn ($v) => $v !== '' && $v !== null));
$tabs = ['current' => 'Güncel', 'active' => 'Etkin', 'candidate' => 'Aday', 'suspended' => 'Askıda', 'terminated' => 'Sonlandırılmış', 'all' => 'Tümü'];
?>
<div class="page-head">
  <div>
    <h1>Tedarikçiler</h1>
    <p class="muted">Hizmet aldığınız ve bilgilerinize erişen firmalar (Ek A 5.19–5.23). Ne kadar kritik olduklarına göre değerlendirilir; sözleşmedeki güvenlik maddeleri ve değerlendirme tarihleri izlenir.</p>
  </div>
  <div class="actions">
    <a class="btn" href="/suppliers.csv">CSV indir</a>
    <?php if (Auth::can('edit')): ?><a class="btn btn-primary" href="/suppliers/new">Yeni tedarikçi</a><?php endif; ?>
  </div>
</div>

<section class="kpis five">
  <a class="kpi" href="/suppliers?status=active"><span class="kpi-label">Etkin</span><span class="kpi-value"><?= (int) ($stats['active_n'] ?? 0) ?></span></a>
  <a class="kpi" href="/suppliers?status=active&amp;crit=critical"><span class="kpi-label">Yüksek/kritik</span><span class="kpi-value"><?= (int) ($stats['critical_n'] ?? 0) ?></span></a>
  <a class="kpi <?= (int) ($stats['candidate_n'] ?? 0) ? 'kpi-warn' : '' ?>" href="/suppliers?status=candidate"><span class="kpi-label">Değerlendirme bekleyen aday</span><span class="kpi-value"><?= (int) ($stats['candidate_n'] ?? 0) ?></span></a>
  <a class="kpi <?= (int) ($stats['due_n'] ?? 0) ? 'kpi-crit' : '' ?>" href="/suppliers?status=current&amp;due=1"><span class="kpi-label">Değerlendirmesi gecikmiş</span><span class="kpi-value"><?= (int) ($stats['due_n'] ?? 0) ?></span></a>
  <a class="kpi <?= (int) ($stats['suspended_n'] ?? 0) ? 'kpi-warn' : '' ?>" href="/suppliers?status=suspended"><span class="kpi-label">Askıda</span><span class="kpi-value"><?= (int) ($stats['suspended_n'] ?? 0) ?></span></a>
</section>

<nav class="tabs">
  <?php foreach ($tabs as $k => $l): ?>
    <a href="<?= e($qs(['status' => $k, 'due' => ''])) ?>"<?= $f['status'] === $k ? ' class="on"' : '' ?>><?= e($l) ?></a>
  <?php endforeach; ?>
</nav>

<form class="filters" method="get" action="/suppliers">
  <input type="hidden" name="status" value="<?= e($f['status']) ?>">
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Kod, ad, hizmet">
  <select name="category"><?= options(Suppliers::CATEGORIES, $f['category'], 'Tüm kategoriler') ?></select>
  <select name="crit"><?= options(Suppliers::CRITICALITY, $f['crit'], 'Tüm kritiklikler') ?></select>
  <label class="check"><input type="checkbox" name="due" value="1"<?= $f['due'] === '1' ? ' checked' : '' ?>> Değerlendirmesi gecikmiş</label>
  <button class="btn">Süz</button>
</form>

<p class="count muted"><?= count($rows) ?> tedarikçi</p>
<?php if (!$rows): ?>
  <section class="card empty"><p class="muted">Bu süzgece uyan tedarikçi yok.</p></section>
<?php else: ?>
<div class="table-wrap">
  <table class="list">
    <thead><tr><th>Kod</th><th>Tedarikçi</th><th>Kategori</th><th>Kritiklik</th><th>Veri</th><th>Son değerlendirme</th><th>Sözleşme</th><th>Durum</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $s): $miss = Suppliers::missingClauses($s); ?>
      <tr>
        <td class="code"><a href="/suppliers/<?= e($s['code']) ?>"><?= e($s['code']) ?></a></td>
        <td><?= e($s['name']) ?><div class="muted small"><?= e(mb_strimwidth((string) $s['service'], 0, 80, '…')) ?></div></td>
        <td class="small"><?= e(Suppliers::CATEGORIES[$s['category']]) ?></td>
        <td><?= status_badge('crit', $s['criticality']) ?></td>
        <td class="small"><?= e(Suppliers::DATA_ACCESS[$s['data_access']]) ?><?= $s['cross_border'] ? ' <span class="badge t-part">Yurt dışı</span>' : '' ?></td>
        <td class="nowrap"><?php if ($s['last_result']): ?><?= status_badge('assess', $s['last_result']) ?> <span class="small"><?= (int) $s['last_score'] ?>/100 · <?= e(fmt_date($s['last_assessed'])) ?></span><?php else: ?><span class="muted small">yok</span><?php endif; ?>
          <?php if ($s['review_due']): ?><div class="penalty small">yeniden değerlendirme gecikmiş</div><?php endif; ?></td>
        <td class="small"><?= $miss ? '<span class="penalty">' . count($miss) . ' madde eksik</span>' : '<span class="ok-text">tam</span>' ?>
          <?php if ($s['contract_end']): ?><div class="muted"><?= e(fmt_date($s['contract_end'])) ?>'e kadar</div><?php endif; ?></td>
        <td><?= status_badge('supplier', $s['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
