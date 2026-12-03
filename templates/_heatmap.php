<?php
// Girdi: $heat [olasılık][etki] => adet, $view 'inherent'|'residual', $appetite, $link (bool), $sel [l,i] seçili hücre
use Beyan\Risks;
$sel ??= [null, null];
$link ??= true;
?>
<div class="heat" role="table" aria-label="Risk ısı haritası (<?= $view === 'residual' ? 'kalan' : 'doğal' ?> risk)">
  <div class="heat-ylabel" aria-hidden="true">Olasılık →</div>
  <div class="heat-grid">
    <?php for ($l = 5; $l >= 1; $l--): ?>
      <div class="heat-axis" role="rowheader" title="<?= e(Risks::LIKELIHOOD[$l][1]) ?>"><?= $l ?> <span><?= e(Risks::LIKELIHOOD[$l][0]) ?></span></div>
      <?php for ($i = 1; $i <= 5; $i++):
        $n = (int) ($heat[$l][$i] ?? 0);
        $cls = 'h-' . Risks::level($l * $i) . ($l * $i > $appetite ? ' h-over' : '') . ($n ? '' : ' h-empty')
             . ((int) $sel[0] === $l && (int) $sel[1] === $i ? ' h-sel' : '');
        $lbl = "Olasılık $l × Etki $i = " . ($l * $i) . " · $n risk";
      ?>
        <?php if ($link && $n): ?>
          <a class="heat-cell <?= $cls ?>" role="cell" href="/risks?view=<?= e($view) ?>&amp;l=<?= $l ?>&amp;i=<?= $i ?>&amp;status=active" title="<?= e($lbl) ?>"><?= $n ?></a>
        <?php else: ?>
          <span class="heat-cell <?= $cls ?>" role="cell" title="<?= e($lbl) ?>"><?= $n ?: '' ?></span>
        <?php endif; ?>
      <?php endfor; ?>
    <?php endfor; ?>
    <div></div>
    <?php for ($i = 1; $i <= 5; $i++): ?>
      <div class="heat-axis heat-x" title="<?= e(Risks::IMPACT[$i][1]) ?>"><?= $i ?> <span><?= e(Risks::IMPACT[$i][0]) ?></span></div>
    <?php endfor; ?>
  </div>
  <div class="heat-xlabel" aria-hidden="true">Etki →</div>
</div>
<p class="muted small heat-legend">
  <span class="sw h-low"></span> Düşük (1–4) <span class="sw h-medium"></span> Orta (5–9) <span class="sw h-high"></span> Yüksek (10–14)
  <span class="sw h-critical"></span> Kritik (15–25) · Kalın çerçeve: risk iştahının (<?= (int) $appetite ?>) üzerinde
</p>
