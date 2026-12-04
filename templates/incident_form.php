<?php
use Beyan\Auth;
use Beyan\Incidents;
use Beyan\Suppliers;
$isNew = $i === null;
$v = static fn (string $k, $d = null) => $i[$k] ?? $d;
$sel = array_flip($assetIds);
$sevHints = [
    'low'      => 'Tek kişi ya da tek cihaz etkilendi; iş aksamadı.',
    'medium'   => 'Bir birim etkilendi ya da kısa süreli aksama oldu.',
    'high'     => 'Birden çok birim ya da müşteriler etkilendi; veri kaybı ihtimali var.',
    'critical' => 'Kurum genelinde kesinti, kesin veri sızıntısı ya da yasal bildirim gerekiyor.',
];
$canEdit = Auth::can('edit');
$back = $isNew ? '/incidents' : '/incidents/' . e($i['code']);
?>
<p class="crumbs"><a href="/incidents">Olay kaydı</a><?= $isNew ? '' : ' / <a href="/incidents/' . e($i['code']) . '">' . e($i['code']) . '</a>' ?></p>
<div class="page-head"><div><h1><?= e($title) ?></h1>
  <?php if ($isNew): ?><p class="muted">Bilgi güvenliğini bozan ya da bozmuş olabilecek her durumu bildirin: şüpheli e-posta, kaybolan dizüstü, yanlış kişiye giden dosya, çalışmayan sistem. Emin olmasanız da bildirin; değerlendirmeyi bilgi güvenliği ekibi yapar.</p><?php endif; ?></div></div>

<form method="post" action="<?= $isNew ? '/incidents' : '/incidents/' . e($i['code']) ?>" class="stack" data-stepper>
  <?= csrf_field() ?>

  <fieldset class="step" data-title="Ne oldu?">
    <legend>1. Ne oldu?</legend>
    <label>Kısaca <input name="title" value="<?= e($v('title')) ?>" required maxlength="255" placeholder="Örn. Muhasebeye sahte fatura e-postası geldi, ek açıldı"></label>
    <label>Ne tür bir olay? <select name="category" required><?= options(Incidents::CATEGORIES, $v('category'), 'Seçin') ?></select></label>
    <label>Ayrıntılar <small class="muted">(ne gördünüz, hangi sistem, kim etkilendi, şu ana kadar ne yapıldı)</small><textarea name="description" rows="5" required><?= e($v('description')) ?></textarea></label>
  </fieldset>

  <fieldset class="step" data-title="Ne zaman, ne kadar ciddi?">
    <legend>2. Ne zaman oldu, ne kadar ciddi?</legend>
    <div class="row">
      <label>Ne zaman fark edildi? <input type="datetime-local" name="detected_at" value="<?= e(dt_input($v('detected_at')) ?: date('Y-m-d\TH:i')) ?>" required></label>
      <label>Ne zaman olmuş olabilir? <small class="muted">(biliniyorsa)</small><input type="datetime-local" name="occurred_at" value="<?= e(dt_input($v('occurred_at'))) ?>"></label>
    </div>
    <fieldset>
      <legend>Ne kadar ciddi?</legend>
      <div class="choice-cards">
        <?php foreach (Incidents::SEVERITIES as $k => $l): ?>
          <label><input type="radio" name="severity" value="<?= e($k) ?>" required data-group-label="Önem"<?= $v('severity', 'medium') === $k ? ' checked' : '' ?>> <b><?= e($l) ?></b><small><?= e($sevHints[$k] ?? '') ?></small></label>
        <?php endforeach; ?>
      </div>
      <p class="muted small">Emin değilseniz "Orta" seçin; ekip gerekirse değiştirir.</p>
    </fieldset>
  </fieldset>

  <fieldset class="step" data-title="Etki">
    <legend>3. Neler etkilendi?</legend>
    <label class="check"><input type="checkbox" name="personal_data_breach" value="1" data-label="Kişisel veri ihlali olabilir"<?= $v('personal_data_breach') ? ' checked' : '' ?>> Kişilerin verileri (ad, telefon, T.C. kimlik no, sağlık bilgisi…) yetkisiz kişilere ulaşmış olabilir</label>
    <div class="help-box" data-show-when="personal_data_breach=1">
      <p><b>Kişisel veri ihlali.</b> Kurum, öğrendiği andan itibaren 72 saat içinde Kişisel Verileri Koruma Kurulu'na bildirim yapmalıdır. Kayıt açılınca son an hesaplanır ve yöneticilere hemen e-posta gider.</p>
      <label>Yaklaşık kaç kişinin verisi? <small class="muted">(bilinmiyorsa boş bırakın)</small><input type="number" min="0" name="affected_records" value="<?= e($v('affected_records')) ?>"></label>
    </div>
    <label>Bir tedarikçiden mi kaynaklandı? <select name="supplier_id"><?= Suppliers::options(id_or_null($v('supplier_id'))) ?></select></label>
    <?php if ($assets): ?>
    <fieldset>
      <legend>Etkilenen sistemler ve bilgiler <small class="muted">(isteğe bağlı)</small></legend>
      <div class="checks">
        <?php foreach ($assets as $a): ?><label><input type="checkbox" name="asset_ids[]" value="<?= (int) $a['id'] ?>" data-group-label="Etkilenen varlıklar"<?= isset($sel[(int) $a['id']]) ? ' checked' : '' ?>> <span><b><?= e($a['code']) ?></b> <?= e($a['name']) ?></span></label><?php endforeach; ?>
      </div>
    </fieldset>
    <?php endif; ?>
  </fieldset>

  <?php if ($canEdit): ?>
  <fieldset class="step" data-title="Ekip değerlendirmesi">
    <legend>4. Ekip değerlendirmesi <small class="muted">(bilgi güvenliği ekibi doldurur)</small></legend>
    <label>Olay sorumlusu <select name="handler_user_id"><?= user_options(id_or_null($v('handler_user_id')), true, 'Atanmadı') ?></select></label>
    <details class="disclose"<?= $controlIds ? ' open' : '' ?>>
      <summary>İlgili Ek A kontrolleri <small class="muted">(atlatılan ya da yetersiz kalan; SoA'da "uygulandı" ise tutarlılık uyarısı üretir)</small></summary>
      <?= control_checks('control_ids', $controlIds) ?>
    </details>
    <?php if (!$isNew): ?>
      <label>Neden oldu? <small class="muted">(kök neden)</small><textarea name="root_cause" rows="3"><?= e($v('root_cause')) ?></textarea></label>
      <label>Bir daha olmaması için ne öğrendik? <small class="muted">(5.27)</small><textarea name="lessons_learned" rows="3"><?= e($v('lessons_learned')) ?></textarea></label>
    <?php endif; ?>
  </fieldset>
  <?php endif; ?>

  <fieldset class="step step-review" data-title="Özet">
    <legend><?= $canEdit ? '5' : '4' ?>. Kontrol edin</legend>
    <?php if ($isNew): ?><p class="step-help">Yüksek ya da kritik olaylarda ve kişisel veri ihlalinde yöneticilere hemen e-posta gider. Olayın gidişatını Olay kaydı sayfasından izleyebilirsiniz.</p><?php endif; ?>
    <dl data-review></dl>
  </fieldset>

  <div class="actions">
    <button class="btn btn-primary" data-step-submit><?= $isNew ? 'Bildir' : 'Kaydet' ?></button>
    <a class="btn btn-ghost" href="<?= $back ?>">Vazgeç</a>
  </div>
</form>
