<?php
use Beyan\Auth;
use Beyan\Documents;
?>
<div class="page-head">
  <div>
    <h1>Doküman kaydı</h1>
    <p class="muted">Politikalar, prosedürler ve planlar (7.5). Her belgenin sürümü, onayı ve bir sonraki gözden geçirme tarihi izlenir.</p>
  </div>
  <?php if (Auth::can('edit')): ?><a class="btn btn-primary" href="/documents/new">Yeni doküman</a><?php endif; ?>
</div>

<form class="filters" method="get" action="/documents">
  <select name="type"><?= options(Documents::TYPES, $f['type'], 'Tüm türler') ?></select>
  <select name="status"><?= options(Documents::STATUSES, $f['status'], 'Tüm durumlar') ?></select>
  <label class="check"><input type="checkbox" name="due" value="1"<?= $f['due'] === '1' ? ' checked' : '' ?>> Gözden geçirmesi gecikmiş</label>
  <button class="btn">Süz</button>
</form>

<?php if (!$rows): ?>
  <section class="card empty"><p class="muted">Doküman yok.</p></section>
<?php else: ?>
<div class="table-wrap">
  <table class="list">
    <thead><tr><th>Kod</th><th>Başlık</th><th>Tür</th><th>Sürüm</th><th>Sınıf</th><th>Sahibi</th><th>Kontroller / maddeler</th><th>Gözden geçirme</th><th>Durum</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $d): ?>
      <tr>
        <td class="code"><a href="/documents/<?= e($d['code']) ?>"><?= e($d['code']) ?></a></td>
        <td><?= e($d['title']) ?></td>
        <td class="small"><?= e(Documents::TYPES[$d['doc_type']]) ?></td>
        <td class="nowrap"><?= e($d['version']) ?></td>
        <td class="small"><?= e(Documents::CLASSES[$d['classification']]) ?></td>
        <td class="nowrap"><?= e($d['owner_name']) ?></td>
        <td class="small clip"><?= e(trim(($d['controls'] ? 'A: ' . $d['controls'] : '') . ($d['clauses'] ? '  M: ' . $d['clauses'] : '')) ?: '—') ?></td>
        <td class="nowrap<?= $d['review_overdue'] ? ' penalty' : '' ?>"><?= e(fmt_date($d['next_review'])) ?></td>
        <td><?= status_badge('doc', $d['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
