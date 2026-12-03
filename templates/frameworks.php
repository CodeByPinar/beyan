<?php
use Beyan\Auth;
use Beyan\Frameworks;
?>
<div class="page-head">
  <div>
    <h1>Mevzuat eşleme</h1>
    <p class="muted">Ek A kontrollerinin ve ISO 27001 maddelerinin ulusal düzenlemeler ve çerçevelerle eşlemesi. Kapsama, çalışma SoA'sındaki uygulanma durumundan hesaplanır.</p>
  </div>
  <div class="actions"><?php if (Auth::can('admin')): ?><a class="btn" href="/compliance/new">Yeni çerçeve</a><?php endif; ?></div>
</div>
<div class="fw-grid">
<?php foreach ($rows as $f): $s = $f['summary']; ?>
  <a class="card fw-card<?= (int) $f['is_active'] ? '' : ' is-off' ?>" href="/compliance/<?= e($f['code']) ?>">
    <div class="fw-top">
      <div><span class="code"><?= e($f['code']) ?></span><h2><?= e($f['name']) ?></h2><p class="muted small"><?= e($f['issuer']) ?> · <?= e($f['version_label']) ?></p></div>
      <?= gauge_svg((int) $s['pct'], 'kapsama') ?>
    </div>
    <div class="fw-states">
      <?php foreach (Frameworks::STATES as $k => [$l, $tone]): if (!$s[$k]) { continue; } ?>
        <span class="badge t-<?= $tone ?>"><?= e($l) ?> <?= (int) $s[$k] ?></span>
      <?php endforeach; ?>
      <?php if ($s['conflicts']): ?><span class="badge t-crit"><?= (int) $s['conflicts'] ?> çelişki</span><?php endif; ?>
    </div>
    <?php if (!(int) $f['is_active']): ?><p class="muted small">İzlenmiyor</p><?php endif; ?>
  </a>
<?php endforeach; ?>
</div>
<p class="muted small">Gereksinim başlıkları kaynak metnin Beyan tarafından yazılmış özetleridir; eşlemeler başlangıç önerisidir ve kurumunuzun hukuk/uyum birimince gözden geçirilmelidir.</p>
