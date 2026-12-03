<?php
$isNew = $p === null;
$v = static fn (string $k, $d = null) => $p[$k] ?? $d;
?>
<p class="crumbs"><a href="/people">Personel</a><?= $isNew ? '' : ' / <a href="/people/' . (int) $p['id'] . '">' . e($p['name']) . '</a>' ?></p>
<div class="page-head"><div><h1><?= e($title) ?></h1></div></div>
<section class="card">
  <form method="post" action="<?= $isNew ? '/people' : '/people/' . (int) $p['id'] ?>" class="stack">
    <?= csrf_field() ?>
    <div class="row">
      <label>Sicil <input name="sicil" value="<?= e($v('sicil')) ?>" required maxlength="32"></label>
      <label>Ad soyad <input name="name" value="<?= e($v('name')) ?>" required maxlength="120"></label>
      <label>Departman <input name="department" value="<?= e($v('department')) ?>" list="depts" required maxlength="100"></label>
      <datalist id="depts"><?php foreach ($depts as $d): ?><option value="<?= e($d) ?>"><?php endforeach; ?></datalist>
    </div>
    <div class="row">
      <label>Unvan <input name="job_title" value="<?= e($v('job_title')) ?>" maxlength="100"></label>
      <label>E-posta <input type="email" name="email" value="<?= e($v('email')) ?>" maxlength="190"></label>
      <label>İşe başlangıç <input type="date" name="start_date" value="<?= e($v('start_date')) ?>"></label>
    </div>
    <div class="actions"><button class="btn btn-primary"><?= $isNew ? 'Ekle' : 'Kaydet' ?></button><a class="btn" href="/people">Vazgeç</a></div>
  </form>
</section>
