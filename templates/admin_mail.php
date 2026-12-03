<?php
$tLabel = ['smtp' => 'SMTP', 'log' => 'Günlüğe yaz (deneme)', 'off' => 'Kapalı'][$transport];
$st = ['queued' => ['Kuyrukta', 'part'], 'sent' => ['Gönderildi', 'ok'], 'failed' => ['Başarısız', 'crit']];
?>
<p class="crumbs"><a href="/settings">Ayarlar</a></p>
<div class="page-head">
  <div><h1>E-posta bildirimleri</h1><p class="muted">Atamalar, onay bekleyen işler, kişisel veri ihlalleri, günlük hatırlatma ve haftalık yönetim özeti.</p></div>
  <div class="head-badges"><span class="badge t-<?= $transport === 'smtp' ? 'ok' : ($transport === 'log' ? 'part' : 'muted') ?>"><?= e($tLabel) ?></span></div>
</div>

<div class="grid-2">
  <section class="card">
    <h2>Yapılandırma</h2>
    <dl class="kv">
      <dt>Gönderim</dt><dd><?= e($tLabel) ?></dd>
      <?php if ($transport === 'smtp'): ?>
        <dt>Sunucu</dt><dd class="code"><?= e($cfg['host']) ?>:<?= (int) $cfg['port'] ?></dd>
        <dt>Şifreleme</dt><dd><?= e(['starttls' => 'STARTTLS', 'tls' => 'TLS (465)', 'none' => 'Yok'][$cfg['encryption']] ?? $cfg['encryption']) ?><?= $cfg['encryption'] === 'none' ? ' <span class="badge t-crit">güvensiz</span>' : '' ?></dd>
        <dt>Kimlik doğrulama</dt><dd><?= $cfg['auth'] ? 'Var' : 'Yok' ?></dd>
      <?php endif; ?>
      <dt>Gönderen</dt><dd><?= e($cfg['from']) ?></dd>
      <dt>Bağlantı adresi</dt><dd><?= $cfg['app_url'] !== '' ? e($cfg['app_url']) : '<span class="penalty">app_url tanımlı değil — iletilerdeki bağlantılar göreli kalır</span>' ?></dd>
    </dl>
    <p class="muted small">Ayarlar <code>/etc/beyan/config.php</code> içindeki <code>mail</code> bloğundadır; parola veritabanına yazılmaz. Parola yalnızca STARTTLS/TLS üzerinden gönderilir ve sunucu sertifikası doğrulanır.</p>
  </section>

  <section class="card">
    <h2>Deneme</h2>
    <form method="post" action="/admin/mail/test" class="stack">
      <?= csrf_field() ?>
      <label>Alıcı <input type="email" name="to" placeholder="boş: kendi adresiniz"></label>
      <div><button class="btn"<?= $transport === 'off' ? ' disabled' : '' ?>>Deneme iletisi gönder</button></div>
    </form>
    <div class="btn-row">
      <form method="post" action="/admin/mail/flush"><?= csrf_field() ?><button class="btn">Kuyruğu şimdi gönder</button></form>
      <form method="post" action="/admin/mail/digest"><?= csrf_field() ?><button class="btn btn-ghost">Özetleri şimdi kuyruğa al</button></form>
    </div>
    <p class="muted small">Zamanlayıcılar: <code>beyan-mail.timer</code> (2 dakikada bir gönderim), <code>beyan-notify.timer</code> (her gün 07:30 hatırlatma; pazartesi yönetim özeti).</p>
  </section>
</div>

<section class="kpis">
  <span class="kpi"><span class="kpi-label">Kuyrukta</span><span class="kpi-value"><?= (int) ($stats['queued'] ?? 0) ?></span></span>
  <span class="kpi"><span class="kpi-label">Gönderildi</span><span class="kpi-value"><?= (int) ($stats['sent'] ?? 0) ?></span><span class="kpi-note"><?= $stats['last_sent'] ? 'son ' . e(fmt_date($stats['last_sent'], true)) : '' ?></span></span>
  <span class="kpi <?= (int) ($stats['failed'] ?? 0) ? 'kpi-crit' : '' ?>"><span class="kpi-label">Başarısız</span><span class="kpi-value"><?= (int) ($stats['failed'] ?? 0) ?></span></span>
</section>

<section class="card">
  <h2>Son iletiler</h2>
  <?php if (!$queue): ?><p class="muted">Kuyruk boş.</p><?php else: ?>
  <div class="table-wrap">
    <table class="list compact">
      <thead><tr><th>Zaman</th><th>Alıcı</th><th>Konu</th><th>Tür</th><th>Durum</th><th>Hata</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($queue as $m): [$l, $tone] = $st[$m['status']]; ?>
        <tr>
          <td class="nowrap small"><?= e(fmt_date($m['created_at'], true)) ?></td>
          <td class="small"><?= e($m['user_name'] ?? $m['to_email']) ?></td>
          <td><?= e($m['subject']) ?></td>
          <td class="small"><?= e($m['kind']) ?></td>
          <td><span class="badge t-<?= $tone ?>"><?= e($l) ?></span><?= (int) $m['attempts'] > 1 ? ' <span class="muted small">' . (int) $m['attempts'] . ' deneme</span>' : '' ?></td>
          <td class="small penalty"><?= e($m['last_error'] ?? '') ?></td>
          <td><?php if ($m['status'] === 'failed'): ?><form method="post" action="/admin/mail/<?= (int) $m['id'] ?>/retry"><?= csrf_field() ?><button class="btn btn-ghost">Yeniden dene</button></form><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
