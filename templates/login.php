<div class="login-card">
  <div class="login-head">
    <span class="brand-mark big">B</span>
    <div>
      <h1>Beyan</h1>
      <p class="muted">ISO/IEC 27001:2022 Uygulanabilirlik Bildirgesi</p>
    </div>
  </div>
  <form method="post" action="/login" class="stack">
    <?= csrf_field() ?>
    <label>E-posta <input type="email" name="email" required autocomplete="username" autofocus></label>
    <label>Parola <input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn btn-primary">Giriş yap</button>
  </form>
</div>
