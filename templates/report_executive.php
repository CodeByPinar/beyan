<?php
use Beyan\Consistency;
$r = $readiness;
?>
<article class="doc">
  <header class="doc-head">
    <div>
      <p class="doc-org"><?= e(setting('org_name')) ?></p>
      <h1>BGYS Yönetici Özeti</h1>
      <p class="doc-sub">ISO/IEC 27001:2022 uyum durumu · <?= e(date('d.m.Y')) ?></p>
    </div>
    <div>
      <div class="big-score"><?= (int) $r['score'] ?><span class="small"> / 100</span></div>
      <div class="grade"><?= e($r['grade']) ?></div>
    </div>
  </header>

  <div class="kpi-row">
    <?php foreach ($r['parts'] as $p): ?>
      <div><b><?= (int) $p['pct'] ?>%</b><span><?= e($p['label']) ?><br><?= e($p['detail']) ?></span></div>
    <?php endforeach; ?>
  </div>
  <?php foreach ($r['penalties'] as $pen): ?><p class="crit">−<?= (int) $pen['points'] ?> puan: <?= e($pen['label']) ?></p><?php endforeach; ?>

  <h2>Belgelendirmeyi durduracak eksikler</h2>
  <?php if ($r['blockers']): ?>
    <ul class="tight crit"><?php foreach ($r['blockers'] as $b): ?><li><?= e($b) ?></li><?php endforeach; ?></ul>
  <?php else: ?><p>Engelleyici eksik yok.</p><?php endif; ?>

  <h2>Durum</h2>
  <table class="doc-meta">
    <tr><th>Yürürlükteki SoA</th><td><?= $approved ? 'v' . (int) $approved['version_no'] . ' · ' . e(fmt_date($approved['approved_at'])) : 'yok' ?></td></tr>
    <tr><th>Çalışılan sürüm</th><td><?= $version ? 'v' . (int) $version['version_no'] . ' · ' . e(VERSION_STATUSES[$version['status']]) : '—' ?></td></tr>
    <tr><th>Son iç denetim</th><td><?= $lastAudit ? e($lastAudit['code'] . ' · ' . fmt_date($lastAudit['completed_at'])) : 'yok' ?></td></tr>
    <tr><th>Son yönetim gözden geçirmesi</th><td><?= $lastReview ? e($lastReview['code'] . ' · ' . fmt_date($lastReview['held_on'])) : 'yok' ?></td></tr>
    <tr><th>Açık uygunsuzluk</th><td><?= (int) ($ncs['maj'] ?? 0) ?> büyük · <?= (int) ($ncs['min'] ?? 0) ?> küçük · <?= (int) ($ncs['obs'] ?? 0) ?> gözlem/fırsat</td></tr>
    <tr><th>Aksiyonlar</th><td><?= (int) ($actions['open_n'] ?? 0) ?> açık · <?= (int) ($actions['overdue_n'] ?? 0) ?> gecikmiş · <?= (int) ($actions['to_verify_n'] ?? 0) ?> doğrulama bekliyor · <?= (int) ($actions['verified_n'] ?? 0) ?> doğrulandı</td></tr>
  </table>

  <h2>Tutarlılık bulguları</h2>
  <p><?php foreach (Consistency::LEVELS as $lv => $label): ?><b><?= (int) ($counts[$lv] ?? 0) ?></b> <?= e(mb_strtolower($label)) ?> · <?php endforeach; ?></p>
  <?php if ($top): ?>
  <table class="soa">
    <thead><tr><th>Seviye</th><th>Konu</th><th>Bulgu</th></tr></thead>
    <tbody>
    <?php foreach ($top as $f): ?>
      <tr><td><?= e(Consistency::LEVELS[$f['level']]) ?></td><td class="code"><?= e($f['control']) ?></td><td><?= e($f['message']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php if ($trend): ?>
  <h2>Ek A uygulanma eğilimi</h2>
  <table class="soa">
    <thead><tr><th>Sürüm</th><th>Onay</th><th>Uygulanabilir</th><th>Uygulandı</th><th>Kısmen</th></tr></thead>
    <tbody>
    <?php foreach ($trend as $t): ?>
      <tr><td>v<?= (int) $t['version_no'] ?></td><td><?= e(fmt_date($t['approved_at'])) ?></td><td><?= (int) $t['applicable'] ?></td><td><?= (int) $t['implemented'] ?></td><td><?= (int) $t['partial'] ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <footer class="doc-foot small">Skor bir yönetim göstergesidir, belgelendirme kararı değildir. Beyan <?= e(BEYAN_VERSION) ?> · <?= e(date('d.m.Y H:i')) ?></footer>
</article>
