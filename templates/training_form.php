<?php
use Beyan\Training;
$isNew = $t === null;
$v = static fn (string $k, $d = null) => $t[$k] ?? $d;
?>
<p class="crumbs"><a href="/trainings">Eğitimler</a><?= $isNew ? '' : ' / <a href="/trainings/' . e($t['code']) . '">' . e($t['code']) . '</a>' ?></p>
<div class="page-head"><div><h1><?= e($title) ?></h1></div></div>
<section class="card">
  <form method="post" action="<?= $isNew ? '/trainings' : '/trainings/' . e($t['code']) ?>" class="stack">
    <?= csrf_field() ?>
    <div class="row">
      <label>Başlık <input name="title" value="<?= e($v('title')) ?>" required maxlength="200"></label>
      <label>Konu <select name="topic" required><?= options(Training::TOPICS, $v('topic'), 'Seçin') ?></select></label>
      <label>Sorumlu <select name="owner_user_id" required><?= user_options(id_or_null($v('owner_user_id')), true, 'Seçin') ?></select></label>
    </div>
    <div class="row">
      <label class="check"><input type="checkbox" name="mandatory" value="1"<?= $v('mandatory', 1) ? ' checked' : '' ?>> Zorunlu (matrise girer)</label>
      <label>Hedef kitle <select name="audience"><?= options(['all' => 'Tüm personel', 'department' => 'Belirli departman'], $v('audience', 'all')) ?></select></label>
      <label>Departman <input name="audience_value" value="<?= e($v('audience_value')) ?>" list="depts" maxlength="100"></label>
      <datalist id="depts"><?php foreach ($depts as $d): ?><option value="<?= e($d) ?>"><?php endforeach; ?></datalist>
    </div>
    <div class="row">
      <label>Geçerlilik <select name="validity_months"><?= options(['' => 'Süresiz', 6 => '6 ay', 12 => '12 ay', 24 => '24 ay', 36 => '36 ay'], $isNew ? '12' : (string) $t['validity_months']) ?></select></label>
      <label>Geçme puanı <input type="number" name="pass_score" min="1" max="100" value="<?= e($v('pass_score')) ?>" placeholder="boş: puansız"></label>
    </div>
    <label>Açıklama <textarea name="description" rows="3"><?= e($v('description')) ?></textarea></label>
    <div class="actions"><button class="btn btn-primary"><?= $isNew ? 'Oluştur' : 'Kaydet' ?></button><a class="btn" href="<?= $isNew ? '/trainings' : '/trainings/' . e($t['code']) ?>">Vazgeç</a></div>
  </form>
</section>
