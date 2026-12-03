<?php
use Beyan\Auth;
use Beyan\Risks;
$me = Auth::user();
$isOwner = (int) $r['owner_user_id'] === (int) $me['id'];
$canEdit = Auth::can('edit');
$editable = in_array($r['status'], ['open', 'treating'], true);
$level = Risks::level((int) ($r['residual_score'] ?? $r['inherent_score']));
$over = (int) ($r['residual_score'] ?? 0) > $appetite;
$ownerSenior = in_array($r['owner_role'], ['admin', 'approver'], true);
$ctlIds = array_map(static fn ($c) => (int) $c['id'], $controls);
?>
<p class="crumbs"><a href="/risks">Risk kaydı</a> / <?= e(Risks::STATUSES[$r['status']]) ?></p>
<div class="page-head">
  <div>
    <h1><span class="code"><?= e($r['code']) ?></span> <?= e($r['title']) ?></h1>
    <p class="muted">Sahip <?= e($r['owner_name']) ?> · kaydeden <?= e($r['created_name']) ?> · <?= e(fmt_date($r['created_at'], true)) ?></p>
  </div>
  <div class="head-badges">
    <span class="badge t-<?= ['low' => 'muted', 'medium' => 'low', 'high' => 'part', 'critical' => 'crit'][$level] ?>"><?= e(Risks::LEVELS[$level]) ?></span>
    <?= status_badge('risk', $r['status']) ?>
    <?php if ($r['next_review'] && $r['status'] !== 'closed' && is_overdue($r['next_review'])): ?><span class="badge t-part">Gözden geçirme gecikmiş</span><?php endif; ?>
  </div>
</div>

