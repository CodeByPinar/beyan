<?php
use Beyan\Auth;
use Beyan\ControlTests;
$me = Auth::user();
$canRecord = Auth::can('edit') || ($plan && (int) ($plan['tester_user_id'] ?? 0) === (int) $me['id']);
?>
<p class="crumbs"><a href="/tests">Kontrol testleri</a> / <a href="/controls/<?= e($c['code']) ?>">A.<?= e($c['code']) ?></a></p>
<div class="page-head">
  <div>
    <h1><span class="code">A.<?= e($c['code']) ?></span> <?= e($c['title']) ?></h1>
    <p class="muted">Etkinlik testleri · <?= e(THEMES[$c['theme']]) ?></p>
  </div>
  <?php if ($history): ?><?= status_badge('result', $history[0]['result']) ?><?php endif; ?>
</div>

<div class="grid-2">
  <section class="card">
    <h2>Test planı</h2>
    <?php if (Auth::can('edit')): ?>
      <form method="post" action="/controls/<?= e($c['code']) ?>/test-plan" class="stack">
        <?= csrf_field() ?>
        <div class="row">
          <label>Sıklık <select name="frequency_months" required><?= options(ControlTests::FREQUENCIES, $plan ? (string) $plan['frequency_months'] : '12', 'Seçin') ?></select></label>
          <label>Test eden <select name="tester_user_id"><?= user_options(id_or_null($plan['tester_user_id'] ?? null)) ?></select></label>
        </div>
        <label>Yöntem <small class="muted">(ne, nasıl, hangi örneklemle test edilir)</small>
          <textarea name="method" rows="4" required placeholder="Örn. Ayrılan personel listesinden 10 kişi seçilir; AD hesaplarının ayrılış gününde kapatıldığı doğrulanır."><?= e($plan['method'] ?? '') ?></textarea></label>
        <div><button class="btn"><?= $plan ? 'Planı güncelle' : 'Plan oluştur' ?></button></div>
      </form>
    <?php elseif ($plan): ?>
      <dl class="kv">
        <dt>Sıklık</dt><dd><?= e(ControlTests::FREQUENCIES[(int) $plan['frequency_months']] ?? '') ?></dd>
        <dt>Test eden</dt><dd><?= e($plan['tester_name'] ?? '—') ?></dd>
        <dt>Yöntem</dt><dd class="pre"><?= e($plan['method']) ?></dd>
      </dl>
    <?php else: ?>
      <p class="muted">Test planı tanımlanmamış.</p>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Test sonucu kaydet</h2>
    <?php if (!$plan): ?>
      <p class="muted">Önce bir test planı tanımlanmalı.</p>
    <?php elseif (!$canRecord): ?>
      <p class="muted">Test kaydını atanmış test eden ya da düzenleyici girer.</p>
    <?php else: ?>
      <form method="post" action="/controls/<?= e($c['code']) ?>/tests" class="stack">
        <?= csrf_field() ?>
        <div class="row">
          <label>Test tarihi <input type="date" name="tested_on" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required></label>
          <label>Sonuç <select name="result" required><?= options(ControlTests::RESULTS, null, 'Seçin') ?></select></label>
        </div>
        <label>Örneklem <input name="sample" maxlength="500" placeholder="Örn. 10/42 ayrılan personel, Ocak–Haziran"></label>
        <label>Bulgular <textarea name="notes" rows="4" required></textarea></label>
        <?php if ($evidence): ?>
          <label>Kanıt <select name="evidence_id"><option value="">—</option>
            <?php foreach ($evidence as $ev): ?><option value="<?= (int) $ev['id'] ?>"><?= e($ev['title']) ?></option><?php endforeach; ?>
          </select></label>
        <?php endif; ?>
        <div><button class="btn btn-primary" data-confirm="Test kayıtları sonradan değiştirilemez. Kaydedilsin mi?">Kaydet</button></div>
        <p class="muted small">“Kısmen” ya da “etkin değil” sonucu otomatik olarak bir düzeltici aksiyon açar.</p>
      </form>
    <?php endif; ?>
  </section>
</div>

<section class="card">
  <h2>Test geçmişi</h2>
  <?php if (!$history): ?><p class="muted">Bu kontrol hiç test edilmedi.</p><?php else: ?>
  <table class="list">
    <thead><tr><th>Tarih</th><th>Sonuç</th><th>Test eden</th><th>Örneklem</th><th>Bulgular</th><th>Kanıt</th><th>Aksiyon</th></tr></thead>
    <tbody>
    <?php foreach ($history as $t): ?>
      <tr>
        <td class="nowrap"><?= e(fmt_date($t['tested_on'])) ?></td>
        <td><?= status_badge('result', $t['result']) ?></td>
        <td class="nowrap"><?= e($t['tester_name']) ?></td>
        <td class="small"><?= e($t['sample'] ?? '—') ?></td>
        <td class="pre small"><?= e($t['notes']) ?></td>
        <td class="small"><?= $t['evidence_id'] ? '<a href="/evidence/' . (int) $t['evidence_id'] . '/download">' . e($t['evidence_title'] ?? 'kanıt') . '</a>' : '—' ?></td>
        <td class="code small"><?= $t['action_code'] ? '<a href="/actions/' . e($t['action_code']) . '">' . e($t['action_code']) . '</a>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
