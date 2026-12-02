<div class="page-head">
  <div>
    <h1>Kontroller</h1>
    <p class="muted">ISO/IEC 27001:2022 Ek A · 93 kontrol<?= $version ? ' · v' . (int) $version['version_no'] . ' (' . e(VERSION_STATUSES[$version['status']]) . ')' : '' ?></p>
  </div>
</div>

<?php if (!$version): ?>
  <section class="card empty"><p>Önce <a href="/soa">bir SoA taslağı açın</a>.</p></section>
<?php else: ?>
<form class="filters" method="get" action="/controls">
  <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Kod, başlık ya da gerekçe ara">
  <select name="theme"><option value="">Tüm temalar</option>
    <?php foreach (THEMES as $k => $l): ?><option value="<?= $k ?>"<?= $filters['theme'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
  </select>
  <select name="app"><option value="">Uygulanabilirlik</option>
    <option value="1"<?= $filters['app'] === '1' ? ' selected' : '' ?>>Uygulanabilir</option>
    <option value="0"<?= $filters['app'] === '0' ? ' selected' : '' ?>>Hariç</option>
    <option value="none"<?= $filters['app'] === 'none' ? ' selected' : '' ?>>Karar yok</option>
  </select>
  <select name="status"><option value="">Uygulama durumu</option>
    <?php foreach (IMPL_STATUSES as $k => $l): ?><option value="<?= $k ?>"<?= $filters['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
  </select>
  <select name="owner"><option value="">Tüm sorumlular</option>
    <option value="none"<?= $filters['owner'] === 'none' ? ' selected' : '' ?>>Sorumlusu yok</option>
    <?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"<?= $filters['owner'] === (string) $u['id'] ? ' selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?>
  </select>
  <button class="btn">Filtrele</button>
  <?php if (array_filter($filters)): ?><a class="btn-link" href="/controls">Temizle</a><?php endif; ?>
</form>

<p class="muted count"><?= count($rows) ?> kontrol</p>
<div class="table-wrap">
<table class="list">
  <thead><tr>
    <th>Kod</th><th>Kontrol</th><th>Tema</th><th>Karar</th><th>Durum</th><th>Sorumlu</th><th>Hedef</th>
    <th class="num" title="Bağlı açık risk">Risk</th><th class="num" title="Bağlı kanıt">Kanıt</th>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $app = $r['applicable'] === null ? null : (int) $r['applicable']; ?>
    <tr>
      <td class="code"><a href="/controls/<?= e($r['code']) ?>"><?= e($r['code']) ?></a></td>
      <td><a href="/controls/<?= e($r['code']) ?>"><?= e($r['title']) ?></a></td>
      <td class="muted"><?= e(THEMES[$r['theme']]) ?></td>
      <td><span class="badge app-<?= $app === null ? 'none' : $app ?>"><?= e(applicability_label($app)) ?></span></td>
      <td><?= $r['impl_status'] ? '<span class="badge impl-' . e($r['impl_status']) . '">' . e(IMPL_STATUSES[$r['impl_status']]) . '</span>' : '<span class="muted">—</span>' ?></td>
      <td><?= $r['owner_name'] ? e($r['owner_name']) : '<span class="muted">—</span>' ?></td>
      <td class="nowrap"><?= e(fmt_date($r['target_date'])) ?></td>
      <td class="num"><?= (int) $r['risk_count'] ?: '<span class="muted">0</span>' ?></td>
      <td class="num"><?= (int) $r['evidence_count'] ?: '<span class="muted">0</span>' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
