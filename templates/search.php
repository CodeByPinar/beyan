<?php $n = array_sum(array_map('count', $groups)); ?>
<div class="page-head">
  <div>
    <h1>Arama</h1>
    <p class="muted"><?= $q === '' ? 'Kontroller, maddeler, aksiyonlar, bulgular, dokümanlar, kanıtlar ve riskler' : "“" . e($q) . "” için $n sonuç" ?></p>
  </div>
</div>

<form class="filters" method="get" action="/search" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Ör. 8.24, şifreleme, AKS-2026-0003, RISK-2026-0007" autofocus>
  <button class="btn btn-primary">Ara</button>
</form>

<?php if ($q !== '' && mb_strlen($q) < 2): ?>
  <p class="muted">En az 2 karakter girin.</p>
<?php elseif ($q !== '' && !$groups): ?>
  <section class="card empty"><p class="muted">Sonuç bulunamadı.</p></section>
<?php endif; ?>

<?php foreach ($groups as $g => $hits): ?>
  <section class="card search-group">
    <h2><?= e($g) ?> <small class="muted"><?= count($hits) ?></small></h2>
    <?php foreach ($hits as $h): ?>
      <div class="search-hit">
        <a class="code" href="<?= e($h['url']) ?>"><?= e($h['code'] ?: '—') ?></a>
        <a href="<?= e($h['url']) ?>"><?= e($h['title']) ?></a>
        <span class="muted small"><?= e($h['meta']) ?></span>
      </div>
    <?php endforeach; ?>
  </section>
<?php endforeach; ?>
