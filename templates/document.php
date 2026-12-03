<?php
use Beyan\Auth;
use Beyan\Documents;
$me = Auth::user();
$isOwner = (int) $d['owner_user_id'] === (int) $me['id'];
?>
<p class="crumbs"><a href="/documents">Dokümanlar</a> / <?= e(Documents::TYPES[$d['doc_type']]) ?></p>
<div class="page-head">
  <div>
    <h1><span class="code"><?= e($d['code']) ?></span> <?= e($d['title']) ?></h1>
    <p class="muted">Sürüm <?= e($d['version']) ?> · <?= e(Documents::CLASSES[$d['classification']]) ?> · sahibi <?= e($d['owner_name']) ?></p>
  </div>
  <div class="actions">
    <?= status_badge('doc', $d['status']) ?>
    <?php if (Auth::can('edit') && $d['status'] !== 'retired'): ?><a class="btn" href="/documents/<?= e($d['code']) ?>/edit">Düzenle</a><?php endif; ?>
  </div>
</div>

<?php if ($d['status'] === 'active' && is_overdue($d['next_review'])): ?>
  <div class="flash flash-error">Gözden geçirme tarihi geçti (<?= e(fmt_date($d['next_review'])) ?>). Değişiklik gerekmiyorsa “Gözden geçirildi” ile tarihi ileri alın.</div>
<?php endif; ?>

<div class="grid-2 wide-left">
  <section class="card">
    <h2>Doküman</h2>
    <dl class="kv">
      <dt>Tür</dt><dd><?= e(Documents::TYPES[$d['doc_type']]) ?></dd>
      <dt>Sürüm</dt><dd><?= e($d['version']) ?></dd>
      <dt>Onaylayan</dt><dd><?= e($d['approver_name'] ?? '—') ?><?= $d['approved_on'] ? ' · ' . e(fmt_date($d['approved_on'])) : '' ?></dd>
      <dt>Gözden geçirme</dt><dd><?= (int) $d['review_months'] ?> ayda bir · sıradaki <?= e(fmt_date($d['next_review'])) ?></dd>
      <dt>Okundu onayı</dt><dd><?= (int) ($d['requires_ack'] ?? 0)
          ? '<a href="/acks/' . e($d['code']) . '">Personelden isteniyor — onay durumunu gör →</a>'
          : '<span class="muted">İstenmiyor</span>' ?></dd>
      <dt>Dosya</dt><dd><?= $d['evidence_id'] && $d['evidence_title'] ? '<a href="/evidence/' . (int) $d['evidence_id'] . '/download">' . e($d['evidence_title']) . '</a>' : '—' ?></dd>
      <dt>Özet</dt><dd class="pre"><?= e($d['summary'] ?? '—') ?></dd>
      <dt>Ek A</dt><dd class="codes"><?php foreach ($controls as $c): ?><a href="/controls/<?= e($c['code']) ?>" title="<?= e($c['title']) ?>">A.<?= e($c['code']) ?></a> <?php endforeach; ?><?= $controls ? '' : '—' ?></dd>
      <dt>Maddeler</dt><dd class="codes"><?php foreach ($clauses as $c): ?><a href="/clauses/<?= e($c['code']) ?>" title="<?= e($c['title']) ?>"><?= e($c['code']) ?></a> <?php endforeach; ?><?= $clauses ? '' : '—' ?></dd>
    </dl>
  </section>

  <div class="stack-gap">
    <?php if ($d['status'] === 'draft'): ?>
      <section class="card">
        <h2>Onay</h2>
        <?php if (!Auth::can('approve')): ?>
          <p class="muted">Onay yetkisi onaylayıcıdadır.</p>
        <?php elseif ($isOwner): ?>
          <p class="muted">Görevler ayrılığı: doküman sahibi kendi dokümanını onaylayamaz.</p>
        <?php else: ?>
          <form method="post" action="/documents/<?= e($d['code']) ?>/approve"><?= csrf_field() ?>
            <button class="btn btn-primary" data-confirm="Sürüm <?= e($d['version']) ?> onaylanıp yürürlüğe girsin mi?">Onayla, yürürlüğe al</button></form>
        <?php endif; ?>
      </section>
    <?php elseif ($d['status'] === 'active' && Auth::can('edit')): ?>
      <section class="card">
        <h2>Periyodik gözden geçirme</h2>
        <form method="post" action="/documents/<?= e($d['code']) ?>/reviewed"><?= csrf_field() ?><button class="btn">Gözden geçirildi, değişiklik yok</button></form>
        <p class="muted small">İçerik değişecekse “Düzenle”den sürüm numarasını artırın; doküman yeniden onaya düşer.</p>
        <form method="post" action="/documents/<?= e($d['code']) ?>/retire" class="inline-form"><?= csrf_field() ?>
          <button class="btn-link danger" data-confirm="Doküman yürürlükten kaldırılsın mı?">Yürürlükten kaldır</button></form>
      </section>
    <?php endif; ?>

    <section class="card">
      <h2>Geçmiş</h2>
      <?php if (!$history): ?><p class="muted">Kayıt yok.</p><?php else: ?>
        <ol class="timeline">
          <?php foreach ($history as $h): ?>
            <li><b><?= e($h['action']) ?></b><span class="muted small"><?= e($h['user_name'] ?? 'sistem') ?> · <?= e(fmt_date($h['created_at'], true)) ?></span></li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </section>
  </div>
</div>
