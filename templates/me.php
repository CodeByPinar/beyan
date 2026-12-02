<?php
use Beyan\Actions;
use Beyan\Auth;
use Beyan\ControlTests;
use Beyan\Documents;
$me = Auth::user();
$total = count($controls) + count($actions) + count($verify) + count($tests) + count($docs)
    + ($approvals ? (int) (bool) $approvals['soa'] + count($approvals['docs']) + count($approvals['findings']) : 0);
?>
<div class="page-head">
  <div>
    <h1>Benim işlerim</h1>
    <p class="muted"><?= e($me['name']) ?> · <?= $total ? "$total bekleyen iş" : 'bekleyen iş yok' ?></p>
  </div>
</div>

<?php if ($approvals && ($approvals['soa'] || $approvals['docs'] || $approvals['findings'])): ?>
<section class="card open-version">
  <h2>Onayınızı bekleyenler</h2>
  <ul class="plain">
    <?php if ($approvals['soa']): ?>
      <li class="link-row"><a href="/soa/<?= (int) $approvals['soa']['version_no'] ?>">SoA v<?= (int) $approvals['soa']['version_no'] ?> onay bekliyor</a><span class="badge st-in_review">İncelemede</span></li>
    <?php endif; ?>
    <?php foreach ($approvals['docs'] as $d): ?>
      <li class="link-row"><a href="/documents/<?= e($d['code']) ?>"><b class="code"><?= e($d['code']) ?></b> <?= e($d['title']) ?> · sürüm <?= e($d['version']) ?></a><?= status_badge('doc', 'draft') ?></li>
    <?php endforeach; ?>
    <?php foreach ($approvals['findings'] as $f): ?>
      <li class="link-row"><a href="/findings/<?= e($f['code']) ?>"><b class="code"><?= e($f['code']) ?></b> <?= e($f['title']) ?></a><span class="badge t-ok">Kapatılabilir</span></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<div class="grid-2">
  <section class="card">
    <h2>Aksiyonlarım <small class="muted"><?= count($actions) ?></small></h2>
    <?php if (!$actions): ?><p class="ok-note">Açık aksiyonunuz yok.</p><?php else: ?>
      <ul class="plain">
        <?php foreach ($actions as $a): $late = is_overdue($a['due_date']); ?>
          <li class="link-row">
            <span><a href="/actions/<?= e($a['code']) ?>"><b class="code"><?= e($a['code']) ?></b> <?= e($a['title']) ?></a>
              <small class="<?= $late ? 'penalty' : 'muted' ?>"><?= e(fmt_date($a['due_date'])) ?><?= $late ? ' · gecikmiş' : '' ?></small></span>
            <?= status_badge('action', $a['status']) ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Doğrulamanızı bekleyen aksiyonlar <small class="muted"><?= count($verify) ?></small></h2>
    <?php if (!$verify): ?><p class="muted">Yok.</p><?php else: ?>
      <ul class="plain">
        <?php foreach ($verify as $a): ?>
          <li class="link-row"><span><a href="/actions/<?= e($a['code']) ?>"><b class="code"><?= e($a['code']) ?></b> <?= e($a['title']) ?></a>
            <small class="muted">tamamlayan <?= e($a['completed_name']) ?></small></span><?= status_badge('action', 'done') ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Sorumlu olduğum kontroller <small class="muted"><?= count($controls) ?></small></h2>
    <?php if (!$controls): ?><p class="muted">Uygulanmayı bekleyen kontrolünüz yok.</p><?php else: ?>
      <ul class="plain">
        <?php foreach ($controls as $c): $late = is_overdue($c['target_date']); ?>
          <li class="link-row"><span><a href="/controls/<?= e($c['code']) ?>"><b class="code">A.<?= e($c['code']) ?></b> <?= e($c['title']) ?></a>
            <small class="<?= $late ? 'penalty' : 'muted' ?>">hedef <?= e(fmt_date($c['target_date'])) ?></small></span><?= status_badge('impl', $c['impl_status']) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Test etmem gereken kontroller <small class="muted"><?= count($tests) ?></small></h2>
    <?php if (!$tests): ?><p class="muted">Size atanmış test planı yok.</p><?php else: ?>
      <ul class="plain">
        <?php foreach ($tests as $t):
          $next = $t['last_tested'] ? date('Y-m-d', strtotime($t['last_tested'] . ' +' . (int) $t['frequency_months'] . ' months')) : null;
          $due = $next === null || $next < date('Y-m-d'); ?>
          <li class="link-row"><span><a href="/controls/<?= e($t['code']) ?>/tests"><b class="code">A.<?= e($t['code']) ?></b> <?= e($t['title']) ?></a>
            <small class="<?= $due ? 'penalty' : 'muted' ?>"><?= $next ? 'sıradaki ' . e(fmt_date($next)) : 'hiç test edilmedi' ?></small></span>
            <span class="badge t-muted"><?= e(ControlTests::FREQUENCIES[(int) $t['frequency_months']] ?? '') ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Dokümanlarım <small class="muted"><?= count($docs) ?></small></h2>
    <?php if (!$docs): ?><p class="muted">Taslakta ya da gözden geçirmesi yaklaşan dokümanınız yok.</p><?php else: ?>
      <ul class="plain">
        <?php foreach ($docs as $d): ?>
          <li class="link-row"><span><a href="/documents/<?= e($d['code']) ?>"><b class="code"><?= e($d['code']) ?></b> <?= e($d['title']) ?></a>
            <?php if ($d['next_review']): ?><small class="<?= is_overdue($d['next_review']) ? 'penalty' : 'muted' ?>">gözden geçirme <?= e(fmt_date($d['next_review'])) ?></small><?php endif; ?></span>
            <?= status_badge('doc', $d['status']) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>
