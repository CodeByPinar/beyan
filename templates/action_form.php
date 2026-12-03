<?php
use Beyan\Actions;
$v = static fn (string $k) => $a[$k] ?? ($preset[$k] ?? null);
$isNew = $a === null;
?>
<p class="crumbs"><a href="/actions">Aksiyonlar</a><?= $isNew ? '' : ' / <a href="/actions/' . e($a['code']) . '">' . e($a['code']) . '</a>' ?></p>
<div class="page-head"><div><h1><?= e($title) ?></h1></div></div>

<section class="card">
  <form method="post" action="<?= $isNew ? '/actions' : '/actions/' . e($a['code']) ?>" class="stack">
    <?= csrf_field() ?>
    <label>Başlık <input name="title" value="<?= e($v('title')) ?>" required maxlength="255"></label>
    <div class="row">
      <?php if ($isNew): ?>
        <label>Kaynak <select name="source" required><?= options(Actions::SOURCES, $v('source') ?: 'gap') ?></select></label>
      <?php endif; ?>
      <label>Öncelik <select name="priority"><?= options(Actions::PRIORITIES, $v('priority') ?? 'medium') ?></select></label>
      <label>Sorumlu <select name="owner_user_id" required><?= user_options(id_or_null($v('owner_user_id')), true, 'Seçin') ?></select></label>
      <label>Termin <input type="date" name="due_date" value="<?= e($v('due_date') ?? date('Y-m-d', strtotime('+30 days'))) ?>" required></label>
    </div>
    <?php if ($isNew): ?>
      <div class="row">
        <label>Ek A kontrolü <select name="control_id"><?= control_options(id_or_null($v('control_id'))) ?></select></label>
        <label>Madde <select name="clause_id"><?= clause_options(id_or_null($v('clause_id'))) ?></select></label>
        <label>Risk kodu <input name="risk_code" value="<?= e($v('risk_code')) ?>" placeholder="RSK-2026-0001" pattern="[Rr]([Ii][Ss]|[Ss])[Kk]-\d{4}-\d{4,}"></label>
      </div>
      <?php if ($v('finding_id')): ?><input type="hidden" name="finding_id" value="<?= (int) $v('finding_id') ?>"><?php endif; ?>
      <?php if ($v('review_id')): ?><input type="hidden" name="review_id" value="<?= (int) $v('review_id') ?>"><?php endif; ?>
      <?php if ($v('incident_id')): ?><input type="hidden" name="incident_id" value="<?= (int) $v('incident_id') ?>"><?php endif; ?>
      <?php if ($v('supplier_id')): ?><input type="hidden" name="supplier_id" value="<?= (int) $v('supplier_id') ?>"><?php endif; ?>
    <?php endif; ?>
    <label>Açıklama <textarea name="description" rows="4"><?= e($v('description')) ?></textarea></label>
    <label>Kök neden <small class="muted">(düzeltici faaliyette beklenir: neden oldu, tekrarı nasıl önlenir?)</small>
      <textarea name="root_cause" rows="3"><?= e($v('root_cause')) ?></textarea></label>
    <div class="actions">
      <button class="btn btn-primary"><?= $isNew ? 'Oluştur' : 'Kaydet' ?></button>
      <a class="btn" href="<?= $isNew ? '/actions' : '/actions/' . e($a['code']) ?>">Vazgeç</a>
    </div>
  </form>
</section>
