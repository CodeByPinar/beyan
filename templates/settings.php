<div class="page-head"><div><h1>Ayarlar</h1></div></div>

<section class="card">
  <form method="post" action="/settings" class="stack narrow">
    <?= csrf_field() ?>
    <label>Kurum adı <small class="muted">(SoA belgesinin başlığında görünür)</small>
      <input name="org_name" value="<?= e(setting('org_name')) ?>" required maxlength="200"></label>
    <label>Kanıt süresi uyarısı (gün)
      <input type="number" name="evidence_warn_days" min="0" max="365" value="<?= e(setting('evidence_warn_days', '30')) ?>"></label>
    <div><button class="btn btn-primary">Kaydet</button></div>
  </form>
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
