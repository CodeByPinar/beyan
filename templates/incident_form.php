<?php
use Beyan\Auth;
use Beyan\Incidents;
use Beyan\Suppliers;
$isNew = $i === null;
$v = static fn (string $k, $d = null) => $i[$k] ?? $d;
$sel = array_flip($assetIds);
?>
<p class="crumbs"><a href="/incidents">Olay kaydı</a><?= $isNew ? '' : ' / <a href="/incidents/' . e($i['code']) . '">' . e($i['code']) . '</a>' ?></p>
<div class="page-head"><div><h1><?= e($title) ?></h1>
  <?php if ($isNew): ?><p class="muted">Şüphelendiğiniz her güvenlik olayını bildirin (Ek A 6.8). Emin olmasanız da bildirmek doğru davranıştır.</p><?php endif; ?></div></div>

<section class="card">
  <form method="post" action="<?= $isNew ? '/incidents' : '/incidents/' . e($i['code']) ?>" class="stack">
    <?= csrf_field() ?>
    <label>Başlık <input name="title" value="<?= e($v('title')) ?>" required maxlength="255" placeholder="Ne oldu? Kısaca"></label>
    <div class="row">
      <label>Kategori <select name="category" required><?= options(Incidents::CATEGORIES, $v('category'), 'Seçin') ?></select></label>
      <label>Önem <select name="severity" required><?= options(Incidents::SEVERITIES, $v('severity', 'medium')) ?></select></label>
      <label>Gerçekleşme <input type="datetime-local" name="occurred_at" value="<?= e(dt_input($v('occurred_at'))) ?>"></label>
      <label>Tespit <input type="datetime-local" name="detected_at" value="<?= e(dt_input($v('detected_at')) ?: date('Y-m-d\TH:i')) ?>" required></label>
    </div>
    <label>Açıklama <small class="muted">(ne gördünüz, hangi sistem, kim etkilendi, şu ana kadar ne yapıldı)</small><textarea name="description" rows="5" required><?= e($v('description')) ?></textarea></label>
    <div class="row">
      <label class="check"><input type="checkbox" name="personal_data_breach" value="1"<?= $v('personal_data_breach') ? ' checked' : '' ?>> Kişisel veri ihlali olabilir (KVKK 72 saat sayacı başlar)</label>
      <label>Etkilenen kayıt sayısı <input type="number" min="0" name="affected_records" value="<?= e($v('affected_records')) ?>"></label>
      <label>İlgili tedarikçi <select name="supplier_id"><?= Suppliers::options(id_or_null($v('supplier_id'))) ?></select></label>
      <?php if (Auth::can('edit')): ?><label>Olay sorumlusu <select name="handler_user_id"><?= user_options(id_or_null($v('handler_user_id')), true, 'Atanmadı') ?></select></label><?php endif; ?>
    </div>
    <?php if ($assets): ?>
    <div>
      <p class="label">Etkilenen varlıklar</p>
      <div class="checks">
        <?php foreach ($assets as $a): ?><label><input type="checkbox" name="asset_ids[]" value="<?= (int) $a['id'] ?>"<?= isset($sel[(int) $a['id']]) ? ' checked' : '' ?>> <span><b><?= e($a['code']) ?></b> <?= e($a['name']) ?></span></label><?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
    <?php if (Auth::can('edit')): ?>
      <details class="disclose"<?= $controlIds ? ' open' : '' ?>>
        <summary>İlgili Ek A kontrolleri <small class="muted">(atlatılan ya da yetersiz kalan; SoA'da "uygulandı" ise tutarlılık uyarısı üretir)</small></summary>
        <?= control_checks('control_ids', $controlIds) ?>
      </details>
      <?php if (!$isNew): ?>
        <label>Kök neden <textarea name="root_cause" rows="3"><?= e($v('root_cause')) ?></textarea></label>
        <label>Çıkarılan dersler <small class="muted">(5.27)</small><textarea name="lessons_learned" rows="3"><?= e($v('lessons_learned')) ?></textarea></label>
      <?php endif; ?>
    <?php endif; ?>
    <div class="actions">
      <button class="btn btn-primary"><?= $isNew ? 'Bildir' : 'Kaydet' ?></button>
      <a class="btn" href="<?= $isNew ? '/incidents' : '/incidents/' . e($i['code']) ?>">Vazgeç</a>
    </div>
  </form>
</section>
