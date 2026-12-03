<?php
use Beyan\Assets;
use Beyan\Auth;
use Beyan\Incidents;
use Beyan\Risks;
$me = Auth::user();
$canWork = Auth::can('edit') || (int) $a['owner_user_id'] === (int) $me['id'];
?>
<p class="crumbs"><a href="/inventory">Varlık envanteri</a> / <?= e(Assets::TYPES[$a['asset_type']]) ?></p>
<div class="page-head">
  <div>
    <h1><span class="code"><?= e($a['code']) ?></span> <?= e($a['name']) ?></h1>
    <p class="muted">Sahip <?= e($a['owner_name']) ?><?= $a['custodian'] ? ' · sorumlu birim ' . e($a['custodian']) : '' ?></p>
  </div>
  <div class="head-badges">
    <?= status_badge('class', $a['classification']) ?>
    <?= status_badge('crit3', (string) $a['criticality']) ?>
    <?= status_badge('asset', $a['status']) ?>
  </div>
</div>

<div class="grid-2 wide-left">
  <div class="stack-gap">
    <section class="card">
      <div class="section-head">
        <h2>Ayrıntılar</h2>
        <?php if (Auth::can('edit') && $a['status'] === 'active'): ?><a href="/inventory/<?= e($a['code']) ?>/edit">Düzenle</a><?php endif; ?>
      </div>
      <dl class="kv">
        <dt>Tür</dt><dd><?= e(Assets::TYPES[$a['asset_type']]) ?></dd>
        <dt>Sınıflandırma</dt><dd><?= e(Assets::CLASSES[$a['classification']]) ?></dd>
        <dt>Gizlilik</dt><dd><?= (int) $a['conf'] ?> · <?= e(Assets::CIA[(int) $a['conf']]) ?></dd>
        <dt>Bütünlük</dt><dd><?= (int) $a['integ'] ?> · <?= e(Assets::CIA[(int) $a['integ']]) ?></dd>
        <dt>Erişilebilirlik</dt><dd><?= (int) $a['avail'] ?> · <?= e(Assets::CIA[(int) $a['avail']]) ?></dd>
        <dt>Kişisel veri</dt><dd><?= $a['personal_data'] ? ($a['special_category'] ? 'Evet — özel nitelikli (KVKK m.6)' : 'Evet') : 'Hayır' ?></dd>
        <dt>Konum</dt><dd><?= e($a['location'] ?? '—') ?></dd>
        <dt>Tedarikçi</dt><dd><?= $a['supplier_code'] ? '<a href="/suppliers/' . e($a['supplier_code']) . '">' . e($a['supplier_code'] . ' ' . $a['supplier_name']) . '</a>' : '—' ?></dd>
        <dt>Sonraki gözden geçirme</dt><dd class="<?= $a['status'] === 'active' && is_overdue($a['next_review']) ? 'penalty' : '' ?>"><?= e(fmt_date($a['next_review'])) ?></dd>
        <dt>Açıklama</dt><dd class="pre"><?= e($a['description'] ?? '—') ?></dd>
        <?php if ($a['status'] === 'retired'): ?>
          <dt>Emekliye ayrıldı</dt><dd><?= e(fmt_date($a['retired_on'])) ?></dd>
          <dt>İmha / iade</dt><dd class="pre"><?= e($a['disposal_note']) ?></dd>
        <?php endif; ?>
      </dl>
    </section>

    <section class="card">
      <div class="section-head">
        <h2>Riskler</h2>
        <?php if (Auth::can('edit') && $a['status'] === 'active'): ?><a href="/risks/new?asset=<?= (int) $a['id'] ?>">Risk ekle</a><?php endif; ?>
      </div>
      <?php if ($risks): ?>
        <table class="list compact">
          <thead><tr><th>Kod</th><th>Risk</th><th class="num">Doğal</th><th class="num">Kalan</th><th>Durum</th></tr></thead>
          <tbody>
          <?php foreach ($risks as $r): ?>
            <tr><td class="code"><a href="/risks/<?= e($r['code']) ?>"><?= e($r['code']) ?></a></td><td><?= e($r['title']) ?></td>
              <td class="num"><?= risk_score((int) $r['inherent_score']) ?></td>
              <td class="num"><?= $r['residual_score'] !== null ? risk_score((int) $r['residual_score']) : '—' ?></td>
              <td><?= status_badge('risk', $r['status']) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?><p class="muted">Bu varlık için risk değerlendirmesi yok.</p><?php endif; ?>
    </section>

    <section class="card">
      <h2>Olaylar</h2>
      <?php if ($incidents): ?>
        <ul class="plain">
          <?php foreach ($incidents as $i): ?>
            <li><a class="code" href="/incidents/<?= e($i['code']) ?>"><?= e($i['code']) ?></a> <?= e($i['title']) ?> <?= status_badge('sev', $i['severity']) ?> <?= status_badge('incident', $i['status']) ?> <span class="muted small"><?= e(fmt_date($i['detected_at'])) ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?><p class="muted">Kayıtlı olay yok.</p><?php endif; ?>
    </section>
  </div>

  <div class="stack-gap">
    <?php if ($a['status'] === 'active' && $canWork): ?>
      <section class="card">
        <h2>Gözden geçirme</h2>
        <p class="muted small">Sahip, sınıflandırma ve G/B/E değerleri hâlâ doğru mu? Onaylayınca sonraki tarih 12 ay ileri alınır.</p>
        <form method="post" action="/inventory/<?= e($a['code']) ?>/review"><?= csrf_field() ?><button class="btn">Gözden geçirdim</button></form>
      </section>
      <section class="card">
        <details class="disclose">
          <summary>Emekliye ayır (7.14)</summary>
          <form method="post" action="/inventory/<?= e($a['code']) ?>/retire" class="stack">
            <?= csrf_field() ?>
            <label>Tarih <input type="date" name="retired_on" value="<?= e(date('Y-m-d')) ?>" required></label>
            <label>İmha / iade yöntemi <textarea name="note" rows="3" required placeholder="Örn. disk kriptografik olarak silindi, imha tutanağı EV-…"></textarea></label>
            <p class="muted small">Açık ya da işlenmekte olan riski olan varlık emekliye ayrılamaz.</p>
            <div><button class="btn btn-danger">Emekliye ayır</button></div>
          </form>
        </details>
      </section>
    <?php endif; ?>
  </div>
</div>
