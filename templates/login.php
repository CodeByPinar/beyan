<div class="auth">
  <aside class="auth-hero">
    <div class="brand-line"><span class="brand-mark">B</span> Beyan</div>
    <div>
      <h2>ISO/IEC 27001:2022 uyumunu tek yerden yönetin.</h2>
      <p>Uygulanabilirlik Bildirgesi, iç denetim, aksiyon ve yönetim gözden geçirmesi aynı kayıtta.</p>
    </div>
    <ul class="auth-points">
      <li><?= icon('shield') ?><span><b>93 Ek A kontrolü, 4–10. maddeler</b>Gerekçe, kanıt ve risk bağlantısıyla.</span></li>
      <li><?= icon('lock') ?><span><b>Onaylı sürüm değiştirilemez</b>SHA-256 bütünlük özeti ve görevler ayrılığı veritabanında.</span></li>
      <li><?= icon('chart') ?><span><b>Denetime hazırlık skoru</b>Belgelendirmeyi durduracak eksikler ayrıca listelenir.</span></li>
    </ul>
    <p class="auth-foot"><?= e(setting('org_name')) ?> · Beyan <?= e(BEYAN_VERSION) ?></p>
  </aside>
  <div class="login-card">
    <div class="login-head">
      <div>
        <h1>Giriş yap</h1>
        <p class="muted">Kurum hesabınızla devam edin.</p>
      </div>
    </div>
    <form method="post" action="/login" class="stack">
      <?= csrf_field() ?>
      <label>E-posta <input type="email" name="email" required autocomplete="username" autofocus placeholder="ad.soyad@kurum.com.tr"></label>
      <label>Parola <input type="password" name="password" required autocomplete="current-password"></label>
      <button class="btn btn-primary">Giriş yap</button>
    </form>
  </div>
</div>
