<?php
use Beyan\Clauses;
$by = [];
foreach ($rows as $r) { $by[(int) $r['section']][] = $r; }
$done = count(array_filter($rows, static fn ($r) => $r['status'] === 'implemented'));
$part = count(array_filter($rows, static fn ($r) => $r['status'] === 'partial'));
?>
<div class="page-head">
  <div>
    <h1>BGYS maddeleri (4–10)</h1>
    <p class="muted">Standardın 4–10. maddeleri: kapsam, politika, roller, risk süreci, iç denetim, yönetim gözden geçirmesi gibi. Ek A kontrollerinden farklı olarak bunların hepsi zorunludur.</p>
  </div>
  <div class="version-pill"><b><?= $done ?></b> karşılandı · <b><?= $part ?></b> kısmen · <b><?= count($rows) - $done - $part ?></b> başlanmadı</div>
</div>

<?php foreach ($by as $sec => $items): ?>
<section class="card">
  <h2><?= $sec ?>. <?= e(Clauses::SECTIONS[$sec]) ?></h2>
  <table class="list">
    <thead><tr><th>Madde</th><th>Şart</th><th>Sorumlu</th><th class="num">Kanıt</th><th class="num">Doküman</th><th class="num">Açık bulgu</th><th>Durum</th></tr></thead>
    <tbody>
    <?php foreach ($items as $r): ?>
      <tr>
        <td class="code"><a href="/clauses/<?= e($r['code']) ?>"><?= e($r['code']) ?></a></td>
        <td><a href="/clauses/<?= e($r['code']) ?>"><?= e($r['title']) ?></a></td>
        <td class="nowrap"><?= e($r['owner_name'] ?? '—') ?></td>
        <td class="num"><?= (int) $r['evidence_n'] ?: '<span class="muted">0</span>' ?></td>
        <td class="num"><?= (int) $r['documents_n'] ?: '<span class="muted">0</span>' ?></td>
        <td class="num"><?= (int) $r['findings_n'] ? '<span class="badge t-crit">' . (int) $r['findings_n'] . '</span>' : '' ?></td>
        <td><?= status_badge('impl', $r['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endforeach; ?>
