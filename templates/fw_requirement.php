<?php
use Beyan\Auth;
use Beyan\Frameworks;
[$l, $tone] = Frameworks::STATES[$r['state']];
$clauseSel = array_flip(array_map(static fn ($c) => (int) $c['id'], $r['clauses']));
?>
<p class="crumbs"><a href="/compliance">Mevzuat eşleme</a> / <a href="/compliance/<?= e($fw['code']) ?>"><?= e($fw['code']) ?></a> / <?= e($r['grp']) ?></p>
<div class="page-head">
  <div><h1><span class="code"><?= e($r['ref']) ?></span> <?= e($r['title']) ?></h1><p class="muted"><?= e($fw['name']) ?></p></div>
  <div class="head-badges"><span class="badge t-<?= $tone ?>"><?= e($l) ?></span><?= $r['state'] !== 'na' ? ' <span class="badge t-muted">%' . (int) $r['pct'] . '</span>' : '' ?></div>
</div>

<div class="grid-2 wide-left">
  <section class="card">
    <h2>Dayanaklar</h2>
    <?php if ($r['conflicts']): ?>
      <p class="flash-inline t-crit">Çelişki: <?= e(implode(', ', $r['conflicts'])) ?> SoA'da "uygulanamaz" olarak hariç tutulmuş, ancak bu gereksinim ona dayanıyor. SoA gerekçesini ya da eşlemeyi gözden geçirin.</p>
    <?php endif; ?>
    <table class="list compact">
      <thead><tr><th>Ek A kontrolü</th><th>SoA</th><th>Uygulama</th></tr></thead>
      <tbody>
      <?php foreach ($r['controls'] as $c): ?>
        <tr><td><a href="/controls/<?= e($c['code']) ?>"><b><?= e($c['code']) ?></b> <?= e($c['title']) ?></a></td>
          <td><?= applicability_label($c['applicable'] === null ? null : (int) $c['applicable']) ?></td><td><?= status_badge('impl', $c['impl_status']) ?></td></tr>
      <?php endforeach; ?>
      <?php foreach ($r['clauses'] as $c): ?>
        <tr><td><a href="/clauses/<?= e($c['code']) ?>"><b>Madde <?= e($c['code']) ?></b> <?= e($c['title']) ?></a></td><td>—</td><td><?= status_badge('impl', $c['status']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$r['controls'] && !$r['clauses']): ?><tr><td colspan="3" class="muted">Eşleme yok.</td></tr><?php endif; ?>
      </tbody>
    </table>
    <?php if ($r['note']): ?><h3 class="small muted">Not</h3><p class="pre"><?= e($r['note']) ?></p><?php endif; ?>
    <?php if ((int) $r['applicable'] === 0): ?><h3 class="small muted">Kapsam dışı gerekçesi</h3><p class="pre"><?= e($r['na_reason']) ?></p><?php endif; ?>
  </section>

  <?php if (Auth::can('edit')): ?>
  <section class="card">
    <h2>Düzenle</h2>
    <form method="post" action="/compliance/<?= e($fw['code']) ?>/<?= (int) $r['id'] ?>" class="stack">
      <?= csrf_field() ?>
      <label>Kapsam <select name="applicable"><?= options(['1' => 'Uygulanabilir', '0' => 'Kapsam dışı'], (string) $r['applicable']) ?></select></label>
      <label>Kapsam dışı gerekçesi <textarea name="na_reason" rows="2"><?= e($r['na_reason']) ?></textarea></label>
      <label>Not / uygulama açıklaması <textarea name="note" rows="3"><?= e($r['note']) ?></textarea></label>
      <details class="disclose" open><summary>Ek A kontrolleri</summary><?= control_checks('control_ids', array_map(static fn ($c) => (int) $c['id'], $r['controls'])) ?></details>
      <details class="disclose"><summary>ISO 27001 maddeleri</summary>
        <div class="checks"><?php foreach (Beyan\Clauses::options() as $c): ?><label><input type="checkbox" name="clause_ids[]" value="<?= (int) $c['id'] ?>"<?= isset($clauseSel[(int) $c['id']]) ? ' checked' : '' ?>> <span><b><?= e($c['code']) ?></b> <?= e($c['title']) ?></span></label><?php endforeach; ?></div>
      </details>
      <div><button class="btn btn-primary">Kaydet</button></div>
    </form>
  </section>
  <?php endif; ?>
</div>
