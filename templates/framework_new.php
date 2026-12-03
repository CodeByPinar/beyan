<p class="crumbs"><a href="/compliance">Mevzuat eşleme</a></p>
<div class="page-head"><div><h1>Yeni çerçeve</h1><p class="muted">Sektörel düzenleme (BDDK, EPDK, SPK…), müşteri şartnamesi ya da başka bir standart.</p></div></div>
<section class="card">
  <form method="post" action="/compliance" class="stack">
    <?= csrf_field() ?>
    <div class="row">
      <label>Kod <input name="code" required maxlength="20" pattern="[A-Za-z0-9][A-Za-z0-9-]{1,19}" placeholder="BDDK-BSY"></label>
      <label>Sürüm <input name="version_label" maxlength="60" placeholder="2020"></label>
    </div>
    <label>Ad <input name="name" required maxlength="200"></label>
    <label>Yayımlayan <input name="issuer" required maxlength="200"></label>
    <label>Açıklama <textarea name="description" rows="3"></textarea></label>
    <div class="actions"><button class="btn btn-primary">Oluştur</button><a class="btn" href="/compliance">Vazgeç</a></div>
  </form>
</section>
