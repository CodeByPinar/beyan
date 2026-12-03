<?php
use Beyan\Auth;
use Beyan\Training;
?>
<p class="crumbs"><a href="/people">Personel</a> / <?= e($p['department']) ?></p>
<div class="page-head">
  <div>
    <h1><?= e($p['name']) ?> <span class="muted code"><?= e($p['sicil']) ?></span></h1>
    <p class="muted"><?= e(implode(' · ', array_filter([$p['job_title'], $p['email'], $p['start_date'] ? 'başlangıç ' . fmt_date($p['start_date']) : null]))) ?></p>
  </div>
  <div class="head-badges"><?= $p['status'] === 'active' ? '<span class="badge t-ok">Etkin</span>' : '<span class="badge t-muted">Ayrıldı ' . e(fmt_date($p['end_date'])) . '</span>' ?>
    <?= $p['user_id'] ? '<span class="badge t-low">Kullanıcı hesabı bağlı</span>' : '' ?></div>
</div>

<div class="grid-2 wide-left">
  <div class="stack-gap">
    <section class="card">
      <h2>Zorunlu eğitimler</h2>
      <?php if ($cells): ?>
        <table class="list compact">
          <thead><tr><th>Eğitim</th><th>Durum</th><th>Son</th><th>Bitiş</th></tr></thead>
          <tbody>
          <?php foreach ($trains as $t): if (!isset($cells[$t['id']])) { continue; } $c = $cells[$t['id']]; [$l, $tone] = Training::CELL[$c['state']]; ?>
            <tr><td><a href="/trainings/<?= e($t['code']) ?>"><?= e($t['code']) ?></a> <?= e($t['title']) ?></td><td><span class="badge t-<?= $tone ?>"><?= e($l) ?></span></td>
              <td class="small"><?= e(fmt_date($c['date'])) ?: '—' ?></td><td class="small"><?= e(fmt_date($c['expires'])) ?: '—' ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?><p class="muted">Kapsamında zorunlu eğitim yok.</p><?php endif; ?>
    </section>
    <section class="card">
      <h2>Eğitim geçmişi</h2>
      <?php if ($records): ?>
        <table class="list compact"><thead><tr><th>Tarih</th><th>Eğitim</th><th class="num">Puan</th><th>Sonuç</th></tr></thead><tbody>
        <?php foreach ($records as $r): ?><tr><td class="nowrap"><?= e(fmt_date($r['completed_on'])) ?></td><td><?= e($r['training_code'] . ' ' . $r['training_title']) ?></td>
          <td class="num"><?= $r['score'] !== null ? (int) $r['score'] : '—' ?></td><td><?= (int) $r['passed'] ? '<span class="badge t-ok">Geçti</span>' : '<span class="badge t-crit">Kaldı</span>' ?></td></tr><?php endforeach; ?>
        </tbody></table>
      <?php else: ?><p class="muted">Kayıt yok.</p><?php endif; ?>
    </section>
  </div>
  <div class="stack-gap">
    <section class="card">
      <h2>Politika onayları</h2>
      <?php if ($pending): ?><p class="small"><b>Bekleyen:</b></p><ul class="plain"><?php foreach ($pending as $d): ?><li><?= icon('alert', 'i-sm') ?> <a href="/acks/<?= e($d['code']) ?>"><?= e($d['code']) ?></a> <?= e($d['title']) ?> v<?= e($d['version']) ?></li><?php endforeach; ?></ul><?php endif; ?>
      <?php if ($acks): ?><ul class="plain"><?php foreach ($acks as $a): ?><li><?= icon('check', 'i-sm') ?> <?= e($a['code']) ?> v<?= e($a['doc_version']) ?> <span class="muted small"><?= e(fmt_date($a['acked_at'])) ?> · <?= $a['method'] === 'self' ? 'kendisi' : 'imzalı form' ?></span></li><?php endforeach; ?></ul>
      <?php elseif (!$pending): ?><p class="muted small">Onay kaydı yok.</p><?php endif; ?>
    </section>
    <?php if (Auth::can('edit') && $p['status'] === 'active'): ?>
      <section class="card">
        <a class="btn" href="/people/<?= (int) $p['id'] ?>/edit">Düzenle</a>
        <details class="disclose">
          <summary>Ayrılış kaydet</summary>
          <form method="post" action="/people/<?= (int) $p['id'] ?>/leave" class="stack">
            <?= csrf_field() ?>
            <label>Ayrılış tarihi <input type="date" name="end_date" value="<?= e(date('Y-m-d')) ?>" required></label>
            <p class="muted small">Ayrılan kişi matristen düşer; kayıtları korunur.</p>
            <div><button class="btn btn-danger">Kaydet</button></div>
          </form>
        </details>
      </section>
    <?php endif; ?>
  </div>
</div>
