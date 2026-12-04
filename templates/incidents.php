<?php
use Beyan\Incidents;
$qs = static fn (array $over): string => '/incidents?' . http_build_query(array_filter(array_merge($f, $over), static fn ($v) => $v !== '' && $v !== null));
$tabs = ['open' => 'Açık', 'new' => 'Yeni', 'triage' => 'Ön değerlendirme', 'contained' => 'Kontrol altında', 'resolved' => 'Çözüldü', 'closed' => 'Kapandı', 'all' => 'Tümü'];
?>
<div class="page-head">
  <div>
    <h1>Olay kaydı</h1>
    <p class="muted">Bildirilen güvenlik olayları: şüpheli e-posta, kayıp cihaz, yetkisiz erişim, kesinti (Ek A 5.24–5.28, 6.8). Kişisel veri ihlallerinde Kurul'a 72 saat içinde bildirim süresi izlenir.</p>
  </div>
  <div class="actions">
    <a class="btn" href="/incidents.csv">CSV indir</a>
    <a class="btn btn-primary" href="/incidents/new">Olay bildir</a>
  </div>
</div>

<section class="kpis five">
  <a class="kpi" href="/incidents?status=open"><span class="kpi-label">Açık olay</span><span class="kpi-value"><?= (int) ($stats['open_n'] ?? 0) ?></span></a>
  <a class="kpi <?= (int) ($stats['severe_n'] ?? 0) ? 'kpi-crit' : '' ?>" href="/incidents?status=open&amp;severity=critical"><span class="kpi-label">Yüksek/kritik açık</span><span class="kpi-value"><?= (int) ($stats['severe_n'] ?? 0) ?></span></a>
  <a class="kpi <?= (int) ($stats['kvkk_late_n'] ?? 0) ? 'kpi-crit' : ((int) ($stats['kvkk_pending_n'] ?? 0) ? 'kpi-warn' : '') ?>" href="/incidents?status=all&amp;pdb=1"><span class="kpi-label">KVKK bildirimi bekleyen</span><span class="kpi-value"><?= (int) ($stats['kvkk_pending_n'] ?? 0) ?></span>
    <?php if ((int) ($stats['kvkk_late_n'] ?? 0)): ?><span class="kpi-note"><?= (int) $stats['kvkk_late_n'] ?> tanesi 72 saati aştı</span><?php endif; ?></a>
  <span class="kpi"><span class="kpi-label">Son 12 ay</span><span class="kpi-value"><?= (int) ($stats['last12_n'] ?? 0) ?></span></span>
  <span class="kpi"><span class="kpi-label">Ort. kontrol altına alma</span><span class="kpi-value"><?= $stats['mttc_hours'] !== null ? e((string) $stats['mttc_hours']) . ' sa' : '—' ?></span></span>
</section>

<nav class="tabs">
  <?php foreach ($tabs as $k => $l): ?>
    <a href="<?= e($qs(['status' => $k])) ?>"<?= $f['status'] === $k ? ' class="on"' : '' ?>><?= e($l) ?></a>
  <?php endforeach; ?>
</nav>

<form class="filters" method="get" action="/incidents">
  <input type="hidden" name="status" value="<?= e($f['status']) ?>">
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Kod, başlık, açıklama">
  <select name="severity"><?= options(Incidents::SEVERITIES, $f['severity'], 'Tüm önem dereceleri') ?></select>
  <select name="category"><?= options(Incidents::CATEGORIES, $f['category'], 'Tüm kategoriler') ?></select>
  <label class="check"><input type="checkbox" name="pdb" value="1"<?= $f['pdb'] === '1' ? ' checked' : '' ?>> Kişisel veri ihlali</label>
  <button class="btn">Süz</button>
</form>

<p class="count muted"><?= count($rows) ?> olay</p>
<?php if (!$rows): ?>
  <section class="card empty"><p class="muted">Bu süzgece uyan olay yok.</p></section>
<?php else: ?>
<div class="table-wrap">
  <table class="list">
    <thead><tr><th>Kod</th><th>Olay</th><th>Önem</th><th>Tespit</th><th>Sorumlu</th><th>KVKK</th><th>Durum</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i): $left = Incidents::hoursLeft($i); ?>
      <tr>
        <td class="code"><a href="/incidents/<?= e($i['code']) ?>"><?= e($i['code']) ?></a></td>
        <td><?= e($i['title']) ?><div class="muted small"><?= e(Incidents::CATEGORIES[$i['category']]) ?><?= (int) $i['open_actions'] ? ' · ' . (int) $i['open_actions'] . ' açık aksiyon' : '' ?></div></td>
        <td><?= status_badge('sev', $i['severity']) ?></td>
        <td class="nowrap small"><?= e(fmt_date($i['detected_at'], true)) ?></td>
        <td class="nowrap"><?= e($i['handler_name'] ?? '—') ?></td>
        <td class="nowrap small"><?php if ((int) $i['personal_data_breach']): ?>
          <?php if ($left === null): ?><span class="badge t-ok"><?= $i['authority_notified_at'] ? 'Bildirildi' : 'Gerekmedi' ?></span>
          <?php elseif ($left < 0): ?><span class="badge t-crit"><?= e(number_format(-$left, 0)) ?> sa gecikti</span>
          <?php else: ?><span class="badge t-<?= $left < 24 ? 'crit' : 'part' ?>"><?= e(number_format($left, 0)) ?> sa kaldı</span><?php endif; ?>
        <?php else: ?><span class="muted">—</span><?php endif; ?></td>
        <td><?= status_badge('incident', $i['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
