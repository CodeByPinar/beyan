<?php use Beyan\SoaImport; ?>
<p class="crumbs"><a href="/soa">SoA sürümleri</a></p>
<div class="page-head">
  <div>
    <h1>SoA içe aktar</h1>
    <p class="muted">Excel'de tutulan bir SoA'yı açık taslağa aktarın. Önce kuru çalıştırma yapılır; tek satırda hata varsa hiçbir şey yazılmaz.</p>
  </div>
  <a class="btn" href="/soa/import/template.csv">Örnek CSV indir</a>
</div>

<?php if (!$open || $open['status'] !== 'draft'): ?>
  <section class="card empty"><p>İçe aktarma için açık bir <b>taslak</b> sürüm gerekir. <a href="/soa">SoA sürümleri</a> sayfasından açın.</p></section>
<?php else: ?>
<div class="grid-2 wide-left">
  <section class="card">
    <h2>Dosya yükle → v<?= (int) $open['version_no'] ?> taslağı</h2>
    <form method="post" action="/soa/import" enctype="multipart/form-data" class="stack">
      <?= csrf_field() ?>
      <label>CSV dosyası <input type="file" name="file" accept=".csv,text/csv" required></label>
      <fieldset class="seg-control">
        <legend>Mod</legend>
        <label><input type="radio" name="apply" value="0" checked> Kuru çalıştırma (yalnızca kontrol et)</label>
        <label><input type="radio" name="apply" value="1"> Aktar</label>
      </fieldset>
      <div><button class="btn btn-primary">Yükle</button></div>
    </form>
    <?php if ($result): ?>
      <div class="input-block">
        <p><b><?= (int) $result['rows'] ?></b> satır okundu · <b><?= (int) $result['valid'] ?></b> geçerli · <b><?= count($result['errors']) ?></b> hata<?= $result['applied'] ? ' · <span class="ok-note">aktarıldı</span>' : '' ?></p>
        <?php if ($result['errors']): ?>
          <ul class="blockers small"><?php foreach (array_slice($result['errors'], 0, 50) as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2>Biçim</h2>
    <p class="small">İlk satır başlık olmalı. Ayraç <code>;</code> ya da <code>,</code>; kodlama UTF-8 ya da Windows-1254 (Excel “CSV (noktalı virgülle ayrılmış)” doğrudan çalışır).</p>
    <dl class="kv small">
      <?php foreach (SoaImport::COLUMNS as $c): ?>
        <dt><code><?= e($c) ?></code></dt>
        <dd><?= e(match ($c) {
            'kontrol' => 'Zorunlu. 5.1 ya da A.5.1',
            'karar' => 'Zorunlu sütun. evet / hayır (boş = karar yok)',
            'gerekce' => 'Zorunlu sütun. Dahil etme ya da hariç tutma gerekçesi',
            'durum' => 'uygulandı / kısmen / başlanmadı',
            'sorumlu_eposta' => 'Beyan’da kayıtlı kullanıcı e-postası',
            'hedef_tarih' => 'GG.AA.YYYY ya da YYYY-AA-GG',
            default => 'x ya da evet: dahil etme gerekçesi',
        }) ?></dd>
      <?php endforeach; ?>
    </dl>
    <p class="muted small">Risk gerekçesi içe aktarılmaz; açık risk bağlantılarından otomatik gelir. Bir SoA sürümünün CSV dışa aktarımı da aynı sütunları kullanır.</p>
  </section>
</div>
<?php endif; ?>
