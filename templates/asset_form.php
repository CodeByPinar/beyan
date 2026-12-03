<?php
use Beyan\Assets;
use Beyan\Suppliers;
$isNew = $a === null;
$v = static fn (string $k, $d = null) => $a[$k] ?? $d;
$cia = static function (string $name) use ($v): string {
    $h = '';
    foreach (Assets::CIA as $k => $l) {
        $h .= '<option value="' . $k . '"' . ((int) $v($name, 2) === $k ? ' selected' : '') . '>' . $k . ' · ' . e($l) . '</option>';
    }
    return $h;
};
?>
<p class="crumbs"><a href="/inventory">Varlık envanteri</a><?= $isNew ? '' : ' / <a href="/inventory/' . e($a['code']) . '">' . e($a['code']) . '</a>' ?></p>
<div class="page-head"><div><h1><?= e($title) ?></h1></div></div>

<section class="card">
  <form method="post" action="<?= $isNew ? '/inventory' : '/inventory/' . e($a['code']) ?>" class="stack">
    <?= csrf_field() ?>
    <div class="row">
      <label>Ad <input name="name" value="<?= e($v('name')) ?>" required maxlength="200"></label>
      <label>Tür <select name="asset_type" required><?= options(Assets::TYPES, $v('asset_type'), 'Seçin') ?></select></label>
    </div>
    <div class="row">
      <label>Sahip <select name="owner_user_id" required><?= user_options(id_or_null($v('owner_user_id')), true, 'Seçin') ?></select></label>
      <label>Sorumlu birim / kişi <input name="custodian" value="<?= e($v('custodian')) ?>" maxlength="200"></label>
      <label>Konum <input name="location" value="<?= e($v('location')) ?>" maxlength="200" placeholder="Örn. İstanbul DC, AWS eu-central-1"></label>
    </div>
    <div class="row">
      <label>Sınıflandırma <select name="classification" required><?= options(Assets::CLASSES, $v('classification', 'internal')) ?></select></label>
      <label>Gizlilik <select name="conf"><?= $cia('conf') ?></select></label>
      <label>Bütünlük <select name="integ"><?= $cia('integ') ?></select></label>
      <label>Erişilebilirlik <select name="avail"><?= $cia('avail') ?></select></label>
    </div>
    <div class="row">
      <label class="check"><input type="checkbox" name="personal_data" value="1"<?= $v('personal_data') ? ' checked' : '' ?>> Kişisel veri içerir</label>
      <label class="check"><input type="checkbox" name="special_category" value="1"<?= $v('special_category') ? ' checked' : '' ?>> Özel nitelikli kişisel veri (sağlık, biyometrik…)</label>
      <label>Tedarikçi <select name="supplier_id"><?= Suppliers::options(id_or_null($v('supplier_id'))) ?></select></label>
    </div>
    <p class="muted small">Kurallar: "Gizli/Çok gizli" sınıf en az orta gizlilik ister; kamuya açık varlık kişisel veri içeremez; özel nitelikli veri en az "Gizli" sınıfta tutulur.</p>
    <label>Açıklama <textarea name="description" rows="3"><?= e($v('description')) ?></textarea></label>
    <div class="actions">
      <button class="btn btn-primary"><?= $isNew ? 'Ekle' : 'Kaydet' ?></button>
      <a class="btn" href="<?= $isNew ? '/inventory' : '/inventory/' . e($a['code']) ?>">Vazgeç</a>
    </div>
  </form>
</section>
