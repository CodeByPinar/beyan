<?php
use Beyan\Suppliers;
$prev = $last ? json_decode($last['answers'], true) : [];
?>
<p class="crumbs"><a href="/suppliers">Tedarikçiler</a> / <a href="/suppliers/<?= e($s['code']) ?>"><?= e($s['code']) ?></a></p>
<div class="page-head">
  <div>
    <h1>Güvenlik değerlendirmesi</h1>
    <p class="muted"><?= e($s['name']) ?> · <?= e(Suppliers::CRITICALITY[$s['criticality']]) ?> kritik · <?= e(Suppliers::DATA_ACCESS[$s['data_access']]) ?></p>
  </div>
</div>

<form method="post" action="/suppliers/<?= e($s['code']) ?>/assess" class="stack">
  <?= csrf_field() ?>
  <section class="card">
    <h2>Anket <small class="muted">ağırlıklı puan; "uygulanmaz" yanıtı paydadan düşer</small></h2>
    <table class="list compact">
      <thead><tr><th>Soru</th><th class="num">Ağırlık</th><?php foreach (Suppliers::ANSWERS as $l): ?><th class="center"><?= e($l) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
      <?php foreach (Suppliers::QUESTIONS as $k => [$q, $w]): ?>
        <tr>
          <td><?= e($q) ?></td>
          <td class="num"><?= e((string) $w) ?></td>
          <?php foreach (Suppliers::ANSWERS as $a => $l): ?>
            <td class="center"><input type="radio" name="q[<?= e($k) ?>]" value="<?= e($a) ?>" aria-label="<?= e($l) ?>" required<?= ($prev[$k] ?? '') === $a ? ' checked' : '' ?>></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php if ($last): ?><p class="muted small">Yanıtlar son değerlendirmeden (<?= e(fmt_date($last['assessed_on'])) ?>, <?= (int) $last['score'] ?>/100) önceden dolduruldu.</p><?php endif; ?>
  </section>

  <section class="card">
    <h2>Sonuç</h2>
    <div class="row">
      <label>Tarih <input type="date" name="assessed_on" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required></label>
      <label>Karar <select name="result" required><?= options(Suppliers::RESULTS, null, 'Seçin') ?></select></label>
      <label>Kanıt <select name="evidence_id"><option value="">—</option><?php foreach ($evidence as $ev): ?><option value="<?= (int) $ev['id'] ?>"><?= e($ev['title']) ?></option><?php endforeach; ?></select></label>
    </div>
    <label>Koşullar <small class="muted">(koşullu onayda zorunlu: ne, ne zamana kadar)</small><textarea name="conditions" rows="2"></textarea></label>
    <label>Notlar <textarea name="notes" rows="2"></textarea></label>
    <p class="muted small">Onay en az 70, koşullu onay en az 40 puan ister. Etkin tedarikçiye ret verilirse tedarikçi otomatik askıya alınır. Değerlendirmeler sonradan değiştirilemez.</p>
    <div class="actions"><button class="btn btn-primary">Değerlendirmeyi kaydet</button><a class="btn" href="/suppliers/<?= e($s['code']) ?>">Vazgeç</a></div>
  </section>
</form>
