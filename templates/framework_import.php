<p class="crumbs"><a href="/compliance">Mevzuat eşleme</a> / <a href="/compliance/<?= e($fw['code']) ?>"><?= e($fw['code']) ?></a></p>
<div class="page-head"><div><h1>Gereksinim içe aktar</h1><p class="muted"><?= e($fw['name']) ?> · aynı ref varsa güncellenir, yoksa eklenir.</p></div></div>
<section class="card">
  <form method="post" action="/compliance/<?= e($fw['code']) ?>/import" enctype="multipart/form-data" class="stack">
    <?= csrf_field() ?>
    <label>CSV dosyası <input type="file" name="file" accept=".csv,text/csv" required></label>
    <p class="muted small">Başlıklar: <code>ref;grup;baslik;kontroller;maddeler</code> — kontroller "5.15,8.5", maddeler "6.1.2,9.2" biçiminde. Mevcut tabloyu <a href="/compliance/<?= e($fw['code']) ?>.csv">CSV olarak indirip</a> düzenleyebilirsiniz.</p>
    <label class="check"><input type="checkbox" name="apply" value="1"> Denetim temizse doğrudan uygula</label>
    <div><button class="btn btn-primary">Yükle</button></div>
  </form>
</section>
<?php if ($result): ?>
<section class="card">
  <h2>Denetim sonucu</h2>
  <p><?= (int) $result['rows'] ?> satır · <?= (int) $result['valid'] ?> geçerli · <?= count($result['errors']) ?> hata</p>
  <?php if ($result['errors']): ?><ul class="plain penalty"><?php foreach (array_slice($result['errors'], 0, 50) as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
  <?php else: ?><p class="ok-text">Dosya temiz. Yazmak için "doğrudan uygula" işaretiyle yeniden yükleyin.</p><?php endif; ?>
</section>
<?php endif; ?>
