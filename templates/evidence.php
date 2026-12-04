<?php use Beyan\Auth; $today = date('Y-m-d'); ?>
<div class="page-head"><div><h1>Kanıt kütüphanesi</h1>
<p class="muted">Kontrollerin uygulandığını gösteren dosyalar: ekran görüntüsü, rapor, tutanak. Dosyalar güvenli bir klasörde saklanır; kimin indirdiği kaydedilir.</p></div></div>

<?php if (Auth::can('edit')): ?>
<details class="card upload"<?= $items ? '' : ' open' ?>>
  <summary><b>Yeni kanıt yükle</b></summary>
  <form method="post" action="/evidence" enctype="multipart/form-data" class="stack">
    <?= csrf_field() ?>
    <div class="row">
      <label>Dosya <input type="file" name="file" required accept=".<?= e(implode(',.', $exts)) ?>"></label>
      <label>Başlık <input name="title" maxlength="200" placeholder="ör. Yedekleme testi raporu 2026-Q4"></label>
      <label>Geçerlilik sonu <input type="date" name="valid_until"></label>
    </div>
    <label>İlgili kontroller <small class="muted">(Ctrl ile çoklu seçim)</small>
      <select name="controls[]" multiple size="8">
        <?php foreach ($controls as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['code'] . ' ' . $c['title']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <p class="small muted">İzinli türler: <?= e(implode(', ', $exts)) ?>. Dosya içeriği uzantıyla eşleşmezse reddedilir.</p>
    <div><button class="btn btn-primary">Yükle</button></div>
  </form>
</details>
<?php endif; ?>

<section class="card">
  <?php if (!$items): ?><p class="muted">Henüz kanıt yok.</p><?php else: ?>
  <table class="list">
    <thead><tr><th>Başlık</th><th>Kontroller</th><th>Geçerlilik</th><th>Yükleyen</th><th>SHA-256</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $ev): $exp = $ev['valid_until'] && $ev['valid_until'] < $today; ?>
      <tr>
        <td><a href="/evidence/<?= (int) $ev['id'] ?>/download"><?= e($ev['title']) ?></a><br><small class="muted"><?= e($ev['original_name']) ?> · <?= e(fmt_bytes((int) $ev['size_bytes'])) ?></small></td>
        <td class="codes"><?php foreach (array_filter(explode(', ', (string) $ev['controls'])) as $code): ?><a href="/controls/<?= e($code) ?>"><?= e($code) ?></a> <?php endforeach; ?></td>
        <td class="nowrap"><?= e(fmt_date($ev['valid_until'])) ?><?= $exp ? ' <span class="badge lv-medium">Doldu</span>' : '' ?></td>
        <td><?= e($ev['uploader']) ?><br><small class="muted"><?= e(fmt_date($ev['uploaded_at'], true)) ?></small></td>
        <td class="hash"><code title="<?= e($ev['sha256']) ?>"><?= e(substr($ev['sha256'], 0, 12)) ?>…</code></td>
        <td><?php if (Auth::can('edit')): ?>
          <form method="post" action="/evidence/<?= (int) $ev['id'] ?>/delete"><?= csrf_field() ?><button class="btn-link danger" data-confirm="Kanıt listeden kaldırılsın mı? Kayıt denetim için saklanır.">Kaldır</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
