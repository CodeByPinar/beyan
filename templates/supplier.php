<?php
use Beyan\Auth;
use Beyan\Suppliers;
$canEdit = Auth::can('edit');
$req = array_flip($required);
?>
<p class="crumbs"><a href="/suppliers">Tedarikçiler</a> / <?= e(Suppliers::CATEGORIES[$s['category']]) ?></p>
<div class="page-head">
  <div>
    <h1><span class="code"><?= e($s['code']) ?></span> <?= e($s['name']) ?></h1>
    <p class="muted">İlişki sahibi <?= e($s['owner_name']) ?><?= $s['contact_name'] ? ' · irtibat ' . e($s['contact_name']) : '' ?></p>
  </div>
  <div class="head-badges">
    <?= status_badge('crit', $s['criticality']) ?>
    <?= status_badge('supplier', $s['status']) ?>
    <?php if ($s['review_due']): ?><span class="badge t-crit">Değerlendirme gecikmiş</span><?php endif; ?>
  </div>
</div>

<div class="grid-2 wide-left">
  <div class="stack-gap">
    <section class="card">
      <div class="section-head">
        <h2>Profil</h2>
        <?php if ($canEdit && $s['status'] !== 'terminated'): ?><a href="/suppliers/<?= e($s['code']) ?>/edit">Düzenle</a><?php endif; ?>
      </div>
      <dl class="kv">
        <dt>Hizmet</dt><dd class="pre"><?= e($s['service']) ?></dd>
        <dt>Veri erişimi</dt><dd><?= e(Suppliers::DATA_ACCESS[$s['data_access']]) ?><?= $s['cross_border'] ? ' · <span class="badge t-part">Yurt dışına aktarım</span>' : '' ?></dd>
        <dt>Ülke</dt><dd><?= e($s['country'] ?? '—') ?></dd>
        <dt>Sertifikalar</dt><dd><?= e($s['certifications'] ?? '—') ?></dd>
        <dt>Sözleşme</dt><dd><?= e(fmt_date($s['contract_start'])) ?: '—' ?> → <?= e(fmt_date($s['contract_end'])) ?: 'süresiz' ?></dd>
        <dt>İrtibat</dt><dd><?= e(trim(($s['contact_name'] ?? '') . ' ' . ($s['contact_email'] ? '<' . $s['contact_email'] . '>' : ''))) ?: '—' ?></dd>
        <dt>Değerlendirme</dt><dd><?= (int) $s['review_months'] ?> ayda bir<?= $s['next_review'] ? ' · sonraki ' . e(fmt_date($s['next_review'])) : '' ?></dd>
        <dt>Notlar</dt><dd class="pre"><?= e($s['notes'] ?? '—') ?></dd>
        <?php if ($s['status'] === 'terminated'): ?>
          <dt>Sonlandırma</dt><dd><?= e(fmt_date($s['terminated_on'])) ?></dd>
          <dt>Veri iadesi / imhası</dt><dd class="pre"><?= e($s['exit_note']) ?></dd>
        <?php endif; ?>
      </dl>
    </section>

    <section class="card">
      <h2>Sözleşme maddeleri <small class="muted">5.20</small></h2>
      <table class="list compact">
        <thead><tr><th>Madde</th><th>Profil gereği</th><th>Sözleşmede</th></tr></thead>
        <tbody>
        <?php foreach (Suppliers::CLAUSES as $k => $l): $has = (int) $s[$k] === 1; $need = isset($req[$k]); ?>
          <tr<?= $need && !$has ? ' class="row-crit"' : '' ?>>
            <td><?= e($l) ?></td>
            <td><?= $need ? '<span class="badge t-low">Gerekli</span>' : '<span class="muted small">—</span>' ?></td>
            <td><?= $has ? '<span class="badge t-ok">Var</span>' : ($need ? '<span class="badge t-crit">Eksik</span>' : '<span class="muted small">yok</span>') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <section class="card">
      <div class="section-head">
        <h2>Değerlendirmeler <small class="muted">5.22</small></h2>
        <?php if ($canEdit && $s['status'] !== 'terminated'): ?><a href="/suppliers/<?= e($s['code']) ?>/assess">Yeni değerlendirme</a><?php endif; ?>
      </div>
      <?php if ($assessments): ?>
        <table class="list compact">
          <thead><tr><th>Tarih</th><th class="num">Puan</th><th>Sonuç</th><th>Değerlendiren</th><th>Koşullar / not</th></tr></thead>
          <tbody>
          <?php foreach ($assessments as $a): ?>
            <tr>
              <td class="nowrap"><?= e(fmt_date($a['assessed_on'])) ?></td>
              <td class="num"><?= (int) $a['score'] ?></td>
              <td><?= status_badge('assess', $a['result']) ?></td>
              <td class="nowrap small"><?= e($a['assessor_name']) ?></td>
              <td class="small pre"><?= e(trim(($a['conditions'] ?? '') . "\n" . ($a['notes'] ?? ''))) ?><?= $a['evidence_title'] ? '<div class="muted">Kanıt: ' . e($a['evidence_title']) . '</div>' : '' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?><p class="muted">Henüz değerlendirme yapılmadı. Aday tedarikçi değerlendirilmeden etkinleştirilemez.</p><?php endif; ?>
    </section>
  </div>

  <div class="stack-gap">
    <?php if ($missing && $s['status'] !== 'terminated'): ?>
      <section class="card card-warn">
        <h2>Eksik sözleşme maddeleri</h2>
        <ul class="plain"><?php foreach ($missing as $m): ?><li><?= icon('alert', 'i-sm') ?> <?= e(Suppliers::CLAUSES[$m]) ?></li><?php endforeach; ?></ul>
      </section>
    <?php endif; ?>

    <?php if ($canEdit && $s['status'] !== 'terminated'): ?>
      <section class="card">
        <h2>Durum</h2>
        <div class="btn-row">
          <?php if ($s['status'] !== 'active'): ?>
            <form method="post" action="/suppliers/<?= e($s['code']) ?>/status"><?= csrf_field() ?><input type="hidden" name="status" value="active"><button class="btn btn-primary">Etkinleştir</button></form>
          <?php endif; ?>
          <?php if ($s['status'] === 'active'): ?>
            <form method="post" action="/suppliers/<?= e($s['code']) ?>/status"><?= csrf_field() ?><input type="hidden" name="status" value="suspended"><button class="btn">Askıya al</button></form>
          <?php endif; ?>
        </div>
        <details class="disclose">
          <summary>İlişkiyi sonlandır (5.22 / 5.23)</summary>
          <form method="post" action="/suppliers/<?= e($s['code']) ?>/status" class="stack">
            <?= csrf_field() ?>
            <input type="hidden" name="status" value="terminated">
            <label>Tarih <input type="date" name="date" value="<?= e(date('Y-m-d')) ?>" required></label>
            <label>Veri iadesi / imhası ve erişimlerin kapatılması <textarea name="note" rows="3" required></textarea></label>
            <div><button class="btn btn-danger">Sonlandır</button></div>
          </form>
        </details>
      </section>
    <?php endif; ?>

    <section class="card">
      <h2>Bağlantılar</h2>
      <h3 class="small muted">Varlıklar</h3>
      <?php if ($assets): ?><ul class="plain"><?php foreach ($assets as $a): ?><li><a class="code" href="/inventory/<?= e($a['code']) ?>"><?= e($a['code']) ?></a> <?= e($a['name']) ?> <?= status_badge('class', $a['classification']) ?></li><?php endforeach; ?></ul>
      <?php else: ?><p class="muted small">Bağlı varlık yok.</p><?php endif; ?>
      <h3 class="small muted">Olaylar</h3>
      <?php if ($incidents): ?><ul class="plain"><?php foreach ($incidents as $i): ?><li><a class="code" href="/incidents/<?= e($i['code']) ?>"><?= e($i['code']) ?></a> <?= e($i['title']) ?> <?= status_badge('sev', $i['severity']) ?></li><?php endforeach; ?></ul>
      <?php else: ?><p class="muted small">Kayıtlı olay yok.</p><?php endif; ?>
      <h3 class="small muted">Aksiyonlar</h3>
      <?php if ($actions): ?><ul class="plain"><?php foreach ($actions as $a): ?><li><a class="code" href="/actions/<?= e($a['code']) ?>"><?= e($a['code']) ?></a> <?= e($a['title']) ?> <?= status_badge('action', $a['status']) ?></li><?php endforeach; ?></ul>
      <?php else: ?><p class="muted small">Bağlı aksiyon yok.</p><?php endif; ?>
      <?php if ($canEdit && $s['status'] !== 'terminated'): ?><p><a href="/actions/new?source=supplier&amp;supplier_id=<?= (int) $s['id'] ?>&amp;title=<?= e(rawurlencode($s['name'] . ': ')) ?>">Aksiyon aç</a></p><?php endif; ?>
    </section>
  </div>
</div>
