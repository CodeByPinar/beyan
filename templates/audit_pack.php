<?php use Beyan\AuditPack; ?>
<p class="crumbs"><a href="/reports">Raporlar</a></p>
<div class="page-head">
  <div><h1>Denetçi paketi</h1><p class="muted">Belgelendirme denetçisine tek ZIP: SoA, kayıtlar, eğitim, mevzuat kapsaması, kanıt dosyaları ve denetim izi — SHA-256 bütünlük listesiyle.</p></div>
</div>

<?php if (!$available): ?>
  <section class="card card-warn"><p>Sunucuda PHP zip eklentisi yok. <code>apt install php8.3-zip</code> ile kurun (install.sh yeni kurulumlarda kurar).</p></section>
<?php else: ?>
<section class="card">
  <form method="post" action="/reports/audit-pack" class="stack">
    <?= csrf_field() ?>
    <fieldset>
      <legend>Bölümler</legend>
      <div class="checks">
        <?php foreach (AuditPack::SECTIONS as $k => $l): ?><label><input type="checkbox" name="sections[]" value="<?= e($k) ?>" checked> <span><?= e($l) ?></span></label><?php endforeach; ?>
      </div>
    </fieldset>
    <div class="row">
      <label>Denetim izi dönemi <select name="log_months"><?= options([3 => 'Son 3 ay', 6 => 'Son 6 ay', 12 => 'Son 12 ay', 24 => 'Son 24 ay', 36 => 'Son 36 ay'], '12') ?></select></label>
      <label class="check"><input type="checkbox" name="include_expired" value="1"> Süresi dolmuş kanıtları da ekle</label>
    </div>
    <p class="muted small">SoA: <?= $soa ? 'v' . (int) $soa['version_no'] . ' (' . e(VERSION_STATUSES[$soa['status']] ?? $soa['status']) . ')' : 'yok' ?>. Kanıtlar yalnızca bu sürümde uygulanabilir kontrollere bağlı olanlardır; disk özeti kayıtla uyuşmayan dosya pakete alınmaz ve uyarı olarak yazılır. Paket sunucuda saklanmaz; özeti aşağıya kaydedilir.</p>
    <div><button class="btn btn-primary">Paketi oluştur ve indir</button></div>
  </form>
</section>
<?php endif; ?>

<section class="card">
  <h2>Oluşturulan paketler</h2>
  <?php if (!$history): ?><p class="muted">Henüz paket oluşturulmadı.</p><?php else: ?>
  <table class="list compact">
    <thead><tr><th>Zaman</th><th>Oluşturan</th><th>Dosya</th><th class="num">Dosya sayısı</th><th class="num">Boyut</th><th>SHA-256</th></tr></thead>
    <tbody>
    <?php foreach ($history as $p): $o = json_decode($p['options'], true) ?: []; ?>
      <tr><td class="nowrap small"><?= e(fmt_date($p['created_at'], true)) ?></td><td class="small"><?= e($p['creator']) ?></td>
        <td class="small"><?= e($p['file_name']) ?><?= !empty($o['warnings']) ? '<div class="penalty">' . e(implode(' ', $o['warnings'])) . '</div>' : '' ?></td>
        <td class="num"><?= (int) $p['file_count'] ?></td><td class="num nowrap"><?= e(fmt_bytes((int) $p['size_bytes'])) ?></td>
        <td class="code small hash"><?= e($p['sha256']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
