<?php
use Beyan\Risks;
$isNew = $r === null;
$v = static fn (string $k, $d = null) => $r[$k] ?? $d;
$sel = array_flip($assetIds);
$consHints = [
    'confidentiality' => 'Bilgiyi görmemesi gereken biri görür ya da bilgi dışarı sızar.',
    'integrity'       => 'Bilgi izinsiz değişir, bozulur ya da yanlış olur.',
    'availability'    => 'Sistem ya da bilgi gerektiğinde kullanılamaz.',
    'compliance'      => 'Kanuna, sözleşmeye ya da düzenleyici kurala aykırı düşülür.',
];
$back = $isNew ? '/risks' : '/risks/' . e($r['code']);
?>
<p class="crumbs"><a href="/risks">Risk kaydı</a><?= $isNew ? '' : ' / <a href="/risks/' . e($r['code']) . '">' . e($r['code']) . '</a>' ?></p>
<div class="page-head"><div><h1><?= e($title) ?></h1>
  <p class="muted">Risk, kuruma zarar verebilecek bir olaydır. Önce ne olabileceğini yazın, sonra ne kadar olası ve ne kadar zararlı olduğunu seçin. Ne yapılacağına (işleme kararı) risk kaydedildikten sonra karar verilir.</p></div></div>

<form method="post" action="<?= $isNew ? '/risks' : '/risks/' . e($r['code']) ?>" class="stack" data-stepper>
  <?= csrf_field() ?>

  <fieldset class="step" data-title="Risk">
    <legend>1. Ne olabilir?</legend>
    <label>Kısa başlık <input name="title" value="<?= e($v('title')) ?>" required maxlength="255" placeholder="Örn. Müşteri veritabanına yetkisiz erişim"></label>
    <div class="row">
      <label>Kim ya da ne zarar verebilir? <small class="muted">(tehdit)</small><input name="threat" value="<?= e($v('threat')) ?>" required maxlength="255" placeholder="Örn. Parolası çalınan bir çalışan hesabı"></label>
      <label>Hangi zayıflıktan yararlanır? <small class="muted">(zafiyet)</small><input name="vulnerability" value="<?= e($v('vulnerability')) ?>" required maxlength="255" placeholder="Örn. Uzaktan erişimde iki adımlı doğrulama yok"></label>
    </div>
    <fieldset>
      <legend>Olursa ne kaybedilir?</legend>
      <div class="choice-cards">
        <?php foreach (Risks::CONSEQUENCES as $k => $l): ?>
          <label><input type="radio" name="consequence" value="<?= e($k) ?>" required data-group-label="Etkilenen özellik"<?= $v('consequence') === $k ? ' checked' : '' ?>> <b><?= e($l) ?></b><small><?= e($consHints[$k] ?? '') ?></small></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <label>Açıklama <small class="muted">(isteğe bağlı)</small><textarea name="description" rows="3"><?= e($v('description')) ?></textarea></label>
  </fieldset>

  <fieldset class="step" data-title="Değerlendirme">
    <legend>2. Ne kadar olası, ne kadar zararlı?</legend>
    <p class="step-help">Bugünkü durumu değerlendirin; henüz alınmamış önlemleri hesaba katmayın.</p>
    <fieldset>
      <legend>Olasılık: ne sıklıkla olabilir?</legend>
      <div class="choice-cards">
        <?php foreach (Risks::LIKELIHOOD as $k => [$l, $d]): ?>
          <label><input type="radio" name="likelihood" value="<?= $k ?>" required data-label="<?= $k ?> · <?= e($l) ?>" data-group-label="Olasılık"<?= (int) $v('likelihood', 3) === $k ? ' checked' : '' ?>> <b><?= $k ?> · <?= e($l) ?></b><small><?= e($d) ?></small></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <fieldset>
      <legend>Etki: olursa ne kadar zarar verir?</legend>
      <div class="choice-cards">
        <?php foreach (Risks::IMPACT as $k => [$l, $d]): ?>
          <label><input type="radio" name="impact" value="<?= $k ?>" required data-label="<?= $k ?> · <?= e($l) ?>" data-group-label="Etki"<?= (int) $v('impact', 3) === $k ? ' checked' : '' ?>> <b><?= $k ?> · <?= e($l) ?></b><small><?= e($d) ?></small></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <p class="help-box" data-risk-score></p>
    <div class="row">
      <label>Riskten kim sorumlu? <select name="owner_user_id" required><?= user_options(id_or_null($v('owner_user_id')), true, 'Seçin') ?></select></label>
      <label>Ne sıklıkla gözden geçirilsin? <select name="review_months"><?= options([3 => '3 ayda bir', 6 => '6 ayda bir', 12 => 'Yılda bir', 24 => '2 yılda bir'], (string) $v('review_months', 12)) ?></select></label>
    </div>
  </fieldset>

  <fieldset class="step" data-title="Varlıklar">
    <legend>3. Hangi sistemler ya da bilgiler etkilenir?</legend>
    <?php if ($assets): ?>
      <p class="step-help">Envanterden etkilenen varlıkları seçin. Emin değilseniz bu adımı geçebilirsiniz. <b data-count-of="asset_ids[]">0</b> seçili.</p>
      <div class="checks checks-tall">
        <?php foreach ($assets as $a): ?>
          <label><input type="checkbox" name="asset_ids[]" value="<?= (int) $a['id'] ?>" data-group-label="Varlıklar"<?= isset($sel[(int) $a['id']]) ? ' checked' : '' ?>> <span><b><?= e($a['code']) ?></b> <?= e($a['name']) ?></span></label>
        <?php endforeach; ?>
      </div>
    <?php else: ?><p class="muted">Envanterde varlık yok. Bu adımı geçebilir, sonra <a href="/inventory/new">varlık ekleyebilirsiniz</a>.</p><?php endif; ?>
  </fieldset>

  <fieldset class="step step-review" data-title="Özet">
    <legend>4. Kontrol edin</legend>
    <p class="step-help">Kaydettikten sonra risk sayfasında ne yapılacağını seçersiniz: azaltmak, kabul etmek, aktarmak ya da kaçınmak.</p>
    <dl data-review></dl>
  </fieldset>

  <div class="actions">
    <button class="btn btn-primary" data-step-submit><?= $isNew ? 'Riski kaydet' : 'Güncelle' ?></button>
    <a class="btn btn-ghost" href="<?= $back ?>">Vazgeç</a>
  </div>
</form>
