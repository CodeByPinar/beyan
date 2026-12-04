<?php
use Beyan\Actions;
use Beyan\Auth;
$qs = static fn (array $over): string => '/actions?' . http_build_query(array_filter(array_merge($f, $over), static fn ($v) => $v !== '' && $v !== null));
$tabs = ['active' => 'Aktif', 'open' => 'Açık', 'in_progress' => 'Devam ediyor', 'done' => 'Doğrulama bekliyor', 'verified' => 'Doğrulandı', 'cancelled' => 'İptal', '' => 'Tümü'];
?>
<div class="page-head">
  <div>
    <h1>Aksiyonlar</h1>
    <p class="muted">Bulunan sorunları düzeltmek ve iyileştirmek için yapılacak işler (ISO 27001 10.1–10.2). İş, işe yaradığı doğrulanınca kapanır.</p>
  </div>
  <div class="actions">
    <a class="btn" href="/actions.csv?status=<?= e($f['status']) ?>">CSV indir</a>
    <?php if (Auth::can('edit')): ?><a class="btn btn-primary" href="/actions/new">Yeni aksiyon</a><?php endif; ?>
  </div>
</div>

<section class="kpis">
  <a class="kpi" href="/actions?status=active"><span class="kpi-label">Açık</span><span class="kpi-value"><?= (int) ($counts['open_n'] ?? 0) ?></span></a>
  <a class="kpi <?= (int) ($counts['overdue_n'] ?? 0) ? 'kpi-crit' : '' ?>" href="/actions?status=active&amp;overdue=1"><span class="kpi-label">Gecikmiş</span><span class="kpi-value"><?= (int) ($counts['overdue_n'] ?? 0) ?></span></a>
  <a class="kpi <?= (int) ($counts['to_verify_n'] ?? 0) ? 'kpi-warn' : '' ?>" href="/actions?status=done"><span class="kpi-label">Doğrulama bekleyen</span><span class="kpi-value"><?= (int) ($counts['to_verify_n'] ?? 0) ?></span></a>
  <a class="kpi" href="/actions?status=verified"><span class="kpi-label">Doğrulanmış</span><span class="kpi-value"><?= (int) ($counts['verified_n'] ?? 0) ?></span></a>
</section>

<nav class="tabs">
  <?php foreach ($tabs as $k => $l): ?>
    <a href="<?= e($qs(['status' => $k === '' ? 'all' : $k, 'overdue' => ''])) ?>"<?= ($f['status'] === $k || ($k === '' && $f['status'] === 'all')) ? ' class="on"' : '' ?>><?= e($l) ?></a>
  <?php endforeach; ?>
</nav>

<form class="filters" method="get" action="/actions">
  <input type="hidden" name="status" value="<?= e($f['status']) ?>">
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Kod ya da başlık">
  <select name="source"><?= options(Actions::SOURCES, $f['source'], 'Tüm kaynaklar') ?></select>
  <select name="owner"><?= user_options(id_or_null($f['owner']), true, 'Tüm sorumlular') ?></select>
  <label class="check"><input type="checkbox" name="overdue" value="1"<?= $f['overdue'] === '1' ? ' checked' : '' ?>> Yalnızca gecikmiş</label>
  <button class="btn">Süz</button>
</form>

<p class="count muted"><?= count($rows) ?> aksiyon</p>
<?php if (!$rows): ?>
  <section class="card empty"><p class="muted">Bu süzgece uyan aksiyon yok.</p></section>
<?php else: ?>
<div class="table-wrap">
  <table class="list">
    <thead><tr><th>Kod</th><th>Başlık</th><th>Kaynak</th><th>Bağlam</th><th>Öncelik</th><th>Sorumlu</th><th>Termin</th><th>Durum</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $a): ?>
      <tr>
        <td class="code"><a href="/actions/<?= e($a['code']) ?>"><?= e($a['code']) ?></a></td>
        <td><?= e($a['title']) ?></td>
        <td class="small"><?= e(Actions::SOURCES[$a['source']]) ?></td>
        <td class="codes small">
          <?php if ($a['control_code']): ?><a href="/controls/<?= e($a['control_code']) ?>">A.<?= e($a['control_code']) ?></a><?php endif; ?>
          <?php if ($a['clause_code']): ?><a href="/clauses/<?= e($a['clause_code']) ?>">M.<?= e($a['clause_code']) ?></a><?php endif; ?>
          <?php if ($a['finding_code']): ?><a href="/findings/<?= e($a['finding_code']) ?>"><?= e($a['finding_code']) ?></a><?php endif; ?>
          <?php if ($a['risk_code']): ?><?= str_starts_with($a['risk_code'], 'RSK-') ? '<a href="/risks/' . e($a['risk_code']) . '">' . e($a['risk_code']) . '</a>' : '<span class="code">' . e($a['risk_code']) . '</span>' ?><?php endif; ?>
          <?php if ($a['incident_code']): ?><a href="/incidents/<?= e($a['incident_code']) ?>"><?= e($a['incident_code']) ?></a><?php endif; ?>
          <?php if ($a['supplier_code']): ?><a href="/suppliers/<?= e($a['supplier_code']) ?>"><?= e($a['supplier_code']) ?></a><?php endif; ?>
        </td>
        <td><?= status_badge('prio', $a['priority']) ?></td>
        <td class="nowrap"><?= e($a['owner_name']) ?></td>
        <td class="nowrap<?= $a['overdue'] ? ' penalty' : '' ?>"><?= e(fmt_date($a['due_date'])) ?><?= $a['overdue'] ? ' · gecikmiş' : '' ?></td>
        <td><?= status_badge('action', $a['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
