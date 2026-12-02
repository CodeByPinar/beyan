<?php /** Hazırlık skoru kartı: $readiness = Readiness::compute() */ ?>
<section class="card">
  <div class="section-head">
    <h2>Denetime hazırlık</h2>
    <a class="small" href="/reports">Raporlar →</a>
  </div>
  <div class="score">
    <?= gauge_svg((int) $readiness['score']) ?>
    <div class="score-parts">
      <?php $sc = (int) $readiness['score']; ?>
      <p><span class="grade <?= $sc >= 85 ? 't-ok' : ($sc >= 40 ? 't-part' : 't-crit') ?>"><?= e($readiness['grade']) ?></span></p>
      <?php foreach ($readiness['parts'] as $k => $p): ?>
        <div class="score-part" title="<?= e($p['detail']) ?>">
          <span><?= e($p['label']) ?> <small class="muted">×<?= \Beyan\Readiness::WEIGHTS[$k] ?></small></span>
          <?= pct_bar((int) $p['pct']) ?>
          <span class="num"><?= (int) $p['pct'] ?>%</span>
        </div>
      <?php endforeach; ?>
      <?php foreach ($readiness['penalties'] as $pen): ?>
        <p class="penalty">−<?= (int) $pen['points'] ?> puan: <?= e($pen['label']) ?></p>
      <?php endforeach; ?>
    </div>
  </div>
  <?php if ($readiness['blockers']): ?>
    <h3 class="small">Belgelendirme denetimini durduracak eksikler</h3>
    <ul class="blockers small">
      <?php foreach ($readiness['blockers'] as $b): ?><li><?= e($b) ?></li><?php endforeach; ?>
    </ul>
  <?php else: ?>
    <p class="ok-note small">Engelleyici eksik yok.</p>
  <?php endif; ?>
</section>
