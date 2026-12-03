<?php
use Beyan\Actions;
use Beyan\Auth;
$me = Auth::user();
$isOwner = (int) $a['owner_user_id'] === (int) $me['id'];
$canWork = $isOwner || Auth::can('edit');
$canVerify = (Auth::can('approve') || Auth::can('edit')) && (int) ($a['completed_by'] ?? 0) !== (int) $me['id'];
$overdue = in_array($a['status'], ['open', 'in_progress'], true) && is_overdue($a['due_date']);
?>
<p class="crumbs"><a href="/actions">Aksiyonlar</a> / <?= e(Actions::SOURCES[$a['source']]) ?></p>
<div class="page-head">
  <div>
    <h1><span class="code"><?= e($a['code']) ?></span> <?= e($a['title']) ?></h1>
    <p class="muted">Açan <?= e($a['created_name']) ?> · <?= e(fmt_date($a['created_at'], true)) ?></p>
  </div>
  <div class="head-badges">
    <?= status_badge('prio', $a['priority']) ?>
    <?= status_badge('action', $a['status']) ?>
    <?php if ($overdue): ?><span class="badge t-crit">Gecikmiş</span><?php endif; ?>
  </div>
</div>

<div class="grid-2 wide-left">
  <section class="card">
    <div class="section-head">
      <h2>Ayrıntılar</h2>
      <?php if (Auth::can('edit') && in_array($a['status'], ['open', 'in_progress'], true)): ?><a href="/actions/<?= e($a['code']) ?>/edit">Düzenle</a><?php endif; ?>
    </div>
    <dl class="kv">
      <dt>Sorumlu</dt><dd><?= e($a['owner_name']) ?></dd>
      <dt>Termin</dt><dd><?= e(fmt_date($a['due_date'])) ?></dd>
      <dt>Kaynak</dt><dd><?= e(Actions::SOURCES[$a['source']]) ?></dd>
      <?php if ($a['control_code']): ?><dt>Kontrol</dt><dd><a href="/controls/<?= e($a['control_code']) ?>">A.<?= e($a['control_code']) ?> <?= e($a['control_title']) ?></a></dd><?php endif; ?>
      <?php if ($a['clause_code']): ?><dt>Madde</dt><dd><a href="/clauses/<?= e($a['clause_code']) ?>"><?= e($a['clause_code']) ?> <?= e($a['clause_title']) ?></a></dd><?php endif; ?>
      <?php if ($a['finding_code']): ?><dt>Denetim bulgusu</dt><dd><a href="/findings/<?= e($a['finding_code']) ?>"><?= e($a['finding_code']) ?> <?= e($a['finding_title']) ?></a></dd><?php endif; ?>
      <?php if ($a['review_code']): ?><dt>Gözden geçirme</dt><dd><a href="/reviews/<?= e($a['review_code']) ?>"><?= e($a['review_code']) ?></a></dd><?php endif; ?>
      <?php if ($a['test_date'] && $a['control_code']): ?><dt>Kontrol testi</dt><dd><a href="/controls/<?= e($a['control_code']) ?>/tests"><?= e(fmt_date($a['test_date'])) ?> tarihli test</a></dd><?php endif; ?>
      <?php if ($a['risk_code']): ?><dt>Risk</dt><dd><?= str_starts_with($a['risk_code'], 'RSK-') ? '<a href="/risks/' . e($a['risk_code']) . '"><span class="code">' . e($a['risk_code']) . '</span> ' . e($a['risk_title'] ?? '') . '</a>' : '<span class="code">' . e($a['risk_code']) . '</span>' ?></dd><?php endif; ?>
      <?php if ($a['incident_code']): ?><dt>Olay</dt><dd><a href="/incidents/<?= e($a['incident_code']) ?>"><span class="code"><?= e($a['incident_code']) ?></span> <?= e($a['incident_title']) ?></a></dd><?php endif; ?>
      <?php if ($a['supplier_code']): ?><dt>Tedarikçi</dt><dd><a href="/suppliers/<?= e($a['supplier_code']) ?>"><span class="code"><?= e($a['supplier_code']) ?></span> <?= e($a['supplier_name']) ?></a></dd><?php endif; ?>
      <dt>Açıklama</dt><dd class="pre"><?= e($a['description'] ?? '—') ?></dd>
      <dt>Kök neden</dt><dd class="pre"><?= e($a['root_cause'] ?? '—') ?></dd>
    </dl>
  </section>

  <div class="stack-gap">
    <section class="card">
      <h2>Yaşam döngüsü</h2>
      <ol class="timeline">
        <li><b>Açıldı</b><span class="muted small"><?= e($a['created_name']) ?> · <?= e(fmt_date($a['created_at'], true)) ?></span></li>
        <?php if ($a['completed_at']): ?>
          <li><b>Tamamlandı</b><span class="muted small"><?= e($a['completed_name']) ?> · <?= e(fmt_date($a['completed_at'], true)) ?></span>
            <p class="pre small"><?= e($a['completion_note']) ?></p></li>
        <?php elseif ($a['completion_note']): ?>
          <li><b><?= $a['status'] === 'cancelled' ? 'İptal gerekçesi' : 'Notlar' ?></b><p class="pre small"><?= e($a['completion_note']) ?></p></li>
        <?php endif; ?>
        <?php if ($a['verified_at']): ?>
          <li><b>Etkinlik doğrulandı</b><span class="muted small"><?= e($a['verified_name']) ?> · <?= e(fmt_date($a['verified_at'], true)) ?></span>
            <p class="pre small"><?= e($a['verification_note']) ?></p></li>
        <?php endif; ?>
      </ol>
    </section>

    <?php if ($a['status'] === 'open' && $canWork): ?>
      <section class="card">
        <form method="post" action="/actions/<?= e($a['code']) ?>/start"><?= csrf_field() ?><button class="btn btn-primary">Çalışmaya başla</button></form>
      </section>
    <?php endif; ?>

    <?php if (in_array($a['status'], ['open', 'in_progress'], true) && $canWork): ?>
      <section class="card">
        <h2>Tamamla</h2>
        <form method="post" action="/actions/<?= e($a['code']) ?>/complete" class="stack">
          <?= csrf_field() ?>
          <label>Ne yapıldı? <textarea name="note" rows="3" required></textarea></label>
          <div><button class="btn btn-primary">Tamamlandı olarak işaretle</button></div>
        </form>
        <p class="muted small">Tamamlanan aksiyon, sizden farklı birinin etkinlik doğrulamasıyla kapanır.</p>
      </section>
    <?php endif; ?>

    <?php if ($a['status'] === 'done'): ?>
      <section class="card">
        <h2>Etkinlik doğrulaması</h2>
        <?php if ($canVerify): ?>
          <form method="post" action="/actions/<?= e($a['code']) ?>/verify" class="stack">
            <?= csrf_field() ?>
            <label>Nasıl doğrulandı? <textarea name="note" rows="3" required placeholder="Örn. 20 kullanıcı hesabından örneklem alındı, hepsinde MFA etkin."></textarea></label>
            <div><button class="btn btn-primary">Etkin — kapat</button></div>
          </form>
          <form method="post" action="/actions/<?= e($a['code']) ?>/reopen" class="inline-form">
            <?= csrf_field() ?>
            <input name="note" placeholder="Yeniden açma gerekçesi" required>
            <button class="btn">Etkin değil — yeniden aç</button>
          </form>
        <?php else: ?>
          <p class="muted">Doğrulama, aksiyonu tamamlayandan farklı bir onaylayıcı ya da düzenleyici tarafından yapılmalı.</p>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <?php if (Auth::can('edit') && in_array($a['status'], ['open', 'in_progress'], true)): ?>
      <details class="card">
        <summary>Aksiyonu iptal et</summary>
        <form method="post" action="/actions/<?= e($a['code']) ?>/cancel" class="inline-form">
          <?= csrf_field() ?>
          <input name="note" placeholder="İptal gerekçesi" required>
          <button class="btn-link danger" data-confirm="Aksiyon iptal edilsin mi? Bu geri alınamaz.">İptal et</button>
        </form>
      </details>
    <?php endif; ?>
  </div>
</div>
