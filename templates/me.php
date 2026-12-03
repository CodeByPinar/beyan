<?php
use Beyan\Actions;
use Beyan\Auth;
use Beyan\ControlTests;
use Beyan\Documents;
use Beyan\Incidents;
$me = Auth::user();
$total = count($risks) + count($incidents) + count($suppliers) + count($acks) + count($controls) + count($actions) + count($verify) + count($tests) + count($docs)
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

<?php if ($acks): ?>
<section class="card card-accent">
  <h2>Okuyup onaylamanız gereken belgeler <small class="muted"><?= count($acks) ?></small></h2>
  <ul class="plain">
    <?php foreach ($acks as $d): ?>
      <li class="link-row">
        <span><a href="/documents/<?= e($d['code']) ?>"><b class="code"><?= e($d['code']) ?></b> <?= e($d['title']) ?></a> <small class="muted">sürüm <?= e($d['version']) ?></small></span>
        <form method="post" action="/me/ack/<?= e($d['code']) ?>" class="inline-form">
          <?= csrf_field() ?>
          <label class="check small"><input type="checkbox" name="confirm" value="1" required> Okudum, anladım, uyacağım</label>
          <button class="btn">Onayla</button>
        </form>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<div class="grid-2">
  <?php if ($risks): ?>
  <section class="card">
    <h2>Sahibi olduğum riskler <small class="muted"><?= count($risks) ?></small></h2>
    <ul class="plain">
      <?php foreach ($risks as $r): ?>
        <li class="link-row"><span><a href="/risks/<?= e($r['code']) ?>"><b class="code"><?= e($r['code']) ?></b> <?= e($r['title']) ?></a>
          <small class="muted"><?= $r['status'] === 'treating' ? 'kalan riski kabulünüz bekleniyor' : ($r['status'] === 'open' ? 'işleme kararı bekliyor' : 'gözden geçirme ' . e(fmt_date($r['next_review']))) ?></small></span>
          <?= risk_score((int) ($r['residual_score'] ?? $r['inherent_score'])) ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <?php if ($incidents): ?>
  <section class="card">
    <h2>Yürüttüğüm olaylar <small class="muted"><?= count($incidents) ?></small></h2>
    <ul class="plain">
      <?php foreach ($incidents as $i): $left = Incidents::hoursLeft($i); ?>
        <li class="link-row"><span><a href="/incidents/<?= e($i['code']) ?>"><b class="code"><?= e($i['code']) ?></b> <?= e($i['title']) ?></a>
          <?php if ($left !== null): ?><small class="<?= $left < 24 ? 'penalty' : 'muted' ?>">KVKK: <?= $left < 0 ? e(number_format(-$left, 0)) . ' sa gecikti' : e(number_format($left, 0)) . ' sa kaldı' ?></small><?php endif; ?></span>
          <?= status_badge('incident', $i['status']) ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <?php if ($suppliers): ?>
  <section class="card">
    <h2>Değerlendirmesi gelen tedarikçiler <small class="muted"><?= count($suppliers) ?></small></h2>
    <ul class="plain">
      <?php foreach ($suppliers as $s): ?>
        <li class="link-row"><span><a href="/suppliers/<?= e($s['code']) ?>"><b class="code"><?= e($s['code']) ?></b> <?= e($s['name']) ?></a>
          <small class="<?= $s['next_review'] === null || is_overdue($s['next_review']) ? 'penalty' : 'muted' ?>"><?= $s['status'] === 'candidate' ? 'aday: değerlendirme bekliyor' : ($s['next_review'] ? 'değerlendirme ' . e(fmt_date($s['next_review'])) : 'hiç değerlendirilmedi') ?></small></span>
          <?= status_badge('supplier', $s['status']) ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
</div>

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
