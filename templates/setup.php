<?php
$org = setting('org_name');
$appetite = setting('risk_appetite', '8');
$presets = [
    '4'  => ['Temkinli', 'Yalnızca düşük riskler (puan 4 ve altı) sahibince kabul edilebilir. Denetimi yoğun sektörler için.'],
    '8'  => ['Dengeli', 'Düşük ve orta riskler (puan 8 ve altı) sahibince kabul edilebilir. Çoğu kurum için uygun.'],
    '12' => ['Esnek', 'Yüksek risklerin bir kısmı (puan 12 ve altı) sahibince kabul edilebilir. Küçük ekipler için başlangıç.'],
];
$isPreset = isset($presets[$appetite]);
?>
<div class="page-head"><div><h1>Hoş geldiniz</h1>
  <p class="muted">Beyan'ı kurumunuza göre ayarlamak için dört kısa adım. Hepsi sonradan Ayarlar sayfasından değiştirilebilir.</p></div></div>

<form method="post" action="/setup" class="stack" data-stepper data-extra-steps="Ek A kontrolleri">
  <?= csrf_field() ?>

  <fieldset class="step" data-title="Kurum">
    <legend>1. Kurumunuz</legend>
    <label>Kurum adı <small class="muted">(Uygulanabilirlik Bildirgesi ve raporların başlığında görünür)</small>
      <input name="org_name" value="<?= e($org === 'Kurum Adı' ? '' : $org) ?>" required maxlength="200" placeholder="Örnek Lojistik A.Ş."></label>
  </fieldset>

  <fieldset class="step" data-title="Risk iştahı">
    <legend>2. Ne kadar risk kabul edilebilir?</legend>
    <p class="step-help">Her risk olasılık × etki ile 1–25 arası puan alır. Önlemlerden sonra kalan puan bu sınırın üstündeyse, riski yalnızca yönetici ya da onaylayıcı kabul edebilir.</p>
    <div class="choice-cards">
      <?php foreach ($presets as $k => [$l, $h]): ?>
        <label><input type="radio" name="risk_appetite" value="<?= $k ?>" required data-label="<?= e($l) ?> (<?= $k ?>)" data-group-label="Risk iştahı"<?= $appetite === (string) $k ? ' checked' : '' ?>> <b><?= e($l) ?> · <?= $k ?></b><small><?= e($h) ?></small></label>
      <?php endforeach; ?>
      <label><input type="radio" name="risk_appetite" value="custom" data-label="Özel" data-group-label="Risk iştahı"<?= $isPreset ? '' : ' checked' ?>> <b>Özel</b><small>Puanı kendiniz girin.</small></label>
    </div>
    <div data-show-when="risk_appetite=custom">
      <label>Puan (1–25) <input type="number" name="risk_appetite_custom" min="1" max="25" value="<?= e($isPreset ? '' : $appetite) ?>" required></label>
    </div>
  </fieldset>

  <fieldset class="step" data-title="Takip">
    <legend>3. Takip süreleri</legend>
    <p class="step-help">Önerilen değerler hazır; emin değilseniz değiştirmeyin.</p>
    <div class="row">
      <label>Kanıtın geçerliliği bitmeden kaç gün önce uyarılsın? <input type="number" name="evidence_warn_days" min="0" max="365" value="<?= e(setting('evidence_warn_days', '30')) ?>" required></label>
      <label>Eğitim tamamlama hedefi (%) <input type="number" name="training_target" min="0" max="100" value="<?= e(setting('training_target', '90')) ?>" required></label>
    </div>
  </fieldset>

  <fieldset class="step" data-title="Güvenlik">
    <legend>4. Giriş güvenliği</legend>
    <label class="check"><input type="checkbox" name="require_2fa" value="1" data-label="İki adımlı doğrulama zorunlu"<?= setting('require_2fa', '0') === '1' ? ' checked' : '' ?>> Yönetici ve onaylayıcılar için iki adımlı doğrulama (telefondaki doğrulama uygulaması) zorunlu olsun</label>
    <p class="muted small">Açıksa bu rollerdeki kullanıcılar, doğrulamayı açana kadar girişten sonra doğrulama kurulum sayfasına yönlendirilir. Önerilir.</p>
  </fieldset>

  <fieldset class="step step-review" data-title="Özet">
    <legend>5. Kontrol edin</legend>
    <p class="step-help">Kaydedince Ek A kontrolleri açılır. Her kontrol için kurumunuzda uygulanıp uygulanmadığını seçerek Uygulanabilirlik Bildirgesi'ni (SoA) hazırlamaya başlarsınız.</p>
    <dl data-review></dl>
  </fieldset>

  <div class="actions"><button class="btn btn-primary" data-step-submit>Kurulumu tamamla</button></div>
</form>
