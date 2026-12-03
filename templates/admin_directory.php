<p class="crumbs"><a href="/settings">Ayarlar</a></p>
<div class="page-head">
  <div><h1>Dizin ile giriş (LDAP / Active Directory)</h1><p class="muted">Kurum hesabıyla giriş; rol dizin grubundan gelir, ayrılan personelin hesabı dizinde kapatıldığında Beyan'a da giremez (5.18).</p></div>
  <div class="head-badges"><span class="badge t-<?= $s['enabled'] ? 'ok' : 'muted' ?>"><?= $s['enabled'] ? 'Açık' : 'Kapalı' ?></span></div>
</div>

<?php if ($probe): ?>
  <section class="card <?= $probe['ok'] ? 'card-ok' : 'card-warn' ?>">
    <p><?= icon($probe['ok'] ? 'check' : 'alert', 'i-sm') ?> <?= e($probe['msg']) ?></p>
    <?php if (!empty($probe['groups'])): ?><details class="disclose"><summary>Gruplar</summary><ul class="plain small code"><?php foreach ($probe['groups'] as $g): ?><li><?= e($g) ?></li><?php endforeach; ?></ul></details><?php endif; ?>
  </section>
<?php endif; ?>

<div class="grid-2">
  <section class="card">
    <h2>Yapılandırma</h2>
    <dl class="kv">
      <dt>Durum</dt><dd><?= $s['enabled'] ? 'Açık' : 'Kapalı' ?></dd>
      <dt>PHP ldap eklentisi</dt><dd><?= $s['extension'] ? '<span class="badge t-ok">Kurulu</span>' : '<span class="badge t-crit">Yok</span> <span class="small">php8.3-ldap</span>' ?></dd>
      <dt>Sunucu</dt><dd class="code"><?= e($s['uri'] ?: '—') ?></dd>
      <dt>Arama kökü</dt><dd class="code small"><?= e($s['base_dn'] ?: '—') ?></dd>
      <dt>Taşıma</dt><dd><?= str_starts_with($s['uri'], 'ldaps://') ? 'LDAPS' : ($s['starttls'] ? 'StartTLS' : '<span class="penalty">şifresiz — bağlantı reddedilir</span>') ?></dd>
      <dt>Dizin hesapları</dt><dd><?= (int) $s['active'] ?> etkin / <?= (int) $s['users'] ?> toplam</dd>
    </dl>
    <h3 class="small muted">Grup → rol eşlemesi</h3>
    <?php if ($s['role_map']): ?>
      <table class="list compact"><tbody>
        <?php foreach ($s['role_map'] as $dn => $role): ?><tr><td class="code small"><?= e($dn) ?></td><td><?= e(ROLES[$role] ?? $role . ' (geçersiz)') ?></td></tr><?php endforeach; ?>
      </tbody></table>
    <?php else: ?><p class="penalty small">Eşleme yok: hiçbir dizin kullanıcısı giremez.</p><?php endif; ?>
    <p class="muted small">Ayarlar <code>/etc/beyan/config.php</code> içindeki <code>ldap</code> bloğundadır. Birden çok gruba üye kullanıcı en yetkili rolü alır; hiçbir grubu eşlenmeyen kullanıcı reddedilir. Yerel hesaplar her zaman yerel parolayla girer — en az bir yerel yöneticiyi acil durum için saklayın.</p>
  </section>

  <section class="card">
    <h2>Sına</h2>
    <form method="post" action="/admin/directory/probe"><?= csrf_field() ?><button class="btn"<?= $s['enabled'] ? '' : ' disabled' ?>>Servis hesabı bağlantısını sına</button></form>
    <form method="post" action="/admin/directory/test" class="stack">
      <?= csrf_field() ?>
      <p class="muted small">Bir kullanıcının dizinde nasıl göründüğünü ve hangi rolü alacağını görün. Hesap oluşturulmaz, oturum açılmaz.</p>
      <label>Kullanıcı adı ya da e-posta <input name="username" required autocomplete="off"></label>
      <label>Parola <input type="password" name="password" required autocomplete="off"></label>
      <div><button class="btn"<?= $s['enabled'] ? '' : ' disabled' ?>>Dene</button></div>
    </form>
  </section>
</div>
