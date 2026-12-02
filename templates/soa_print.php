<?php
$reasonText = static function (array $e): string {
    $r = [];
    foreach (REASONS as $k => $l) {
        if ((int) $e[$k]) { $r[] = $l; }
    }
    return implode(', ', $r);
};
$applicable = count(array_filter($entries, static fn ($e) => $e['applicable'] !== null && (int) $e['applicable'] === 1));
$excluded = count(array_filter($entries, static fn ($e) => $e['applicable'] !== null && (int) $e['applicable'] === 0));
$isFinal = in_array($v['status'], ['approved', 'superseded'], true);
?>
<article class="doc">
  <?php if (!$isFinal): ?>
    <div class="watermark" aria-hidden="true"><?= e(mb_strtoupper(VERSION_STATUSES[$v['status']])) ?></div>
  <?php endif; ?>
  <header class="doc-head">
    <div>
      <p class="doc-org"><?= e(setting('org_name')) ?></p>
      <h1>Uygulanabilirlik Bildirgesi</h1>
      <p class="doc-sub">ISO/IEC 27001:2022 · Madde 6.1.3 d) · Ek A</p>
    </div>
    <table class="doc-meta">
      <tr><th>Sürüm</th><td>v<?= (int) $v['version_no'] ?></td></tr>
      <tr><th>Durum</th><td><?= e(VERSION_STATUSES[$v['status']]) ?></td></tr>
      <tr><th>Onaylayan</th><td><?= e($approver ?? '—') ?></td></tr>
      <tr><th>Onay tarihi</th><td><?= e(fmt_date($v['approved_at'], true)) ?></td></tr>
    </table>
  </header>

  <section class="doc-scope">
    <h2>Kapsam</h2>
    <p><?= nl2br(e($v['scope_text'])) ?></p>
    <p class="doc-summary"><?= count($entries) ?> kontrol · <?= $applicable ?> uygulanabilir · <?= $excluded ?> hariç</p>
  </section>

  <table class="soa">
    <thead>
      <tr><th>Kontrol</th><th>Başlık</th><th>Karar</th><th>Dahil etme gerekçesi</th><th>Durum</th><th>Gerekçe</th></tr>
    </thead>
    <?php $theme = null; foreach ($entries as $e): $a = $e['applicable'] === null ? null : (int) $e['applicable']; ?>
      <?php if ($theme !== $e['theme']): ?>
        <?= $theme !== null ? '</tbody>' : '' ?><?php $theme = $e['theme']; ?>
        <tbody><tr class="theme-row"><th colspan="6"><?= e(THEMES[$theme]) ?> kontroller</th></tr>
      <?php endif; ?>
      <tr class="<?= $a === 0 ? 'excluded' : '' ?>">
        <td class="code"><?= e($e['code']) ?></td>
        <td><?= e($e['title']) ?></td>
        <td><?= e(applicability_label($a)) ?></td>
        <td><?= e($reasonText($e)) ?></td>
        <td><?= e($e['impl_status'] ? IMPL_STATUSES[$e['impl_status']] : '') ?></td>
        <td class="just"><?= e($e['justification'] ?? '') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <footer class="doc-foot">
    <?php if ($isFinal): ?>
      <p><b>İçerik özeti (SHA-256):</b> <code><?= e($v['content_sha256']) ?></code></p>
      <p class="small">Bu özet onay anındaki içerikten hesaplanmıştır. Uygulamadaki “Doğrula” sayfası ya da indirilen JSON dosyasının
        <code>sha256sum</code> çıktısı aynı değeri vermelidir.</p>
    <?php else: ?>
      <p class="small">Bu belge onaylanmamıştır ve geçerli bir Uygulanabilirlik Bildirgesi değildir.</p>
    <?php endif; ?>
    <p class="small">Kontrol başlıkları Beyan projesinin özet ifadeleridir; resmî kontrol metni için ISO/IEC 27001:2022 standardına bakınız.</p>
  </footer>
</article>
