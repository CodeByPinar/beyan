<?php
use Beyan\Auth;
$pending = array_filter($rows, static fn ($r) => $r['acked_at'] === null);
?>
<p class="crumbs"><a href="/acks">Politika onayları</a></p>
<div class="page-head">
  <div><h1><span class="code"><?= e($d['code']) ?></span> <?= e($d['title']) ?></h1><p class="muted">Sürüm <?= e($d['version']) ?> · <?= count($rows) - count($pending) ?>/<?= count($rows) ?> onay</p></div>
  <div class="actions"><a class="btn" href="/documents/<?= e($d['code']) ?>">Belgeyi aç</a></div>
</div>
<form method="post" action="/acks/<?= e($d['code']) ?>/record">
  <?= csrf_field() ?>
  <div class="table-wrap">
    <table class="list">
      <thead><tr><?php if (Auth::can('edit')): ?><th></th><?php endif; ?><th>Personel</th><th>Departman</th><th>Onay</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <?php if (Auth::can('edit')): ?><td><?php if (!$r['acked_at']): ?><input type="checkbox" name="personnel_ids[]" value="<?= (int) $r['id'] ?>" aria-label="<?= e($r['name']) ?>"><?php endif; ?></td><?php endif; ?>
          <td><a href="/people/<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a> <span class="muted small"><?= e($r['sicil']) ?></span></td>
          <td class="small"><?= e($r['department']) ?></td>
          <td><?= $r['acked_at'] ? '<span class="badge t-ok">' . e(fmt_date($r['acked_at'])) . '</span> <span class="muted small">' . ($r['method'] === 'self' ? 'kendisi' : 'imzalı form') . '</span>' : '<span class="badge t-part">Bekliyor</span>' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if (Auth::can('edit') && $pending): ?><p><button class="btn">Seçilenleri imzalı formla onaylandı olarak kaydet</button></p><?php endif; ?>
</form>
