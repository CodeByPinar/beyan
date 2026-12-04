<?php
use Beyan\Suppliers;
$isNew = $s === null;
$v = static fn (string $k, $d = null) => $s[$k] ?? $d;
$critHints = [
    'low'      => 'Durursa iş etkilenmez ya da kolayca yerine konur.',
    'medium'   => 'Durursa bazı işler yavaşlar; birkaç gün idare edilir.',
    'high'     => 'Durursa önemli bir hizmet aksar; yerine koymak zaman alır.',
    'critical' => 'Durursa kurumun temel işi durur.',
];
$dataHints = [
    'none'         => 'Kurumun hiçbir verisini görmez (ör. temizlik firması).',
    'internal'     => 'Kuruma özel ama gizli olmayan bilgilere erişir.',
    'confidential' => 'Ticari sır, finans ya da müşteri bilgisi gibi gizli verilere erişir.',
    'personal'     => 'Çalışan ya da müşterilerin kişisel verilerini işler (bordro, CRM, bulut).',
];
$back = $isNew ? '/suppliers' : '/suppliers/' . e($s['code']);
?>
<p class="crumbs"><a href="/suppliers">Tedarikçiler</a><?= $isNew ? '' : ' / <a href="/suppliers/' . e($s['code']) . '">' . e($s['code']) . '</a>' ?></p>
<div class="page-head"><div><h1><?= e($title) ?></h1>
  <p class="muted">Hizmet aldığınız ve bilgilerinize ya da sistemlerinize erişen firmalar. Ne kadar kritik olduklarına ve hangi verilere eriştiklerine göre sözleşmede bulunması gereken güvenlik maddeleri değişir.</p></div></div>

<form method="post" action="<?= $isNew ? '/suppliers' : '/suppliers/' . e($s['code']) ?>" class="stack" data-stepper>
  <?= csrf_field() ?>

  <fieldset class="step" data-title="Tedarikçi">
    <legend>1. Hangi firma, ne hizmeti veriyor?</legend>
    <div class="row">
      <label>Firma adı <input name="name" value="<?= e($v('name')) ?>" required maxlength="200"></label>
      <label>Ne tür bir hizmet? <select name="category" required><?= options(Suppliers::CATEGORIES, $v('category'), 'Seçin') ?></select></label>
    </div>
    <label>Hizmetin kısa tanımı <textarea name="service" rows="2" required placeholder="Örn. Bordro hesaplama ve SGK bildirgeleri"><?= e($v('service')) ?></textarea></label>
    <div class="row">
      <label>Kurumda bu firmadan kim sorumlu? <select name="owner_user_id" required><?= user_options(id_or_null($v('owner_user_id')), true, 'Seçin') ?></select></label>
      <label>Firmadaki irtibat kişisi <small class="muted">(isteğe bağlı)</small><input name="contact_name" value="<?= e($v('contact_name')) ?>" maxlength="120"></label>
      <label>İrtibat e-postası <small class="muted">(isteğe bağlı)</small><input type="email" name="contact_email" value="<?= e($v('contact_email')) ?>" maxlength="190"></label>
    </div>
  </fieldset>

  <fieldset class="step" data-title="Önem ve veri">
    <legend>2. Ne kadar önemli, hangi verilere erişiyor?</legend>
    <fieldset>
      <legend>Bu firma bir gün hizmet veremezse?</legend>
      <div class="choice-cards">
        <?php foreach (Suppliers::CRITICALITY as $k => $l): ?>
          <label><input type="radio" name="criticality" value="<?= e($k) ?>" required data-group-label="Kritiklik"<?= $v('criticality', 'medium') === $k ? ' checked' : '' ?>> <b><?= e($l) ?></b><small><?= e($critHints[$k] ?? '') ?></small></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <fieldset>
      <legend>Hangi verilere erişiyor?</legend>
      <div class="choice-cards">
        <?php foreach (Suppliers::DATA_ACCESS as $k => $l): ?>
          <label><input type="radio" name="data_access" value="<?= e($k) ?>" required data-group-label="Veri erişimi"<?= $v('data_access', 'none') === $k ? ' checked' : '' ?>> <b><?= e($l) ?></b><small><?= e($dataHints[$k] ?? '') ?></small></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <div class="row">
      <label>Ülke <input name="country" value="<?= e($v('country', 'Türkiye')) ?>" maxlength="80"></label>
      <label>Sertifikaları <small class="muted">(isteğe bağlı)</small><input name="certifications" value="<?= e($v('certifications')) ?>" maxlength="255" placeholder="ISO 27001, SOC 2 Tip II…"></label>
    </div>
    <label class="check"><input type="checkbox" name="cross_border" value="1" data-label="Yurt dışına veri aktarımı"<?= $v('cross_border') ? ' checked' : '' ?>> Veriler Türkiye dışındaki sunuculara gidiyor (KVKK m.9; ör. yurt dışı bulut)</label>
  </fieldset>

  <fieldset class="step" data-title="Sözleşme">
    <legend>3. Sözleşmede neler var?</legend>
    <div class="row">
      <label>Başlangıç <input type="date" name="contract_start" value="<?= e($v('contract_start')) ?>"></label>
      <label>Bitiş <input type="date" name="contract_end" value="<?= e($v('contract_end')) ?>"></label>
      <label>Firma ne sıklıkla değerlendirilsin? <select name="review_months"><?= options([6 => '6 ayda bir', 12 => 'Yılda bir', 24 => '2 yılda bir'], (string) $v('review_months', 12)) ?></select></label>
    </div>
    <fieldset>
      <legend>Sözleşmedeki güvenlik maddeleri <small class="muted">(5.20)</small></legend>
      <div class="checks">
        <?php foreach (Suppliers::CLAUSES as $k => $l): ?>
          <label><input type="checkbox" name="<?= e($k) ?>" value="1" data-label="<?= e($l) ?>" data-on="Var" data-off="Yok"<?= $v($k) ? ' checked' : '' ?>> <span><?= e($l) ?></span></label>
        <?php endforeach; ?>
      </div>
      <p class="muted small">Kişisel veri işleyen firma, veri işleme sözleşmesi ve gizlilik maddesi olmadan; yüksek ya da kritik firma, güvenlik gereksinimleri ve olay bildirimi maddesi olmadan etkinleştirilemez. Yeni firma "aday" olarak kaydedilir; maddeler tamamsa firma sayfasından etkinleştirilir.</p>
    </fieldset>
    <label>Notlar <small class="muted">(isteğe bağlı)</small><textarea name="notes" rows="2"><?= e($v('notes')) ?></textarea></label>
  </fieldset>

  <fieldset class="step step-review" data-title="Özet">
    <legend>4. Kontrol edin</legend>
    <dl data-review></dl>
  </fieldset>

  <div class="actions">
    <button class="btn btn-primary" data-step-submit><?= $isNew ? 'Kaydet' : 'Güncelle' ?></button>
    <a class="btn btn-ghost" href="<?= $back ?>">Vazgeç</a>
  </div>
</form>
