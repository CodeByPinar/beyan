<?php use Beyan\Auth; ?>
<div class="page-head">
  <div><h1>Politika onayları</h1><p class="muted">"Okudum, anladım" onayı gerektiren belgeler (5.10, 6.2, 7.3). Belgenin yeni sürümü yeniden onay ister.</p></div>
</div>
<?= Beyan\View::partial('_training_tabs', ['on' => 'acks']) ?>
<section class="kpis">
  <span class="kpi"><span class="kpi-label">Genel onay oranı</span><span class="kpi-value">%<?= (int) $pct ?></span></span>
  <span class="kpi"><span class="kpi-label">Belge</span><span class="kpi-value"><?= count($docs) ?></span></span>
  <span class="kpi"><span class="kpi-label">Etkin personel</span><span class="kpi-value"><?= (int) $people ?></span></span>
</section>
<?php if (!$docs): ?>
  <section class="card empty"><p class="muted">Onay gerektiren etkin belge yok. Belge düzenleme ekranında "personel onayı gerekir" seçeneğini işaretleyin.</p></section>
<?php else: ?>
<div class="table-wrap">
  <table class="list">
    <thead><tr><th>Belge</th><th>Sürüm</th><th class="num">Onaylayan</th><th class="wide">Oran</th></tr></thead>
    <tbody>
    <?php foreach ($docs as $d): $p = $people ? (int) round($d['acked'] * 100 / $people) : 100; ?>
      <tr><td><a href="/acks/<?= e($d['code']) ?>"><b><?= e($d['code']) ?></b> <?= e($d['title']) ?></a></td><td>v<?= e($d['version']) ?></td>
        <td class="num"><?= (int) $d['acked'] ?>/<?= (int) $people ?></td><td><?= pct_bar($p) ?> <span class="small">%<?= $p ?></span></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
