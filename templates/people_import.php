<p class="crumbs"><a href="/people">Personel</a></p>
<div class="page-head"><div><h1>Personel içe aktar</h1><p class="muted">İK listesinden CSV. Sicile göre eşleşir: varsa güncellenir, yoksa eklenir. Ayrılanlar elle işaretlenir.</p></div></div>
<section class="card">
  <form method="post" action="/people/import" enctype="multipart/form-data" class="stack">
    <?= csrf_field() ?>
    <label>CSV dosyası <input type="file" name="file" accept=".csv,text/csv" required></label>
    <p class="muted small">Başlıklar: <code>sicil;ad;departman;unvan;eposta;baslangic</code> (noktalı virgül ya da virgül; UTF-8 ya da Windows-1254). Önce dosya denetlenir; hata yoksa "Uygula" ile yazılır. Tek satırda hata varsa hiçbiri yazılmaz.</p>
    <label class="check"><input type="checkbox" name="apply" value="1"> Denetim temizse doğrudan uygula</label>
    <div><button class="btn btn-primary">Yükle</button></div>
  </form>
</section>
<?php if ($result): ?>
<section class="card">
  <h2>Denetim sonucu</h2>
  <p><?= (int) $result['rows'] ?> satır · <?= (int) $result['valid'] ?> geçerli · <?= count($result['errors']) ?> hata</p>
  <?php if ($result['errors']): ?><ul class="plain penalty"><?php foreach (array_slice($result['errors'], 0, 50) as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
  <?php else: ?><p class="ok-text">Dosya temiz. Yazmak için aynı dosyayı "doğrudan uygula" işaretiyle yükleyin.</p><?php endif; ?>
</section>
<?php endif; ?>
