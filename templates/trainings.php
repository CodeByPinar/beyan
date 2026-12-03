<?php
use Beyan\Auth;
use Beyan\Training;
?>
<div class="page-head">
  <div><h1>Eğitimler</h1><p class="muted">Zorunlu eğitimler matrise girer; geçerlilik süresi dolan eğitim yenilenmelidir.</p></div>
  <div class="actions"><?php if (Auth::can('edit')): ?><a class="btn btn-primary" href="/trainings/new">Yeni eğitim</a><?php endif; ?></div>
</div>
<?= Beyan\View::partial('_training_tabs', ['on' => 'trainings']) ?>
<?php if (!$rows): ?>
  <section class="card empty"><p class="muted">Tanımlı eğitim yok.</p></section>
<?php else: ?>
<div class="table-wrap">
  <table class="list">
    <thead><tr><th>Kod</th><th>Eğitim</th><th>Konu</th><th>Hedef kitle</th><th>Geçerlilik</th><th>Geçme puanı</th><th class="num">Uyum</th><th>Durum</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $t): [$ok, $n] = $by[$t['id']] ?? [0, 0]; ?>
      <tr>
        <td class="code"><a href="/trainings/<?= e($t['code']) ?>"><?= e($t['code']) ?></a></td>
        <td><?= e($t['title']) ?><?= (int) $t['mandatory'] ? ' <span class="badge t-low">Zorunlu</span>' : '' ?><div class="muted small"><?= e($t['owner_name']) ?></div></td>
        <td class="small"><?= e(Training::TOPICS[$t['topic']]) ?></td>
        <td class="small"><?= $t['audience'] === 'all' ? 'Tüm personel' : e($t['audience_value']) ?></td>
        <td class="small"><?= $t['validity_months'] ? (int) $t['validity_months'] . ' ay' : 'Süresiz' ?></td>
        <td class="small"><?= $t['pass_score'] ? (int) $t['pass_score'] : '—' ?></td>
        <td class="num"><?= $n ? '%' . (int) round($ok * 100 / $n) . ' <span class="muted small">' . $ok . '/' . $n . '</span>' : '<span class="muted">—</span>' ?></td>
        <td><?= $t['status'] === 'active' ? '<span class="badge t-ok">Etkin</span>' : '<span class="badge t-muted">Kaldırıldı</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
