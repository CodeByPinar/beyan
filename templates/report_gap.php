<?php
$late = count(array_filter($rows, static fn ($r) => is_overdue($r['target_date'])));
?>
<article class="doc">
  <header class="doc-head">
    <div>
      <p class="doc-org"><?= e(setting('org_name')) ?></p>
      <h1>Boşluk Analizi</h1>
      <p class="doc-sub">ISO/IEC 27001:2022 · SoA v<?= (int) $v['version_no'] ?> (<?= e(VERSION_STATUSES[$v['status']]) ?>) · <?= e(date('d.m.Y')) ?></p>
    </div>
    <table class="doc-meta">
      <tr><th>Açık Ek A kontrolü</th><td><?= count($rows) ?></td></tr>
      <tr><th>Hedef tarihi geçmiş</th><td><?= $late ?></td></tr>
      <tr><th>Karşılanmamış madde</th><td><?= count($clauses) ?></td></tr>
    </table>
  </header>

  <h2>BGYS maddeleri (4–10)</h2>
  <?php if (!$clauses): ?><p>Tüm maddeler karşılandı.</p><?php else: ?>
  <table class="soa">
    <thead><tr><th>Madde</th><th>Şart</th><th>Durum</th><th>Sorumlu</th></tr></thead>
    <tbody>
    <?php foreach ($clauses as $c): ?>
      <tr><td class="code"><?= e($c['code']) ?></td><td><?= e($c['title']) ?></td><td><?= e(IMPL_STATUSES[$c['status']]) ?></td><td><?= e($c['owner_name'] ?? '—') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h2>Ek A kontrolleri</h2>
  <?php if (!$rows): ?><p>Uygulanabilir tüm kontroller uygulandı.</p><?php else: ?>
  <table class="soa">
    <thead><tr><th>Kontrol</th><th>Başlık</th><th>Durum</th><th>Sorumlu</th><th>Hedef</th><th>Açık aksiyonlar</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="code"><?= e($r['code']) ?></td>
        <td><?= e($r['title']) ?></td>
        <td><?= e($r['impl_status'] ? IMPL_STATUSES[$r['impl_status']] : '—') ?></td>
        <td><?= e($r['owner_name'] ?? '—') ?></td>
        <td class="<?= is_overdue($r['target_date']) ? 'crit' : '' ?>"><?= e(fmt_date($r['target_date'])) ?></td>
        <td class="small"><?= e($r['open_actions'] ?? '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
  <footer class="doc-foot small">Beyan <?= e(BEYAN_VERSION) ?> ile üretildi · <?= e(date('d.m.Y H:i')) ?></footer>
</article>
