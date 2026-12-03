<?php
use Beyan\Auth;
use Beyan\Training;
$pre = array_flip($pre);
$byDept = [];
foreach ($people as $pe) {
    $byDept[$pe['department']][] = $pe;
}
$gap = array_filter($status, static fn ($s) => !in_array($s['cell']['state'], ['valid'], true));
?>
<p class="crumbs"><a href="/trainings">Eğitimler</a> / <?= e(Training::TOPICS[$t['topic']]) ?></p>
<div class="page-head">
  <div>
    <h1><span class="code"><?= e($t['code']) ?></span> <?= e($t['title']) ?></h1>
    <p class="muted">Sorumlu <?= e($t['owner_name']) ?> · <?= $t['audience'] === 'all' ? 'tüm personel' : e($t['audience_value']) ?> · <?= $t['validity_months'] ? (int) $t['validity_months'] . ' ay geçerli' : 'süresiz' ?><?= $t['pass_score'] ? ' · geçme puanı ' . (int) $t['pass_score'] : '' ?></p>
  </div>
  <div class="head-badges">
    <?= (int) $t['mandatory'] ? '<span class="badge t-low">Zorunlu</span>' : '<span class="badge t-muted">İsteğe bağlı</span>' ?>
    <?= $t['status'] === 'active' ? '<span class="badge t-ok">Etkin</span>' : '<span class="badge t-muted">Kaldırıldı</span>' ?>
  </div>
</div>

<div class="grid-2 wide-left">
  <div class="stack-gap">
    <?php if ($t['status'] === 'active' && Auth::can('edit')): ?>
    <section class="card">
      <h2>Tamamlama kaydet</h2>
      <form method="post" action="/trainings/<?= e($t['code']) ?>/record" class="stack">
        <?= csrf_field() ?>
        <div class="row">
          <label>Tarih <input type="date" name="completed_on" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required></label>
          <label>Yöntem <select name="method"><?= options(Training::METHODS, 'online') ?></select></label>
          <label>Kanıt (katılım listesi vb.) <select name="evidence_id"><option value="">—</option><?php foreach ($evidence as $ev): ?><option value="<?= (int) $ev['id'] ?>"><?= e($ev['title']) ?></option><?php endforeach; ?></select></label>
        </div>
        <div class="checks checks-tall">
          <?php foreach ($byDept as $d => $list): ?>
            <p class="label checks-head"><?= e($d) ?></p>
            <?php foreach ($list as $pe): ?>
              <label><input type="checkbox" name="personnel_ids[]" value="<?= (int) $pe['id'] ?>"<?= isset($pre[(int) $pe['id']]) ? ' checked' : '' ?>>
                <span><?= e($pe['name']) ?> <span class="muted small"><?= e($pe['sicil']) ?></span></span>
                <?php if ($t['pass_score']): ?><input class="score-in" type="number" min="0" max="100" name="score[<?= (int) $pe['id'] ?>]" placeholder="puan" aria-label="<?= e($pe['name']) ?> puanı"><?php endif; ?></label>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </div>
        <?php if ($t['pass_score']): ?><p class="muted small">Puan zorunlu; geçti/kaldı veritabanında eşik puana göre belirlenir.</p><?php endif; ?>
        <div><button class="btn btn-primary">Kaydet</button></div>
      </form>
    </section>
    <?php endif; ?>

    <section class="card">
      <h2>Kayıtlar</h2>
      <?php if ($records): ?>
        <table class="list compact">
          <thead><tr><th>Tarih</th><th>Personel</th><th>Departman</th><th>Yöntem</th><th class="num">Puan</th><th>Sonuç</th><th>Bitiş</th></tr></thead>
          <tbody>
          <?php foreach ($records as $r): ?>
            <tr><td class="nowrap"><?= e(fmt_date($r['completed_on'])) ?></td><td><a href="/people/<?= (int) $r['personnel_id'] ?>"><?= e($r['person_name']) ?></a></td>
              <td class="small"><?= e($r['department']) ?></td><td class="small"><?= e(Training::METHODS[$r['method']] ?? $r['method']) ?></td>
              <td class="num"><?= $r['score'] !== null ? (int) $r['score'] : '—' ?></td>
              <td><?= (int) $r['passed'] ? '<span class="badge t-ok">Geçti</span>' : '<span class="badge t-crit">Kaldı</span>' ?></td>
              <td class="nowrap small"><?= e(fmt_date($r['expires_on'])) ?: '—' ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?><p class="muted">Kayıt yok.</p><?php endif; ?>
    </section>
  </div>

  <div class="stack-gap">
    <section class="card">
      <h2>Eksik / yenilenecek <small class="muted"><?= count($gap) ?></small></h2>
      <?php if ($gap): ?>
        <ul class="plain">
          <?php foreach ($gap as $s): [$l, $tone] = Training::CELL[$s['cell']['state']]; ?>
            <li><a href="/people/<?= (int) $s['id'] ?>"><?= e($s['name']) ?></a> <span class="muted small"><?= e($s['department']) ?></span> <span class="badge t-<?= $tone ?>"><?= e($l) ?></span></li>
          <?php endforeach; ?>
        </ul>
        <?php if (Auth::can('edit') && $t['status'] === 'active'): ?>
          <p><a href="/trainings/<?= e($t['code']) ?>?<?= e(http_build_query(['p' => array_map(static fn ($s) => (int) $s['id'], array_values($gap))])) ?>">Hepsini kayıt formunda seç</a></p>
        <?php endif; ?>
      <?php elseif ((int) $t['mandatory']): ?><p class="ok-text">Kapsamdaki herkes geçerli.</p>
      <?php else: ?><p class="muted small">İsteğe bağlı eğitim matrise girmez.</p><?php endif; ?>
    </section>
    <section class="card">
      <h2>Açıklama</h2><p class="pre"><?= e($t['description'] ?? '—') ?></p>
      <?php if (Auth::can('edit') && $t['status'] === 'active'): ?>
        <div class="btn-row">
          <a class="btn" href="/trainings/<?= e($t['code']) ?>/edit">Düzenle</a>
          <form method="post" action="/trainings/<?= e($t['code']) ?>/retire"><?= csrf_field() ?><button class="btn btn-ghost">Kullanımdan kaldır</button></form>
        </div>
      <?php endif; ?>
    </section>
  </div>
</div>
