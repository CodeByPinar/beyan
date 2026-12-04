<?php use Beyan\Auth; use Beyan\Consistency; ?>
<div class="page-head">
  <div>
    <h1>Panel</h1>
    <p class="muted"><?= e(setting('org_name')) ?></p>
  </div>
  <?php if ($version): ?>
  <div class="version-pill">
    Gösterilen: <strong>v<?= (int) $version['version_no'] ?></strong>
    <span class="badge st-<?= e($version['status']) ?>"><?= e(VERSION_STATUSES[$version['status']]) ?></span>
    <?php if ($approved && $approved['id'] !== $version['id']): ?>
      <span class="muted">· Yürürlükte: <a href="/soa/<?= (int) $approved['version_no'] ?>">v<?= (int) $approved['version_no'] ?></a></span>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<?php if (Auth::can('admin') && setting('setup_done', '1') !== '1'): ?>
<section class="card setup-banner">
  <div><h2>Kuruluma başlayın</h2>
    <p class="muted">Kurum adını, risk iştahını ve takip sürelerini birkaç kısa adımda girin. Sonra Ek A kontrollerine geçersiniz.</p></div>
  <a class="btn btn-primary" href="/setup">Başla →</a>
</section>
<?php endif; ?>

<div class="grid-2 wide-left">
  <?= \Beyan\View::partial('_readiness', ['readiness' => $readiness]) ?>
  <section class="card">
    <h2>BGYS durumu</h2>
    <ul class="plain">
      <li class="link-row"><a href="/clauses">Maddeler 4–10 karşılanan</a><b><?= (int) $isms['clauses_ok'] ?> / <?= (int) $isms['clauses_n'] ?></b></li>
      <li class="link-row"><a href="/audits">Açık büyük uygunsuzluk</a><b class="<?= (int) $isms['major_open'] ? 'penalty' : '' ?>"><?= (int) $isms['major_open'] ?></b></li>
      <li class="link-row"><a href="/audits">Açık küçük uygunsuzluk</a><b><?= (int) $isms['minor_open'] ?></b></li>
      <li class="link-row"><a href="/actions">Açık aksiyon</a><b><?= (int) $isms['actions_open'] ?></b></li>
      <li class="link-row"><a href="/actions?status=active&amp;overdue=1">Gecikmiş aksiyon</a><b class="<?= (int) $isms['actions_late'] ? 'penalty' : '' ?>"><?= (int) $isms['actions_late'] ?></b></li>
      <li class="link-row"><a href="/documents?due=1">Gözden geçirmesi gecikmiş doküman</a><b class="<?= (int) $isms['docs_late'] ? 'penalty' : '' ?>"><?= (int) $isms['docs_late'] ?></b></li>
    </ul>
    <p class="small"><a href="/me">Benim işlerim →</a> · <a href="/reports/executive">Yönetici özeti →</a></p>
  </section>
</div>

<div class="grid-2 wide-left">
  <section class="card">
    <div class="section-head">
      <h2>Risk ısı haritası <small class="muted">kalan risk</small></h2>
      <a class="small" href="/risks">Risk kaydı →</a>
    </div>
    <?php if ((int) ($rstats['total'] ?? 0) === 0): ?>
      <p class="muted">Henüz risk değerlendirmesi yok. <a href="/risks/new">İlk riski kaydedin</a> — 6.1.2 bunu zorunlu kılar.</p>
    <?php else: ?>
      <?php $hasResidual = array_sum(array_map('array_sum', $heat)) > 0; ?>
      <?= \Beyan\View::partial('_heatmap', ['heat' => $hasResidual ? $heat : $heatIn, 'view' => $hasResidual ? 'residual' : 'inherent', 'appetite' => $appetite]) ?>
      <p class="small">
        <?= (int) $rstats['total'] ?> aktif risk ·
        <a href="/risks?status=open" class="<?= (int) $rstats['open_n'] ? 'penalty' : '' ?>"><?= (int) $rstats['open_n'] ?> karar bekliyor</a> ·
        <a href="/risks?status=active&amp;over=1" class="<?= (int) $rstats['over_n'] ? 'penalty' : '' ?>"><?= (int) $rstats['over_n'] ?> iştah üstü</a> ·
        <?= (int) $rstats['accepted_n'] ?> kabul edildi
      </p>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2>Operasyon</h2>
    <ul class="plain">
      <li class="link-row"><a href="/incidents">Açık olay</a><b class="<?= (int) ($istats['severe_n'] ?? 0) ? 'penalty' : '' ?>"><?= (int) ($istats['open_n'] ?? 0) ?><?= (int) ($istats['severe_n'] ?? 0) ? ' · ' . (int) $istats['severe_n'] . ' yüksek' : '' ?></b></li>
      <li class="link-row"><a href="/incidents?status=all&amp;pdb=1">KVKK bildirimi bekleyen</a><b class="<?= (int) ($istats['kvkk_pending_n'] ?? 0) ? 'penalty' : '' ?>"><?= (int) ($istats['kvkk_pending_n'] ?? 0) ?></b></li>
      <li class="link-row"><a href="/suppliers?status=current&amp;due=1">Değerlendirmesi gecikmiş tedarikçi</a><b class="<?= (int) ($sstats['due_n'] ?? 0) ? 'penalty' : '' ?>"><?= (int) ($sstats['due_n'] ?? 0) ?></b></li>
      <li class="link-row"><a href="/suppliers?status=candidate">Aday tedarikçi</a><b><?= (int) ($sstats['candidate_n'] ?? 0) ?></b></li>
      <li class="link-row"><a href="/training">Eğitim uyumu</a><b class="<?= $tpct < $ttarget ? 'penalty' : '' ?>">%<?= (int) $tpct ?> <small class="muted">hedef %<?= (int) $ttarget ?></small></b></li>
      <li class="link-row"><a href="/acks">Politika onayı</a><b>%<?= (int) $ackpct ?></b></li>
    </ul>
    <p class="small"><a href="/incidents/new">Olay bildir →</a> · <a href="/compliance">Mevzuat eşleme →</a></p>
  </section>
