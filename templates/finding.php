<?php
use Beyan\Actions;
use Beyan\Audits;
use Beyan\Auth;
$isNc = in_array($f['type'], ['major_nc', 'minor_nc'], true);
$verified = count(array_filter($actions, static fn ($x) => $x['status'] === 'verified'));
$pending = count(array_filter($actions, static fn ($x) => in_array($x['status'], ['open', 'in_progress', 'done'], true)));
$canClose = $f['status'] === 'open' && (!$isNc || ($verified > 0 && $pending === 0));
?>
<p class="crumbs"><a href="/audits">İç denetimler</a> / <a href="/audits/<?= e($f['audit_code']) ?>"><?= e($f['audit_code']) ?></a></p>
<div class="page-head">
  <div>
    <h1><span class="code"><?= e($f['code']) ?></span> <?= e($f['title']) ?></h1>
    <p class="muted"><?= e($f['audit_title']) ?> · yazan <?= e($f['created_name']) ?>, <?= e(fmt_date($f['created_at'], true)) ?></p>
  </div>
  <div class="head-badges">
    <?= status_badge('finding', $f['type']) ?>
    <span class="badge <?= $f['status'] === 'open' ? 't-part' : 't-ok' ?>"><?= $f['status'] === 'open' ? 'Açık' : 'Kapalı' ?></span>
  </div>
</div>

<div class="grid-2 wide-left">
  <section class="card">
    <h2>Bulgu</h2>
    <dl class="kv">
      <?php if ($f['control_code']): ?><dt>Kontrol</dt><dd><a href="/controls/<?= e($f['control_code']) ?>">A.<?= e($f['control_code']) ?> <?= e($f['control_title']) ?></a></dd><?php endif; ?>
      <?php if ($f['clause_code']): ?><dt>Madde</dt><dd><a href="/clauses/<?= e($f['clause_code']) ?>"><?= e($f['clause_code']) ?> <?= e($f['clause_title']) ?></a></dd><?php endif; ?>
      <dt>Açıklama</dt><dd class="pre"><?= e($f['description']) ?></dd>
      <?php if ($f['closed_at']): ?><dt>Kapatan</dt><dd><?= e($f['closed_name']) ?> · <?= e(fmt_date($f['closed_at'], true)) ?></dd><?php endif; ?>
    </dl>
  </section>

  <section class="card">
    <h2>Kapanış</h2>
    <?php if ($f['status'] === 'closed'): ?>
      <p class="ok-note">Bulgu kapatıldı; artık değiştirilemez.</p>
    <?php else: ?>
      <?php if ($isNc): ?>
        <p class="small">Uygunsuzluk kapanışı için (10.2): en az bir <b>doğrulanmış</b> düzeltici aksiyon ve bekleyen aksiyon olmaması gerekir.
          Şu an: <?= $verified ?> doğrulanmış, <?= $pending ?> bekleyen.</p>
      <?php else: ?>
        <p class="small muted">Gözlem ve iyileştirme fırsatları aksiyon olmadan da kapatılabilir.</p>
      <?php endif; ?>
      <?php if (Auth::can('approve')): ?>
        <form method="post" action="/findings/<?= e($f['code']) ?>/close"><?= csrf_field() ?>
          <button class="btn btn-primary"<?= $canClose ? '' : ' disabled' ?> data-confirm="Bulgu kapatılsın mı? Kapanan bulgu değiştirilemez.">Bulguyu kapat</button>
        </form>
      <?php else: ?>
        <p class="muted small">Kapatma yetkisi onaylayıcıdadır.</p>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>

<section class="card">
  <div class="section-head">
    <h2>Düzeltici aksiyonlar</h2>
    <?php if (Auth::can('edit') && $f['status'] === 'open'): ?>
      <a class="btn" href="/actions/new?<?= e(http_build_query(['source' => 'audit', 'finding_id' => $f['id'], 'control_id' => $f['control_id'], 'clause_id' => $f['clause_id'], 'title' => $f['code'] . ': ' . $f['title']])) ?>">Aksiyon aç</a>
    <?php endif; ?>
  </div>
  <?php if (!$actions): ?><p class="muted">Bu bulgu için aksiyon yok.</p><?php else: ?>
    <table class="list">
      <thead><tr><th>Kod</th><th>Başlık</th><th>Sorumlu</th><th>Termin</th><th>Durum</th></tr></thead>
      <tbody>
      <?php foreach ($actions as $x): ?>
        <tr>
          <td class="code"><a href="/actions/<?= e($x['code']) ?>"><?= e($x['code']) ?></a></td>
          <td><?= e($x['title']) ?></td>
          <td><?= e($x['owner_name']) ?></td>
          <td class="nowrap"><?= e(fmt_date($x['due_date'])) ?></td>
          <td><?= status_badge('action', $x['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>
