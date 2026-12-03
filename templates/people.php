<?php
use Beyan\Auth;
$qs = static fn (array $over): string => '/people?' . http_build_query(array_filter(array_merge($f, $over), static fn ($v) => $v !== '' && $v !== null));
?>
<div class="page-head">
  <div><h1>Personel</h1><p class="muted">Eğitim ve politika onaylarının kapsamı. Kullanıcı hesabıyla e-posta üzerinden eşleşir.</p></div>
  <div class="actions"><?php if (Auth::can('edit')): ?><a class="btn" href="/people/import">CSV içe aktar</a><a class="btn btn-primary" href="/people/new">Yeni personel</a><?php endif; ?></div>
</div>
<?= Beyan\View::partial('_training_tabs', ['on' => 'people']) ?>
<form class="filters" method="get" action="/people">
  <select name="status"><?= options(['active' => 'Etkin', 'all' => 'Ayrılanlar dahil'], $f['status']) ?></select>
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Sicil, ad, e-posta">
  <select name="dept"><?= options(array_combine($depts, $depts) ?: [], $f['dept'], 'Tüm departmanlar') ?></select>
  <button class="btn">Süz</button>
</form>
<p class="count muted"><?= count($rows) ?> kişi</p>
<?php if ($rows): ?>
<div class="table-wrap">
  <table class="list">
    <thead><tr><th>Sicil</th><th>Ad</th><th>Departman</th><th>Unvan</th><th>E-posta</th><th>Hesap</th><th>Durum</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $p): ?>
      <tr>
        <td class="code"><?= e($p['sicil']) ?></td>
        <td><a href="/people/<?= (int) $p['id'] ?>"><?= e($p['name']) ?></a></td>
        <td class="small"><?= e($p['department']) ?></td>
        <td class="small"><?= e($p['job_title'] ?? '') ?></td>
        <td class="small"><?= e($p['email'] ?? '') ?></td>
        <td class="small"><?= $p['user_name'] ? '<span class="badge t-ok">Bağlı</span>' : '<span class="muted">—</span>' ?></td>
        <td><?= $p['status'] === 'active' ? '<span class="badge t-ok">Etkin</span>' : '<span class="badge t-muted">Ayrıldı ' . e(fmt_date($p['end_date'])) . '</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else: ?><section class="card empty"><p class="muted">Kayıt yok.</p></section><?php endif; ?>
