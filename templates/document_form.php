<?php
use Beyan\Db;
use Beyan\Documents;
$isNew = $d === null;
$controls = Db::all('SELECT id, code, title FROM controls ORDER BY sort_key');
$clauses = Db::all('SELECT id, code, title FROM clauses ORDER BY sort_key');
?>
<p class="crumbs"><a href="/documents">Dokümanlar</a><?= $isNew ? '' : ' / <a href="/documents/' . e($d['code']) . '">' . e($d['code']) . '</a>' ?></p>
<div class="page-head"><div><h1><?= e($title) ?></h1>
  <?php if (!$isNew && $d['status'] === 'active'): ?><p class="muted">Sürüm numarasını değiştirirseniz doküman taslağa düşer ve yeniden onay gerekir.</p><?php endif; ?>
</div></div>

<section class="card">
  <form method="post" action="<?= $isNew ? '/documents' : '/documents/' . e($d['code']) ?>" class="stack">
    <?= csrf_field() ?>
    <div class="row">
      <label>Kod <input name="code" value="<?= e($d['code'] ?? '') ?>" required pattern="[A-Za-z]{2,5}-\d{2,4}" placeholder="POL-001"<?= $isNew ? '' : ' readonly' ?>></label>
      <label>Tür <select name="doc_type" required><?= options(Documents::TYPES, $d['doc_type'] ?? null, 'Seçin') ?></select></label>
      <label>Sürüm <input name="version" value="<?= e($d['version'] ?? '1.0') ?>" required maxlength="20"></label>
      <label>Sınıf <select name="classification"><?= options(Documents::CLASSES, $d['classification'] ?? 'internal') ?></select></label>
    </div>
    <label>Başlık <input name="title" value="<?= e($d['title'] ?? '') ?>" required maxlength="200"></label>
    <div class="row">
      <label>Sahibi <select name="owner_user_id" required><?= user_options(id_or_null($d['owner_user_id'] ?? null), true, 'Seçin') ?></select></label>
      <label>Gözden geçirme sıklığı <select name="review_months"><?= options([6 => '6 ay', 12 => '12 ay', 24 => '24 ay', 36 => '36 ay'], (string) ($d['review_months'] ?? 12)) ?></select></label>
      <label>Dosya (kanıt kütüphanesinden) <select name="evidence_id"><option value="">—</option>
        <?php foreach ($library as $ev): ?><option value="<?= (int) $ev['id'] ?>"<?= (int) ($d['evidence_id'] ?? 0) === (int) $ev['id'] ? ' selected' : '' ?>><?= e($ev['title']) ?></option><?php endforeach; ?>
      </select></label>
    </div>
    <label>Özet / amaç <textarea name="summary" rows="3"><?= e($d['summary'] ?? '') ?></textarea></label>
    <label class="check"><input type="checkbox" name="requires_ack" value="1"<?= (int) ($d['requires_ack'] ?? 0) ? ' checked' : '' ?>>
      Personelden okundu onayı iste <small class="muted">(7.3 farkındalık — her yeni sürümde onay yenilenir)</small></label>
    <fieldset>
      <legend>İlgili BGYS maddeleri</legend>
      <div class="checks">
        <?php foreach ($clauses as $c): ?>
          <label><input type="checkbox" name="clauses[]" value="<?= (int) $c['id'] ?>"<?= in_array((int) $c['id'], $linked['clauses'], true) ? ' checked' : '' ?>> <b class="code"><?= e($c['code']) ?></b> <?= e($c['title']) ?></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <fieldset>
      <legend>İlgili Ek A kontrolleri</legend>
      <div class="checks">
        <?php foreach ($controls as $c): ?>
          <label><input type="checkbox" name="controls[]" value="<?= (int) $c['id'] ?>"<?= in_array((int) $c['id'], $linked['controls'], true) ? ' checked' : '' ?>> <b class="code"><?= e($c['code']) ?></b> <?= e($c['title']) ?></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <div class="actions">
      <button class="btn btn-primary"><?= $isNew ? 'Oluştur' : 'Kaydet' ?></button>
      <a class="btn" href="<?= $isNew ? '/documents' : '/documents/' . e($d['code']) ?>">Vazgeç</a>
    </div>
  </form>
</section>
