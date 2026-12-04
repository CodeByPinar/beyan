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
$classHints = [
    'public'       => 'Herkes görebilir: web sitesi, broşür, ilan.',
    'internal'     => 'Çalışanlar görebilir, dışarıya verilmez: prosedürler, iç duyurular.',
    'confidential' => 'Yalnızca ilgili kişiler görebilir: sözleşmeler, müşteri ve personel bilgileri.',
    'restricted'   => 'Çok az kişi görebilir; sızarsa ciddi zarar: şifreler, birleşme planları, sağlık verileri.',
];
$back = $isNew ? '/inventory' : '/inventory/' . e($a['code']);
?>
<p class="crumbs"><a href="/inventory">Varlık envanteri</a><?= $isNew ? '' : ' / <a href="/inventory/' . e($a['code']) . '">' . e($a['code']) . '</a>' ?></p>
<div class="page-head"><div><h1><?= e($title) ?></h1>
  <p class="muted">Varlık, korunması gereken her şeydir: bilgiler, yazılımlar, cihazlar, hizmetler, binalar. Riskler ve olaylar varlıklara bağlanır.</p></div></div>

<form method="post" action="<?= $isNew ? '/inventory' : '/inventory/' . e($a['code']) ?>" class="stack" data-stepper>
  <?= csrf_field() ?>

  <fieldset class="step" data-title="Varlık">
    <legend>1. Ne, kimin, nerede?</legend>
    <div class="row">
      <label>Adı <input name="name" value="<?= e($v('name')) ?>" required maxlength="200" placeholder="Örn. Müşteri veritabanı"></label>
      <label>Türü <select name="asset_type" required><?= options(Assets::TYPES, $v('asset_type'), 'Seçin') ?></select></label>
    </div>
    <div class="row">
      <label>Sahibi <small class="muted">(kararları veren kişi)</small><select name="owner_user_id" required><?= user_options(id_or_null($v('owner_user_id')), true, 'Seçin') ?></select></label>
      <label>Günlük işleten birim ya da kişi <small class="muted">(isteğe bağlı)</small><input name="custodian" value="<?= e($v('custodian')) ?>" maxlength="200" placeholder="Örn. Bilgi İşlem"></label>
      <label>Nerede? <small class="muted">(isteğe bağlı)</small><input name="location" value="<?= e($v('location')) ?>" maxlength="200" placeholder="Örn. İstanbul DC, AWS eu-central-1"></label>
    </div>
    <label>Açıklama <small class="muted">(isteğe bağlı)</small><textarea name="description" rows="3"><?= e($v('description')) ?></textarea></label>
  </fieldset>

  <fieldset class="step" data-title="Önem">
    <legend>2. Ne kadar önemli?</legend>
    <fieldset>
      <legend>Kimler görebilir? <small class="muted">(sınıflandırma)</small></legend>
      <div class="choice-cards">
        <?php foreach (Assets::CLASSES as $k => $l): ?>
          <label><input type="radio" name="classification" value="<?= e($k) ?>" required data-group-label="Sınıflandırma"<?= $v('classification', 'internal') === $k ? ' checked' : '' ?>> <b><?= e($l) ?></b><small><?= e($classHints[$k] ?? '') ?></small></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <div class="row">
      <label>Sızarsa zarar ne olur? <small class="muted">(gizlilik)</small><select name="conf"><?= $cia('conf') ?></select></label>
      <label>Bozulur ya da değişirse? <small class="muted">(bütünlük)</small><select name="integ"><?= $cia('integ') ?></select></label>
      <label>Kullanılamazsa? <small class="muted">(erişilebilirlik)</small><select name="avail"><?= $cia('avail') ?></select></label>
    </div>
    <p class="muted small">"Gizli" ya da "Çok gizli" bir varlıkta sızma zararı en az "Orta" olmalı.</p>
  </fieldset>

  <fieldset class="step" data-title="Kişisel veri">
    <legend>3. Kişisel veri ve tedarikçi</legend>
    <label class="check"><input type="checkbox" name="personal_data" value="1" data-label="Kişisel veri içerir"<?= $v('personal_data') ? ' checked' : '' ?>> Çalışan, müşteri ya da başka kişilere ait veri içeriyor (ad, telefon, T.C. kimlik no…)</label>
    <div data-show-when="personal_data=1">
      <label class="check"><input type="checkbox" name="special_category" value="1" data-label="Özel nitelikli kişisel veri"<?= $v('special_category') ? ' checked' : '' ?>> Sağlık, biyometrik, din, sendika gibi özel nitelikli veri de içeriyor</label>
      <p class="muted small">Özel nitelikli veri içeren varlık en az "Gizli" sınıfta olmalı. Kamuya açık bir varlık kişisel veri içeremez.</p>
    </div>
    <label>Bir tedarikçi mi işletiyor? <select name="supplier_id"><?= Suppliers::options(id_or_null($v('supplier_id'))) ?></select></label>
  </fieldset>

  <fieldset class="step step-review" data-title="Özet">
    <legend>4. Kontrol edin</legend>
    <dl data-review></dl>
  </fieldset>

  <div class="actions">
    <button class="btn btn-primary" data-step-submit><?= $isNew ? 'Ekle' : 'Kaydet' ?></button>
    <a class="btn btn-ghost" href="<?= $back ?>">Vazgeç</a>
  </div>
</form>
