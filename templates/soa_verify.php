<div class="page-head"><div><h1>v<?= (int) $v['version_no'] ?> bütünlük doğrulaması</h1>
<p class="muted">Kayıtlı onay özeti, veritabanındaki güncel içerikten yeniden hesaplananla karşılaştırılır.</p></div></div>

<section class="card verify <?= $match ? 'verify-ok' : 'verify-bad' ?>">
  <?php if ($v['content_sha256'] === null): ?>
    <h2>Bu sürüm henüz onaylanmadı</h2>
    <p>Onaylanmamış sürümlerin kayıtlı özeti olmaz.</p>
  <?php elseif ($match): ?>
    <h2>✓ İçerik onay anındaki haliyle aynı</h2>
  <?php else: ?>
    <h2>✗ İçerik onaydan sonra değişmiş</h2>
    <p>Bu, veritabanına uygulama dışından müdahale edildiğini gösterir. Denetim izini ve veritabanı yedeklerini inceleyin.</p>
  <?php endif; ?>
  <dl class="kv">
    <dt>Kayıtlı özet</dt><dd><code><?= e($v['content_sha256'] ?? '—') ?></code></dd>
    <dt>Hesaplanan</dt><dd><code><?= e($actual) ?></code></dd>
  </dl>
  <p class="small muted">Bağımsız doğrulama: <a href="/soa/<?= (int) $v['version_no'] ?>/json">JSON'u indirin</a> ve
    <code>sha256sum beyan-soa-v<?= (int) $v['version_no'] ?>.json</code> çalıştırın.</p>
</section>