</div>

<?php if (!$version): ?>
  <section class="card empty">
    <h2>Henüz bir SoA yok</h2>
    <p>İlk taslağı açtığınızda 93 kontrolün tamamı “karar yok” durumunda gelir.</p>
    <?php if (Auth::can('edit')): ?>
      <form method="post" action="/soa/new"><?= csrf_field() ?><button class="btn btn-primary">İlk taslağı aç</button></form>
    <?php endif; ?>
  </section>
<?php else:
  $tot = ['total' => 0, 'applicable' => 0, 'excluded' => 0, 'undecided' => 0, 'implemented' => 0, 'partial' => 0, 'not_started' => 0];
  foreach ($stats as $s) { foreach ($tot as $k => $_) { $tot[$k] += (int) $s[$k]; } }
  $pct = static fn (int $a, int $b): int => $b > 0 ? (int) round($a * 100 / $b) : 0;
?>
  <section class="kpis">
    <a class="kpi" href="/controls?app=1">
      <span class="kpi-top"><span class="kpi-label">Uygulanabilir</span><span class="kpi-icon"><?= icon('layers') ?></span></span>
      <span class="kpi-value"><?= $tot['applicable'] ?><small> / <?= $tot['total'] ?></small></span>
      <span class="kpi-note">Ek A kontrolü</span>
    </a>
    <a class="kpi" href="/controls?app=0">
      <span class="kpi-top"><span class="kpi-label">Hariç</span><span class="kpi-icon muted"><?= icon('ban') ?></span></span>
      <span class="kpi-value"><?= $tot['excluded'] ?></span>
      <span class="kpi-note">Gerekçesiyle dışarıda</span>
    </a>
    <div class="kpi">
      <span class="kpi-top"><span class="kpi-label">Uygulandı</span><span class="kpi-icon ok"><?= icon('check') ?></span></span>
      <span class="kpi-value"><?= $pct($tot['implemented'], $tot['applicable']) ?><small>%</small></span>
      <span class="kpi-note"><?= $tot['implemented'] ?> tam · <?= $tot['partial'] ?> kısmen</span>
    </div>
    <a class="kpi <?= $tot['undecided'] ? 'kpi-warn' : '' ?>" href="/controls?app=none">
      <span class="kpi-top"><span class="kpi-label">Karar bekleyen</span><span class="kpi-icon part"><?= icon('clock') ?></span></span>
      <span class="kpi-value"><?= $tot['undecided'] ?></span>
      <span class="kpi-note">Uygulanabilirlik kararı yok</span>
    </a>
  </section>

  <div class="grid-2">
    <section class="card">
      <h2>Temaya göre uygulama</h2>
      <table class="themes">
        <thead><tr><th>Tema</th><th class="num">Uyg.</th><th>Durum</th><th class="num">%</th></tr></thead>
        <tbody>
        <?php foreach ($stats as $s): $a = (int) $s['applicable']; ?>
          <tr>
            <td><a href="/controls?theme=<?= e($s['theme']) ?>"><?= e(THEMES[$s['theme']]) ?></a></td>
            <td class="num"><?= $a ?>/<?= (int) $s['total'] ?></td>
            <td>
              <?php
                // CSP satır içi stile izin vermez; genişlikler SVG öznitelikleriyle verilir.
                $wOk = $a ? (int) $s['implemented'] * 100 / $a : 0;
                $wPart = $a ? (int) $s['partial'] * 100 / $a : 0;
              ?>
              <svg class="bar" viewBox="0 0 100 10" preserveAspectRatio="none" role="img"
                   aria-label="<?= (int) $s['implemented'] ?> uygulandı, <?= (int) $s['partial'] ?> kısmen, <?= $a - (int) $s['implemented'] - (int) $s['partial'] ?> başlanmadı">
                <rect class="seg-none" x="0" y="0" width="100" height="10"/>
                <rect class="seg-ok" x="0" y="0" width="<?= round($wOk, 2) ?>" height="10"/>
                <rect class="seg-part" x="<?= round($wOk, 2) ?>" y="0" width="<?= round($wPart, 2) ?>" height="10"/>
              </svg>
            </td>
            <td class="num"><?= $pct((int) $s['implemented'], $a) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <p class="legend"><span class="dot seg-ok"></span>Uygulandı <span class="dot seg-part"></span>Kısmen <span class="dot seg-none"></span>Başlanmadı</p>
    </section>

    <section class="card">
      <h2>Tutarlılık denetimi</h2>
      <div class="level-counts">
        <?php foreach (Consistency::LEVELS as $lv => $label): ?>
          <span class="lv lv-<?= $lv ?>"><b><?= $counts[$lv] ?></b> <?= e($label) ?></span>
        <?php endforeach; ?>
      </div>
      <?php if (!$findings): ?>
        <p class="ok-note">Tutarsızlık bulunmadı.</p>
      <?php else: ?>
        <ul class="findings">
          <?php foreach (array_slice($findings, 0, 12) as $f): ?>
            <li class="lv-<?= e($f['level']) ?>">
              <a href="<?= e($f['url']) ?>"><b><?= e($f['control']) ?></b> <?= e($f['title']) ?></a>
              <span><?= e($f['message']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if (count($findings) > 12): ?><p class="muted">ve <?= count($findings) - 12 ?> bulgu daha…</p><?php endif; ?>
      <?php endif; ?>
    </section>
  </div>
<?php endif; ?>
