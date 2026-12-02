<?php $base = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'beyan.local'); ?>
<p class="crumbs"><a href="/settings">Ayarlar</a></p>
<div class="page-head">
  <div>
    <h1>API anahtarları</h1>
    <p class="muted">Salt okunur REST API (v1). RiskOps, GLPI ya da raporlama araçları SoA ve aksiyon verisini buradan çeker.</p>
  </div>
</div>

<?php if ($new): ?>
  <section class="card token-once">
    <h2>Yeni anahtar — yalnızca şimdi gösteriliyor</h2>
    <p class="secret"><?= e($new) ?></p>
    <p class="small muted">Beyan bu anahtarın yalnızca SHA-256 özetini saklar; kaybederseniz iptal edip yenisini üretin.</p>
  </section>
<?php endif; ?>

<div class="grid-2 wide-left">
  <section class="card">
    <h2>Anahtarlar</h2>
    <?php if (!$tokens): ?><p class="muted">Anahtar yok.</p><?php else: ?>
      <table class="list">
        <thead><tr><th>Ad</th><th>Önek</th><th>Oluşturan</th><th>Son kullanım</th><th>Durum</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($tokens as $t): ?>
          <tr>
            <td><?= e($t['name']) ?></td>
            <td class="code"><?= e($t['token_prefix']) ?>…</td>
            <td class="small"><?= e($t['creator']) ?> · <?= e(fmt_date($t['created_at'])) ?></td>
            <td class="small"><?= e(fmt_date($t['last_used_at'], true)) ?></td>
            <td><?= $t['revoked_at'] ? '<span class="badge t-muted">İptal</span>' : '<span class="badge t-ok">Etkin</span>' ?></td>
            <td><?php if (!$t['revoked_at']): ?>
              <form method="post" action="/settings/api/<?= (int) $t['id'] ?>/revoke"><?= csrf_field() ?><button class="btn-link danger" data-confirm="Anahtar iptal edilsin mi? Kullanan entegrasyonlar çalışmayı durdurur.">İptal et</button></form>
            <?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
    <form method="post" action="/settings/api" class="inline-form">
      <?= csrf_field() ?>
      <input name="name" placeholder="Anahtar adı (ör. RiskOps entegrasyonu)" maxlength="100" required>
      <button class="btn btn-primary">Anahtar üret</button>
    </form>
  </section>

  <section class="card">
    <h2>Uç noktalar</h2>
    <dl class="kv small">
      <dt><code>GET /api/v1/soa</code></dt><dd>Yürürlükteki SoA, SHA-256 özetiyle</dd>
      <dt><code>GET /api/v1/readiness</code></dt><dd>Hazırlık skoru ve engelleyiciler</dd>
      <dt><code>GET /api/v1/actions</code></dt><dd>Aksiyonlar (<code>?status=open|done|…</code>)</dd>
      <dt><code>GET /api/v1/risks/{kod}/controls</code></dt><dd>Bir riske bağlı kontroller</dd>
    </dl>
    <p class="small">Örnek:</p>
    <pre class="secret small">curl -H "Authorization: Bearer byn_…" <?= e($base) ?>/api/v1/readiness</pre>
  </section>
</div>
