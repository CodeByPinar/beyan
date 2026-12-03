<?php
use Beyan\Suppliers;
$isNew = $s === null;
$v = static fn (string $k, $d = null) => $s[$k] ?? $d;
?>
<p class="crumbs"><a href="/suppliers">Tedarikçiler</a><?= $isNew ? '' : ' / <a href="/suppliers/' . e($s['code']) . '">' . e($s['code']) . '</a>' ?></p>
<div class="page-head"><div><h1><?= e($title) ?></h1></div></div>

<section class="card">
  <form method="post" action="<?= $isNew ? '/suppliers' : '/suppliers/' . e($s['code']) ?>" class="stack">
    <?= csrf_field() ?>
    <div class="row">
      <label>Ad <input name="name" value="<?= e($v('name')) ?>" required maxlength="200"></label>
      <label>Kategori <select name="category" required><?= options(Suppliers::CATEGORIES, $v('category'), 'Seçin') ?></select></label>
      <label>İlişki sahibi <select name="owner_user_id" required><?= user_options(id_or_null($v('owner_user_id')), true, 'Seçin') ?></select></label>
    </div>
    <label>Sağladığı hizmet <textarea name="service" rows="2" required><?= e($v('service')) ?></textarea></label>
    <div class="row">
      <label>Kritiklik <select name="criticality" required><?= options(Suppliers::CRITICALITY, $v('criticality', 'medium')) ?></select></label>
      <label>Veri erişimi <select name="data_access" required><?= options(Suppliers::DATA_ACCESS, $v('data_access', 'none')) ?></select></label>
      <label>Ülke <input name="country" value="<?= e($v('country', 'Türkiye')) ?>" maxlength="80"></label>
      <label class="check"><input type="checkbox" name="cross_border" value="1"<?= $v('cross_border') ? ' checked' : '' ?>> Yurt dışına veri aktarımı (KVKK m.9)</label>
    </div>
    <div class="row">
      <label>İrtibat <input name="contact_name" value="<?= e($v('contact_name')) ?>" maxlength="120"></label>
      <label>İrtibat e-postası <input type="email" name="contact_email" value="<?= e($v('contact_email')) ?>" maxlength="190"></label>
      <label>Sertifikalar <input name="certifications" value="<?= e($v('certifications')) ?>" maxlength="255" placeholder="ISO 27001, SOC 2 Tip II…"></label>
    </div>
    <div class="row">
      <label>Sözleşme başlangıcı <input type="date" name="contract_start" value="<?= e($v('contract_start')) ?>"></label>
      <label>Sözleşme bitişi <input type="date" name="contract_end" value="<?= e($v('contract_end')) ?>"></label>
      <label>Değerlendirme sıklığı <select name="review_months"><?= options([6 => '6 ayda bir', 12 => 'Yılda bir', 24 => '2 yılda bir'], (string) $v('review_months', 12)) ?></select></label>
    </div>
    <fieldset>
      <legend>Sözleşmedeki güvenlik maddeleri <small class="muted">(5.20)</small></legend>
      <div class="checks">
        <?php foreach (Suppliers::CLAUSES as $k => $l): ?>
          <label><input type="checkbox" name="<?= e($k) ?>" value="1"<?= $v($k) ? ' checked' : '' ?>> <span><?= e($l) ?></span></label>
        <?php endforeach; ?>
      </div>
      <p class="muted small">Kişisel veri işleyen tedarikçi, veri işleme sözleşmesi ve gizlilik maddesi olmadan; yüksek/kritik tedarikçi güvenlik gereksinimleri ve olay bildirimi maddesi olmadan etkinleştirilemez.</p>
    </fieldset>
    <label>Notlar <textarea name="notes" rows="2"><?= e($v('notes')) ?></textarea></label>
    <div class="actions">
      <button class="btn btn-primary"><?= $isNew ? 'Kaydet' : 'Güncelle' ?></button>
      <a class="btn" href="<?= $isNew ? '/suppliers' : '/suppliers/' . e($s['code']) ?>">Vazgeç</a>
    </div>
  </form>
</section>
