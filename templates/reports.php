<?php
use Beyan\Auth;
use Beyan\Soa;
$approved = Soa::currentApproved();
$working = Soa::workingVersion();
?>
<div class="page-head">
  <div>
    <h1>Raporlar</h1>
    <p class="muted">Yönetime ve denetçiye sunulacak çıktılar. Yazdırılabilir sayfalar tarayıcıdan PDF olarak kaydedilebilir.</p>
  </div>
</div>

<div class="grid-2 wide-left">
  <?= \Beyan\View::partial('_readiness', ['readiness' => $readiness]) ?>

  <section class="card">
    <h2>Ek A uygulanma eğilimi</h2>
    <?php if (count($trend) < 2): ?>
      <p class="muted">Eğilim en az iki onaylı sürümle çizilir.</p>
      <?php if ($trend): $t = $trend[0]; ?>
        <p>v<?= (int) $t['version_no'] ?>: <b><?= (int) $t['implemented'] ?></b> uygulandı, <b><?= (int) $t['partial'] ?></b> kısmen / <?= (int) $t['applicable'] ?> uygulanabilir</p>
      <?php endif; ?>
    <?php else:
      $W = 320; $H = 130; $pad = 24; $n = count($trend);
      $pts = [];
      foreach ($trend as $i => $t) {
          $pct = (int) $t['applicable'] ? round(((int) $t['implemented'] + 0.5 * (int) $t['partial']) * 100 / (int) $t['applicable']) : 0;
          $x = $n === 1 ? $W / 2 : $pad + $i * ($W - 2 * $pad) / ($n - 1);
          $y = $H - $pad - $pct * ($H - 2 * $pad) / 100;
          $pts[] = [$x, $y, $pct, (int) $t['version_no']];
      }
    ?>
      <svg class="trend" viewBox="0 0 <?= $W ?> <?= $H ?>" role="img" aria-label="Sürümlere göre uygulanma yüzdesi">
        <?php foreach ([0, 50, 100] as $g): $gy = $H - $pad - $g * ($H - 2 * $pad) / 100; ?>
          <line class="grid" x1="<?= $pad ?>" x2="<?= $W - $pad ?>" y1="<?= $gy ?>" y2="<?= $gy ?>"/><text x="2" y="<?= $gy + 3 ?>"><?= $g ?></text>
        <?php endforeach; ?>
        <polyline class="ln" points="<?= e(implode(' ', array_map(static fn ($p) => round($p[0], 1) . ',' . round($p[1], 1), $pts))) ?>"/>
        <?php foreach ($pts as [$x, $y, $pct, $no]): ?>
          <circle class="pt" cx="<?= round($x, 1) ?>" cy="<?= round($y, 1) ?>" r="3.5"/>
          <text x="<?= round($x, 1) ?>" y="<?= round($y - 7, 1) ?>" text-anchor="middle"><?= $pct ?>%</text>
          <text x="<?= round($x, 1) ?>" y="<?= $H - 6 ?>" text-anchor="middle">v<?= $no ?></text>
        <?php endforeach; ?>
      </svg>
      <p class="muted small">Ağırlıklı oran: uygulandı = 1, kısmen = 0,5; onaylanmış sürümler.</p>
    <?php endif; ?>
  </section>
</div>

<div class="report-links">
  <section class="card">
    <h2><a href="/reports/executive">Yönetici özeti</a></h2>
    <p class="small muted">Tek sayfa: hazırlık skoru, engelleyiciler, uygunsuzluklar, aksiyonlar, son denetim ve gözden geçirme.</p>
  </section>
  <section class="card">
    <h2><a href="/reports/gap">Boşluk analizi</a></h2>
    <p class="small muted">Uygulanmamış ya da kısmen uygulanmış kontroller ve maddeler; sorumlu, hedef tarih ve açık aksiyonlarla.</p>
  </section>
  <?php if ($approved): ?>
  <section class="card">
    <h2><a href="/soa/<?= (int) $approved['version_no'] ?>/print">Yürürlükteki SoA (v<?= (int) $approved['version_no'] ?>)</a></h2>
    <p class="small muted">Yazdırılabilir bildirge · <a href="/soa/<?= (int) $approved['version_no'] ?>/json">JSON</a> · <a href="/soa/<?= (int) $approved['version_no'] ?>/csv">CSV</a> · <a href="/soa/<?= (int) $approved['version_no'] ?>/verify">bütünlük doğrulama</a></p>
  </section>
  <?php endif; ?>
  <section class="card">
    <h2><a href="/actions.csv?status=all">Aksiyon listesi (CSV)</a></h2>
    <p class="small muted">Tüm aksiyonlar; Excel'de doğrudan açılır.</p>
  </section>
  <?php if (Auth::can('edit')): ?>
  <section class="card">
    <h2><a href="/soa/import">SoA içe aktar</a></h2>
    <p class="small muted">Excel'de tutulan mevcut SoA'yı CSV olarak açık taslağa aktarın.<?= $working && $working['status'] === 'draft' ? '' : ' Önce taslak açılmalı.' ?></p>
  </section>
  <?php endif; ?>
</div>
