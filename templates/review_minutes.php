<?php
use Beyan\Actions;
use Beyan\Reviews;
?>
<article class="doc">
  <?php if ($r['status'] !== 'closed'): ?><div class="watermark" aria-hidden="true">TASLAK</div><?php endif; ?>
  <header class="doc-head">
    <div>
      <p class="doc-org"><?= e(setting('org_name')) ?></p>
      <h1>Yönetimin Gözden Geçirmesi Tutanağı</h1>
      <p class="doc-sub">ISO/IEC 27001:2022 · Madde 9.3 · <?= e($r['title']) ?></p>
    </div>
    <table class="doc-meta">
      <tr><th>Kayıt</th><td><?= e($r['code']) ?></td></tr>
      <tr><th>Tarih</th><td><?= e(fmt_date($r['held_on'])) ?></td></tr>
      <tr><th>Başkan</th><td><?= e($r['chair_name']) ?></td></tr>
      <tr><th>Durum</th><td><?= $r['status'] === 'closed' ? 'Kapatıldı' : 'Taslak' ?></td></tr>
    </table>
  </header>

  <h2>Katılımcılar</h2>
  <p class="pre"><?= e($r['attendees']) ?></p>

  <h2>Girdiler (9.3.2)</h2>
  <?php foreach (Reviews::INPUTS as $k => [$letter, $label]): ?>
    <h3><?= $letter ?>) <?= e($label) ?></h3>
    <p class="pre"><?= e($r[$k] ?? '—') ?></p>
  <?php endforeach; ?>

  <h2>Kararlar (9.3.3)</h2>
  <p class="pre"><?= e($r['decisions'] ?? '—') ?></p>

  <?php if ($actions): ?>
  <h2>Aksiyonlar</h2>
  <table class="soa">
    <thead><tr><th>Kod</th><th>Aksiyon</th><th>Sorumlu</th><th>Termin</th><th>Durum</th></tr></thead>
    <tbody>
    <?php foreach ($actions as $x): ?>
      <tr><td class="code"><?= e($x['code']) ?></td><td><?= e($x['title']) ?></td><td><?= e($x['owner_name']) ?></td>
        <td><?= e(fmt_date($x['due_date'])) ?></td><td><?= e(Actions::STATUSES[$x['status']]) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <div class="sign">
    <div>Toplantı başkanı: <?= e($r['chair_name']) ?></div>
    <div>İmza / tarih</div>
  </div>
  <footer class="doc-foot small">Beyan <?= e(BEYAN_VERSION) ?> ile üretildi · <?= e(date('d.m.Y H:i')) ?></footer>
</article>
