<?php
use Beyan\Audits;
$byType = array_count_values(array_column($findings, 'type'));
?>
<article class="doc">
  <?php if ($a['status'] !== 'completed'): ?><div class="watermark" aria-hidden="true"><?= e(mb_strtoupper(Audits::STATUSES[$a['status']])) ?></div><?php endif; ?>
  <header class="doc-head">
    <div>
      <p class="doc-org"><?= e(setting('org_name')) ?></p>
      <h1>İç Denetim Raporu</h1>
      <p class="doc-sub">ISO/IEC 27001:2022 · Madde 9.2 · <?= e($a['title']) ?></p>
    </div>
    <table class="doc-meta">
      <tr><th>Denetim</th><td><?= e($a['code']) ?></td></tr>
      <tr><th>Tarih</th><td><?= e(fmt_date($a['planned_start'])) ?> – <?= e(fmt_date($a['planned_end'])) ?></td></tr>
      <tr><th>Baş denetçi</th><td><?= e($a['lead_name']) ?></td></tr>
      <tr><th>Durum</th><td><?= e(Audits::STATUSES[$a['status']]) ?></td></tr>
    </table>
  </header>

  <h2>Kapsam ve kriterler</h2>
  <p class="pre"><?= e($a['scope']) ?></p>
  <p><b>Kriterler:</b> <?= e($a['criteria']) ?></p>

  <h2>Sonuç özeti</h2>
  <p class="pre"><?= e($a['summary'] ?? 'Denetim henüz tamamlanmadı.') ?></p>
  <p>
    <?php foreach (Audits::FINDING_TYPES as $k => $l): ?><b><?= (int) ($byType[$k] ?? 0) ?></b> <?= e(mb_strtolower($l)) ?> · <?php endforeach; ?>
    toplam <?= count($findings) ?> bulgu
  </p>

  <h2>Bulgular</h2>
  <?php if (!$findings): ?><p>Bulgu yok.</p><?php else: ?>
  <table class="soa">
    <thead><tr><th>Kod</th><th>Tür</th><th>Referans</th><th>Bulgu</th><th>Açıklama ve kanıt</th><th>Durum</th></tr></thead>
    <tbody>
    <?php foreach ($findings as $f): ?>
      <tr>
        <td class="code"><?= e($f['code']) ?></td>
        <td><?= e(Audits::FINDING_TYPES[$f['type']]) ?></td>
        <td class="code"><?= $f['control_code'] ? 'A.' . e($f['control_code']) : 'Madde ' . e($f['clause_code']) ?></td>
        <td><?= e($f['title']) ?></td>
        <td class="just"><?= e($f['description']) ?></td>
        <td><?= $f['status'] === 'open' ? 'Açık' : 'Kapalı' ?> <span class="small">(<?= (int) $f['verified_n'] ?>/<?= (int) $f['actions_n'] ?> aksiyon)</span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <div class="sign">
    <div>Baş denetçi: <?= e($a['lead_name']) ?></div>
    <div>Rapor tarihi: <?= e(fmt_date($a['completed_at'] ?? date('Y-m-d'))) ?></div>
  </div>
  <footer class="doc-foot small">Beyan <?= e(BEYAN_VERSION) ?> ile üretildi · <?= e(date('d.m.Y H:i')) ?></footer>
</article>
