<?php use Beyan\Frameworks; ?>
<article class="doc">
  <header class="doc-head">
    <div>
      <p class="doc-org"><?= e(setting('org_name')) ?></p>
      <h1>Uyum Raporu</h1>
      <p class="doc-sub"><?= e($fw['name']) ?> · <?= e($fw['issuer']) ?> <?= e($fw['version_label']) ?> · <?= e(date('d.m.Y')) ?></p>
    </div>
    <table class="doc-meta">
      <tr><th>Kapsama</th><td>%<?= (int) $sum['pct'] ?></td></tr>
      <?php foreach (Frameworks::STATES as $k => [$l]): ?><tr><th><?= e($l) ?></th><td><?= (int) $sum[$k] ?></td></tr><?php endforeach; ?>
      <tr><th>SoA ile çelişki</th><td><?= (int) $sum['conflicts'] ?></td></tr>
    </table>
  </header>
  <table class="soa">
    <thead><tr><th>Ref</th><th>Gereksinim</th><th>Ek A / madde</th><th>Durum</th><th>Not / gerekçe</th></tr></thead>
    <tbody>
    <?php $g = null; foreach ($reqs as $r): ?>
      <?php if ($r['grp'] !== $g): $g = $r['grp']; ?><tr class="theme-row"><th colspan="5"><?= e($g) ?></th></tr><?php endif; ?>
      <tr<?= (int) $r['applicable'] ? '' : ' class="excluded"' ?>>
        <td class="code"><?= e($r['ref']) ?></td><td><?= e($r['title']) ?></td>
        <td><?= e(implode(', ', array_merge(array_map(static fn ($c) => $c['code'], $r['controls']), array_map(static fn ($c) => 'M.' . $c['code'], $r['clauses'])))) ?></td>
        <td><?= e(Frameworks::STATES[$r['state']][0]) ?><?= in_array($r['state'], ['met', 'partial', 'gap'], true) ? ' %' . (int) $r['pct'] : '' ?><?= $r['conflicts'] ? ' — çelişki: ' . e(implode(', ', $r['conflicts'])) : '' ?></td>
        <td class="just"><?= e((int) $r['applicable'] ? ($r['note'] ?? '') : 'Kapsam dışı: ' . $r['na_reason']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p class="small">Kapsama, çalışma SoA'sındaki kontrol uygulama durumundan ve madde durumlarından hesaplanmıştır (uygulandı = 1, kısmen = 0,5). Gereksinim başlıkları özet niteliğindedir; resmi metin esastır.</p>
</article>
