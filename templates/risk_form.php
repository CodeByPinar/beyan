<?php
use Beyan\Risks;
$isNew = $r === null;
$v = static fn (string $k, $d = null) => $r[$k] ?? $d;
$sel = array_flip($assetIds);
?>
<p class="crumbs"><a href="/risks">Risk kaydı</a><?= $isNew ? '' : ' / <a href="/risks/' . e($r['code']) . '">' . e($r['code']) . '</a>' ?></p>
<div class="page-head"><div><h1><?= e($title) ?></h1><p class="muted">Risk = olasılık × etki. Değerlendirme, işleme kararından önce yapılır.</p></div></div>

<section class="card">
  <form method="post" action="<?= $isNew ? '/risks' : '/risks/' . e($r['code']) ?>" class="stack">
    <?= csrf_field() ?>
    <label>Başlık <input name="title" value="<?= e($v('title')) ?>" required maxlength="255" placeholder="Örn. Müşteri veritabanına yetkisiz erişim"></label>
    <div class="row">
      <label>Tehdit <input name="threat" value="<?= e($v('threat')) ?>" required maxlength="255" placeholder="Kim/ne zarar verebilir?"></label>
      <label>Zafiyet <input name="vulnerability" value="<?= e($v('vulnerability')) ?>" required maxlength="255" placeholder="Hangi zayıflıktan yararlanır?"></label>
    </div>
    <div class="row">
      <label>Etkilenen özellik <select name="consequence" required><?= options(Risks::CONSEQUENCES, $v('consequence'), 'Seçin') ?></select></label>
      <label>Risk sahibi <select name="owner_user_id" required><?= user_options(id_or_null($v('owner_user_id')), true, 'Seçin') ?></select></label>
      <label>Gözden geçirme <select name="review_months"><?= options([3 => '3 ayda bir', 6 => '6 ayda bir', 12 => 'Yılda bir', 24 => '2 yılda bir'], (string) $v('review_months', 12)) ?></select></label>
    </div>
    <div class="row">
      <label>Olasılık <select name="likelihood" required>
        <?php foreach (Risks::LIKELIHOOD as $k => [$l, $d]): ?><option value="<?= $k ?>"<?= (int) $v('likelihood', 3) === $k ? ' selected' : '' ?>><?= $k ?> · <?= e($l) ?> — <?= e($d) ?></option><?php endforeach; ?>
      </select></label>
      <label>Etki <select name="impact" required>
        <?php foreach (Risks::IMPACT as $k => [$l, $d]): ?><option value="<?= $k ?>"<?= (int) $v('impact', 3) === $k ? ' selected' : '' ?>><?= $k ?> · <?= e($l) ?> — <?= e($d) ?></option><?php endforeach; ?>
      </select></label>
    </div>
    <label>Açıklama <textarea name="description" rows="3"><?= e($v('description')) ?></textarea></label>
    <div>
      <p class="label">Etkilenen varlıklar</p>
      <?php if ($assets): ?>
        <div class="checks">
          <?php foreach ($assets as $a): ?>
            <label><input type="checkbox" name="asset_ids[]" value="<?= (int) $a['id'] ?>"<?= isset($sel[(int) $a['id']]) ? ' checked' : '' ?>> <span><b><?= e($a['code']) ?></b> <?= e($a['name']) ?></span></label>
          <?php endforeach; ?>
        </div>
      <?php else: ?><p class="muted small">Envanterde varlık yok. <a href="/inventory/new">Varlık ekleyin</a>.</p><?php endif; ?>
    </div>
    <div class="actions">
      <button class="btn btn-primary"><?= $isNew ? 'Kaydet' : 'Güncelle' ?></button>
      <a class="btn" href="<?= $isNew ? '/risks' : '/risks/' . e($r['code']) ?>">Vazgeç</a>
    </div>
  </form>
</section>