<div class="grid-2 wide-left">
  <div class="stack-gap">
    <section class="card">
      <div class="section-head">
        <h2>Değerlendirme <small class="muted">6.1.2</small></h2>
        <?php if ($canEdit && $editable): ?><a href="/risks/<?= e($r['code']) ?>/edit">Düzenle</a><?php endif; ?>
      </div>
      <dl class="kv">
        <dt>Tehdit</dt><dd><?= e($r['threat']) ?></dd>
        <dt>Zafiyet</dt><dd><?= e($r['vulnerability']) ?></dd>
        <dt>Etkilenen özellik</dt><dd><?= e(Risks::CONSEQUENCES[$r['consequence']] ?? '') ?></dd>
        <dt>Olasılık</dt><dd><?= (int) $r['likelihood'] ?> · <?= e(Risks::LIKELIHOOD[(int) $r['likelihood']][0]) ?> <span class="muted small">(<?= e(Risks::LIKELIHOOD[(int) $r['likelihood']][1]) ?>)</span></dd>
        <dt>Etki</dt><dd><?= (int) $r['impact'] ?> · <?= e(Risks::IMPACT[(int) $r['impact']][0]) ?> <span class="muted small">(<?= e(Risks::IMPACT[(int) $r['impact']][1]) ?>)</span></dd>
        <dt>Doğal risk</dt><dd><?= risk_score((int) $r['inherent_score'], (int) $r['inherent_score'] > $appetite) ?> <span class="muted small">iştah <?= (int) $appetite ?></span></dd>
        <dt>Varlıklar</dt><dd class="codes">
          <?php foreach ($assets as $a): ?><a href="/inventory/<?= e($a['code']) ?>"><?= e($a['code']) ?> <?= e($a['name']) ?></a><?php endforeach; ?>
          <?= $assets ? '' : '<span class="muted">Bağlı varlık yok</span>' ?></dd>
        <dt>Gözden geçirme</dt><dd><?= (int) $r['review_months'] ?> ayda bir<?= $r['next_review'] ? ' · sonraki ' . e(fmt_date($r['next_review'])) : '' ?></dd>
        <dt>Açıklama</dt><dd class="pre"><?= e($r['description'] ?? '—') ?></dd>
      </dl>
    </section>

    <section class="card">
      <h2>İşleme kararı <small class="muted">6.1.3</small></h2>
      <?php if ($r['treatment']): ?>
        <dl class="kv">
          <dt>Seçenek</dt><dd><?= e(Risks::TREATMENTS[$r['treatment']]) ?></dd>
          <dt>Plan</dt><dd class="pre"><?= e($r['treatment_plan'] ?? '—') ?></dd>
          <dt>Hedef tarih</dt><dd class="<?= $r['status'] === 'treating' && is_overdue($r['target_date']) ? 'penalty' : '' ?>"><?= e(fmt_date($r['target_date'])) ?: '—' ?></dd>
          <dt>Beklenen kalan risk</dt><dd><?= (int) $r['res_likelihood'] ?> × <?= (int) $r['res_impact'] ?> = <?= risk_score((int) $r['residual_score'], $over) ?></dd>
        </dl>
      <?php else: ?>
        <p class="muted">Henüz işleme kararı verilmedi.</p>
      <?php endif; ?>

      <?php if ($canEdit && $editable): ?>
        <details class="disclose"<?= $r['treatment'] ? '' : ' open' ?>>
          <summary><?= $r['treatment'] ? 'Kararı değiştir' : 'Karar ver' ?></summary>
          <form method="post" action="/risks/<?= e($r['code']) ?>/decide" class="stack">
            <?= csrf_field() ?>
            <div class="row">
              <label>Seçenek <select name="treatment" required><?= options(Risks::TREATMENTS, $r['treatment'], 'Seçin') ?></select></label>
              <label>Hedef tarih <input type="date" name="target_date" value="<?= e($r['target_date'] ?? date('Y-m-d', strtotime('+90 days'))) ?>"></label>
              <label>Kalan olasılık <select name="res_likelihood"><?php foreach (Risks::LIKELIHOOD as $k => [$l]): ?><option value="<?= $k ?>"<?= (int) ($r['res_likelihood'] ?? $r['likelihood']) === $k ? ' selected' : '' ?>><?= $k ?> · <?= e($l) ?></option><?php endforeach; ?></select></label>
              <label>Kalan etki <select name="res_impact"><?php foreach (Risks::IMPACT as $k => [$l]): ?><option value="<?= $k ?>"<?= (int) ($r['res_impact'] ?? $r['impact']) === $k ? ' selected' : '' ?>><?= $k ?> · <?= e($l) ?></option><?php endforeach; ?></select></label>
            </div>
            <label>İşleme planı <small class="muted">(ne yapılacak, kim, hangi kaynakla)</small><textarea name="treatment_plan" rows="3"><?= e($r['treatment_plan']) ?></textarea></label>
            <div>
              <p class="label">Ek A kontrolleri <small class="muted">— "Azalt" kararında en az bir kontrol gerekir; seçilenler SoA'da "Risk" gerekçesi olur</small></p>
              <?= control_checks('control_ids', $ctlIds) ?>
            </div>
            <p class="muted small">"Kabul et" seçilirse kalan risk doğal riske eşitlenir ve plan/tarih gerekmez.</p>
            <div><button class="btn btn-primary">Kararı kaydet</button></div>
          </form>
        </details>
      <?php endif; ?>
    </section>

    <section class="card">
      <div class="section-head">
        <h2>İşleme kontrolleri</h2>
        <?php if ($controls): ?><span class="muted small">SoA'da uygulanma %<?= (int) $progress ?></span><?php endif; ?>
      </div>
      <?php if ($controls): ?>
        <?= pct_bar($progress) ?>
        <table class="list compact">
          <thead><tr><th>Kontrol</th><th>SoA</th><th>Uygulama</th><th>Hedef</th></tr></thead>
          <tbody>
          <?php foreach ($controls as $c): ?>
            <tr>
              <td><a href="/controls/<?= e($c['code']) ?>"><b><?= e($c['code']) ?></b> <?= e($c['title']) ?></a></td>
              <td><?= applicability_label($c['applicable'] === null ? null : (int) $c['applicable']) ?></td>
              <td><?= status_badge('impl', $c['impl_status']) ?></td>
              <td class="nowrap small"><?= e(fmt_date($c['target_date'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <p class="muted">Bu riske bağlı Ek A kontrolü yok.</p>
      <?php endif; ?>
    </section>

    <section class="card">
      <div class="section-head">
        <h2>Aksiyonlar</h2>
        <?php if ($canEdit && $r['status'] !== 'closed'): ?><a href="/actions/new?source=risk&amp;risk_code=<?= e($r['code']) ?>&amp;title=<?= e(rawurlencode($r['title'])) ?>">Aksiyon aç</a><?php endif; ?>
      </div>
      <?php if ($actions): ?>
        <ul class="plain">
          <?php foreach ($actions as $a): ?>
            <li><a class="code" href="/actions/<?= e($a['code']) ?>"><?= e($a['code']) ?></a> <?= e($a['title']) ?> <?= status_badge('action', $a['status']) ?> <span class="muted small"><?= e(fmt_date($a['due_date'])) ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?><p class="muted">Bağlı aksiyon yok.</p><?php endif; ?>
    </section>
  </div>

  <div class="stack-gap">
    <?php if ($r['status'] === 'treating'): ?>
      <section class="card<?= $isOwner ? ' card-accent' : '' ?>">
        <h2>Kalan risk kabulü</h2>
        <?php if ($isOwner): ?>
          <?php if ($over && !$ownerSenior): ?>
            <p class="flash-inline t-crit">Kalan risk (<?= (int) $r['residual_score'] ?>) iştahın (<?= (int) $appetite ?>) üzerinde. Bu kabulü yalnızca yönetici ya da onaylayıcı rolündeki risk sahibi yapabilir; sahipliği devredin ya da planı güçlendirin.</p>
          <?php endif; ?>
          <form method="post" action="/risks/<?= e($r['code']) ?>/accept" class="stack">
            <?= csrf_field() ?>
            <label>Kabul gerekçesi <textarea name="note" rows="3" required placeholder="Kalan riski neden kabul ediyorsunuz?"></textarea></label>
            <div><button class="btn btn-primary">Kalan riski kabul et</button></div>
          </form>
        <?php else: ?>
          <p class="muted">Kalan riski risk sahibi (<?= e($r['owner_name']) ?>) kabul eder.</p>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <?php if ($r['status'] === 'accepted'): ?>
      <section class="card">
        <h2>Kabul</h2>
        <dl class="kv">
          <dt>Kabul eden</dt><dd><?= e($r['accepted_name']) ?> · <?= e(fmt_date($r['accepted_at'], true)) ?></dd>
          <dt>Kabul edilen puan</dt><dd><?= risk_score((int) $r['accepted_score'], (int) $r['accepted_score'] > $appetite) ?></dd>
          <dt>Gerekçe</dt><dd class="pre"><?= e($r['acceptance_note']) ?></dd>
          <dt>Sonraki gözden geçirme</dt><dd class="<?= is_overdue($r['next_review']) ? 'penalty' : '' ?>"><?= e(fmt_date($r['next_review'])) ?></dd>
        </dl>
        <?php if ($isOwner): ?>
          <form method="post" action="/risks/<?= e($r['code']) ?>/review"><?= csrf_field() ?><button class="btn">Gözden geçirdim, değişiklik yok</button></form>
        <?php endif; ?>
        <?php if ($isOwner || $canEdit): ?>
          <details class="disclose">
            <summary>Yeniden değerlendirmeye al</summary>
            <form method="post" action="/risks/<?= e($r['code']) ?>/reassess" class="stack">
              <?= csrf_field() ?>
              <label>Neden? <textarea name="note" rows="2" required placeholder="Örn. yeni tehdit, olay, değişen iş süreci"></textarea></label>
              <div><button class="btn">Yeniden değerlendir</button></div>
            </form>
          </details>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <?php if ($r['status'] === 'closed'): ?>
      <section class="card"><h2>Kapatıldı</h2><p class="pre"><?= e($r['closed_note']) ?></p></section>
    <?php elseif ($canEdit || Auth::can('approve')): ?>
      <section class="card">
        <details class="disclose">
          <summary>Riski kapat</summary>
          <form method="post" action="/risks/<?= e($r['code']) ?>/close" class="stack">
            <?= csrf_field() ?>
            <label>Gerekçe <textarea name="note" rows="2" required placeholder="Risk artık geçerli değil çünkü…"></textarea></label>
            <div><button class="btn btn-danger">Kapat</button></div>
          </form>
        </details>
      </section>
    <?php endif; ?>

    <section class="card">
      <h2>Geçmiş</h2>
      <ol class="timeline">
        <?php foreach ($history as $h): ?>
          <li><b><?= e(Risks::STATUSES[$h['status']] ?? $h['status']) ?></b>
            <span class="muted small"><?= e($h['user_name'] ?? 'sistem') ?> · <?= e(fmt_date($h['changed_at'], true)) ?></span>
            <span class="small">Doğal <?= (int) $h['likelihood'] * (int) $h['impact'] ?><?= $h['res_likelihood'] ? ' · kalan ' . ((int) $h['res_likelihood'] * (int) $h['res_impact']) : '' ?><?= $h['treatment'] ? ' · ' . e(explode(' (', Risks::TREATMENTS[$h['treatment']] ?? $h['treatment'])[0]) : '' ?></span></li>
        <?php endforeach; ?>
      </ol>
    </section>
  </div>
</div>
