<?php
$fmt = static function (string $field, mixed $v): string {
    if ($v === null || $v === '') { return '—'; }
    return match ($field) {
        'applicable'  => applicability_label((int) $v),
        'impl_status' => IMPL_STATUSES[$v] ?? (string) $v,
        'target_date' => fmt_date((string) $v),
        'reason_risk', 'reason_legal', 'reason_contract', 'reason_business' => (int) $v ? 'Evet' : 'Hayır',
        default => (string) $v,
    };
};
?>
<div class="page-head"><div><h1>Sürüm karşılaştırma</h1></div></div>

<?php if (count($versions) < 2): ?>
  <section class="card empty"><p>Karşılaştırma için en az iki sürüm gerekir.</p></section>
<?php else: ?>
<form class="filters" method="get" action="/soa/diff">
  <label>Eski <select name="a"><?php foreach ($versions as $v): ?><option value="<?= (int) $v['version_no'] ?>"<?= $a && $a['id'] === $v['id'] ? ' selected' : '' ?>>v<?= (int) $v['version_no'] ?> · <?= e(VERSION_STATUSES[$v['status']]) ?></option><?php endforeach; ?></select></label>
  <label>Yeni <select name="b"><?php foreach ($versions as $v): ?><option value="<?= (int) $v['version_no'] ?>"<?= $b && $b['id'] === $v['id'] ? ' selected' : '' ?>>v<?= (int) $v['version_no'] ?> · <?= e(VERSION_STATUSES[$v['status']]) ?></option><?php endforeach; ?></select></label>
  <button class="btn">Karşılaştır</button>
</form>

<section class="card">
  <h2>v<?= (int) $a['version_no'] ?> → v<?= (int) $b['version_no'] ?> <span class="muted">· <?= count($changes) ?> değişiklik</span></h2>
  <?php if (!$changes): ?><p class="muted">İki sürüm arasında fark yok.</p><?php else: ?>
  <table class="list diff">
    <thead><tr><th>Kontrol</th><th>Alan</th><th>Eski</th><th>Yeni</th></tr></thead>
    <tbody>
    <?php $last = null; foreach ($changes as $ch): ?>
      <tr<?= $last !== $ch['code'] ? ' class="group-start"' : '' ?>>
        <td><?php if ($last !== $ch['code']): ?><a href="/controls/<?= e($ch['code']) ?>"><b><?= e($ch['code']) ?></b> <?= e($ch['title']) ?></a><?php endif; $last = $ch['code']; ?></td>
        <td class="muted nowrap"><?= e($ch['label']) ?></td>
        <td class="old"><?= e($fmt($ch['field'], $ch['old'])) ?></td>
        <td class="new"><?= e($fmt($ch['field'], $ch['new'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
<?php endif; ?>
