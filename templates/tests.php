<?php
use Beyan\ControlTests;
$today = date('Y-m-d');
$late = array_filter($schedule, static fn ($s) => $s['next_due'] < $today || $s['last_tested'] === null);
$bad = array_filter($schedule, static fn ($s) => in_array($s['last_result'], ['ineffective', 'partially'], true));
?>
<div class="page-head">
  <div>
    <h1>Kontrol etkinlik testleri</h1>
    <p class="muted">Bir kontrolün "uygulanıyor" denmesi yetmez; test, gerçekten çalıştığını gösterir (9.1). Test kayıtları sonradan değiştirilemez.</p>
  </div>
</div>

<section class="kpis">
  <div class="kpi"><span class="kpi-label">Test planı olan kontrol</span><span class="kpi-value"><?= count($schedule) ?></span></div>
  <div class="kpi <?= $late ? 'kpi-warn' : '' ?>"><span class="kpi-label">Vadesi gelmiş / hiç test edilmemiş</span><span class="kpi-value"><?= count($late) ?></span></div>
  <div class="kpi <?= $bad ? 'kpi-crit' : '' ?>"><span class="kpi-label">Son testi etkin değil / kısmen</span><span class="kpi-value"><?= count($bad) ?></span></div>
  <div class="kpi"><span class="kpi-label">Son 25 test</span><span class="kpi-value"><?= count($recent) ?></span></div>
</section>

<section class="card">
  <h2>Test takvimi</h2>
  <?php if (!$schedule): ?>
    <p class="muted">Henüz test planı yok. Bir kontrol sayfasından “Etkinlik testleri”ne gidip plan tanımlayın.</p>
  <?php else: ?>
  <table class="list">
    <thead><tr><th>Kontrol</th><th>Başlık</th><th>Sıklık</th><th>Test eden</th><th>Son test</th><th>Sonuç</th><th>Sıradaki</th></tr></thead>
    <tbody>
    <?php foreach ($schedule as $s): $due = $s['last_tested'] === null || $s['next_due'] < $today; ?>
      <tr>
        <td class="code"><a href="/controls/<?= e($s['code']) ?>/tests">A.<?= e($s['code']) ?></a></td>
        <td><?= e($s['title']) ?></td>
        <td class="nowrap"><?= e(ControlTests::FREQUENCIES[(int) $s['frequency_months']] ?? '') ?></td>
        <td class="nowrap"><?= e($s['tester_name'] ?? '—') ?></td>
        <td class="nowrap"><?= e(fmt_date($s['last_tested'])) ?></td>
        <td><?= $s['last_result'] ? status_badge('result', $s['last_result']) : '<span class="muted small">hiç test edilmedi</span>' ?></td>
        <td class="nowrap<?= $due ? ' penalty' : '' ?>"><?= $s['last_tested'] === null ? 'hemen' : e(fmt_date($s['next_due'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Son testler</h2>
  <?php if (!$recent): ?><p class="muted">Test kaydı yok.</p><?php else: ?>
  <table class="list">
    <thead><tr><th>Tarih</th><th>Kontrol</th><th>Sonuç</th><th>Test eden</th><th>Bulgular</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $t): ?>
      <tr>
        <td class="nowrap"><?= e(fmt_date($t['tested_on'])) ?></td>
        <td><a href="/controls/<?= e($t['code']) ?>/tests"><b class="code">A.<?= e($t['code']) ?></b> <?= e($t['title']) ?></a></td>
        <td><?= status_badge('result', $t['result']) ?></td>
        <td class="nowrap"><?= e($t['tester_name']) ?></td>
        <td class="clip"><?= e($t['notes']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
