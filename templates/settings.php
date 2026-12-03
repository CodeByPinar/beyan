<div class="page-head"><div><h1>Ayarlar</h1></div></div>

<section class="card">
  <form method="post" action="/settings" class="stack narrow">
    <?= csrf_field() ?>
    <label>Kurum adı <small class="muted">(SoA belgesinin başlığında görünür)</small>
      <input name="org_name" value="<?= e(setting('org_name')) ?>" required maxlength="200"></label>
    <label>Kanıt süresi uyarısı (gün)
      <input type="number" name="evidence_warn_days" min="0" max="365" value="<?= e(setting('evidence_warn_days', '30')) ?>"></label>
    <div class="row">
      <label>Risk iştahı <small class="muted">(1–25; üstündeki kalan riski yalnızca yönetici/onaylayıcı sahip kabul eder)</small>
        <input type="number" name="risk_appetite" min="1" max="25" value="<?= e(setting('risk_appetite', '8')) ?>" required></label>
      <label>Eğitim uyum hedefi (%)
        <input type="number" name="training_target" min="0" max="100" value="<?= e(setting('training_target', '90')) ?>" required></label>
    </div>
    <label class="check"><input type="checkbox" name="require_2fa" value="1"<?= setting('require_2fa', '0') === '1' ? ' checked' : '' ?>>
      Yönetici ve onaylayıcılar için iki aşamalı doğrulama zorunlu</label>
    <p class="muted small">Zorunlu olduğunda 2FA'sı olmayan yönetici/onaylayıcılar girişten sonra kurulum sayfasına yönlendirilir.</p>
    <div><button class="btn btn-primary">Kaydet</button></div>
  </form>
</section>

<section class="card">
  <h2>Bütünleşmeler</h2>
  <ul class="plain">
    <li><a href="/admin/mail">E-posta bildirimleri</a> — SMTP durumu, deneme iletisi, gönderim kuyruğu</li>
    <li><a href="/admin/directory">Dizin (LDAP / Active Directory)</a> — bağlantı, grup → rol eşlemesi, deneme</li>
  </ul>
</section>

<section class="card">
  <h2>API</h2>
  <p>Salt okunur REST API anahtarlarını <a href="/settings/api">API anahtarları</a> sayfasından yönetin.</p>
</section>

<section class="card">
  <h2>RiskOps bağlantısı</h2>
  <?php if ($riskops): ?>
    <p>Yapılandırılmış. Bağlı risklerin başlık ve durumları her gece senkronlanır; şimdi de çalıştırabilirsiniz.</p>
    <form method="post" action="/riskops/sync"><?= csrf_field() ?><button class="btn">Şimdi senkronla</button></form>
  <?php else: ?>
    <p class="muted">Yapılandırılmamış. Etkinleştirmek için <code>/etc/beyan/config.php</code> içindeki <code>riskops.url</code> ve
      <code>riskops.token</code> değerlerini doldurun. O zamana kadar risk kodları elle girilir ve açık kabul edilir.</p>
  <?php endif; ?>
</section>
