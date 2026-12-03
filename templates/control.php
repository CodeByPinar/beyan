<?php
use Beyan\Auth;
$canEdit = Auth::can('edit') && $version && $version['status'] === 'draft';
$app = $entry && $entry['applicable'] !== null ? (int) $entry['applicable'] : null;
$openRisks = array_filter($risks, static fn ($r) => (int) $r['risk_open'] === 1);
?>
<p class="crumbs"><a href="/controls">Kontroller</a> / <?= e(THEMES[$c['theme']]) ?></p>
<div class="page-head">
  <div>
    <h1><span class="code"><?= e($c['code']) ?></span> <?= e($c['title']) ?></h1>
    <p class="muted"><?= e(THEMES[$c['theme']]) ?> kontrolü<?= $version ? ' · v' . (int) $version['version_no'] . ' ' . e(VERSION_STATUSES[$version['status']]) : '' ?></p>
  </div>
  <?php if ($entry): ?>
    <div class="head-badges">
      <span class="badge app-<?= $app === null ? 'none' : $app ?>"><?= e(applicability_label($app)) ?></span>
      <?php if ($entry['impl_status']): ?><span class="badge impl-<?= e($entry['impl_status']) ?>"><?= e(IMPL_STATUSES[$entry['impl_status']]) ?></span><?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<?php if ($app === 0 && $openRisks): ?>
  <div class="flash flash-error">Bu kontrol kapsam dışı bırakılmış, ancak <?= count($openRisks) ?> açık riskin azaltımı ona dayanıyor. Denetçi ilk bunu soracaktır.</div>
<?php endif; ?>

<div class="grid-2 wide-left">
  <section class="card">
    <h2>SoA kaydı</h2>
    <?php if (!$version): ?>
      <p class="muted">Henüz bir SoA sürümü yok.</p>
    <?php elseif (!$canEdit): ?>
      <p class="muted small">
        <?php if ($version['status'] !== 'draft'): ?>
          v<?= (int) $version['version_no'] ?> <?= e(mb_strtolower(VERSION_STATUSES[$version['status']])) ?>; değişiklik için <a href="/soa">yeni bir taslak açın</a>.
        <?php else: ?>Salt okunur görünüm.<?php endif; ?>
      </p>
      <dl class="kv">
        <dt>Karar</dt><dd><?= e(applicability_label($app)) ?></dd>
        <?php if ($app === 1): ?>
          <dt>Dahil etme gerekçesi</dt><dd><?= e(implode(', ', array_values(array_filter(array_map(static fn ($k, $l) => (int) $entry[$k] ? $l : null, array_keys(REASONS), REASONS)))) ?: '—') ?></dd>
          <dt>Uygulama durumu</dt><dd><?= e($entry['impl_status'] ? IMPL_STATUSES[$entry['impl_status']] : '—') ?></dd>
          <dt>Hedef tarih</dt><dd><?= e(fmt_date($entry['target_date'])) ?></dd>
        <?php endif; ?>
        <dt>Sorumlu</dt><dd><?= e($entry['owner_name'] ?? '—') ?></dd>
        <dt>Gerekçe</dt><dd class="pre"><?= e($entry['justification'] ?? '—') ?></dd>
      </dl>
    <?php else: ?>
      <form method="post" action="/controls/<?= e($c['code']) ?>/entry" class="stack entry-form">
        <?= csrf_field() ?>
        <fieldset class="seg-control">
          <legend>Uygulanabilirlik</legend>
          <label><input type="radio" name="applicable" value="1"<?= $app === 1 ? ' checked' : '' ?>> Uygulanabilir</label>
          <label><input type="radio" name="applicable" value="0"<?= $app === 0 ? ' checked' : '' ?>> Hariç</label>
          <label><input type="radio" name="applicable" value=""<?= $app === null ? ' checked' : '' ?>> Karar yok</label>
        </fieldset>

        <fieldset class="when-applicable">
          <legend>Dahil etme gerekçesi</legend>
          <label class="check disabled" title="Açık bir riske bağlıysa otomatik işaretlenir">
            <input type="checkbox" disabled<?= $openRisks ? ' checked' : '' ?>> Risk <small class="muted">(otomatik: <?= count($openRisks) ?> açık risk)</small>
          </label>
          <?php foreach (['reason_legal' => 'Yasal / düzenleyici', 'reason_contract' => 'Sözleşme', 'reason_business' => 'İş gereksinimi'] as $k => $l): ?>
            <label class="check"><input type="checkbox" name="<?= $k ?>" value="1"<?= $entry && (int) $entry[$k] ? ' checked' : '' ?>> <?= e($l) ?></label>
          <?php endforeach; ?>
        </fieldset>

        <div class="row when-applicable">
          <label>Uygulama durumu
            <select name="impl_status"><option value="">Seçin</option>
              <?php foreach (IMPL_STATUSES as $k => $l): ?><option value="<?= $k ?>"<?= ($entry['impl_status'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
          </label>
          <label>Hedef tarih <input type="date" name="target_date" value="<?= e($entry['target_date'] ?? '') ?>"></label>
        </div>

        <label>Sorumlu
          <select name="owner_user_id"><option value="">—</option>
            <?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"<?= (string) ($entry['owner_user_id'] ?? '') === (string) $u['id'] ? ' selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?>
          </select>
        </label>

        <label>Gerekçe <small class="muted">(dahil etme ya da hariç tutma; SoA'da aynen görünür)</small>
          <textarea name="justification" rows="5" maxlength="4000"><?= e($entry['justification'] ?? '') ?></textarea>
        </label>
        <div><button class="btn btn-primary">Kaydet</button></div>
      </form>
    <?php endif; ?>
  </section>

  <div class="stack-gap">
    <section class="card">
      <div class="section-head">
        <h2>Risk kaydı <small class="muted">bu kontrolle azaltılan</small></h2>
        <?php if (Auth::can('edit')): ?><a class="small" href="/risks/new">Yeni risk →</a><?php endif; ?>
      </div>
      <?php if (!$irisks): ?><p class="muted">İç risk kaydında bu kontrole dayanan açık risk yok.</p><?php else: ?>
        <ul class="plain">
          <?php foreach ($irisks as $r): ?>
            <li class="link-row">
              <a href="/risks/<?= e($r['code']) ?>"><b class="code"><?= e($r['code']) ?></b> <?= e($r['title']) ?></a>
              <span><?= risk_score($r['residual_score'] !== null ? (int) $r['residual_score'] : (int) $r['inherent_score']) ?> <?= status_badge('risk', $r['status']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <?php if ($fwreqs): ?>
    <section class="card">
      <h2>Mevzuat gereksinimleri <small class="muted"><?= count($fwreqs) ?></small></h2>
      <ul class="plain">
        <?php foreach ($fwreqs as $q): ?>
          <li class="link-row"><a href="/compliance/<?= e($q['fw_code']) ?>/<?= (int) $q['id'] ?>"><b class="code"><?= e($q['fw_code']) ?> <?= e($q['ref']) ?></b> <?= e($q['title']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>

    <?php if ($incs): ?>
    <section class="card card-warn">
      <h2>İlgili olaylar</h2>
      <ul class="plain">
        <?php foreach ($incs as $i): ?>
          <li class="link-row"><a href="/incidents/<?= e($i['code']) ?>"><b class="code"><?= e($i['code']) ?></b> <?= e($i['title']) ?></a>
            <span><?= status_badge('sev', $i['severity']) ?> <?= status_badge('incident', $i['status']) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>

    <section class="card">
      <h2>Bağlı riskler <small class="muted">RiskOps</small></h2>
      <?php if (!$risks): ?><p class="muted">Bağlı risk yok.</p><?php else: ?>
        <ul class="plain">
          <?php foreach ($risks as $r): ?>
            <li class="link-row">
              <span><b class="code"><?= e($r['risk_code']) ?></b> <?= e($r['risk_title'] ?? '') ?>
                <?= (int) $r['risk_open'] ? '<span class="badge lv-high">Açık</span>' : '<span class="badge">Kapalı</span>' ?></span>
              <?php if (Auth::can('edit')): ?>
                <form method="post" action="/controls/<?= e($c['code']) ?>/risks/<?= (int) $r['id'] ?>/delete"><?= csrf_field() ?><button class="btn-link danger" data-confirm="Risk bağlantısı kaldırılsın mı?">Kaldır</button></form>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if (Auth::can('edit')): ?>
        <form method="post" action="/controls/<?= e($c['code']) ?>/risks" class="inline-form">
          <?= csrf_field() ?>
          <input name="risk_code" placeholder="RISK-2026-0001" pattern="[Rr][Ii][Ss][Kk]-\d{4}-\d{4,}" required>
          <?php if (!$riskops): ?><input name="risk_title" placeholder="Risk başlığı (isteğe bağlı)"><?php endif; ?>
          <button class="btn">Bağla</button>
        </form>
        <p class="muted small"><?= $riskops ? 'Kod RiskOps\'ta doğrulanır, başlık ve durum oradan gelir.' : 'RiskOps bağlantısı yapılandırılmamış: kod elle girilir ve açık kabul edilir.' ?></p>
      <?php endif; ?>
    </section>

    <section class="card">
      <h2>Kanıtlar</h2>
      <?php if (!$evidence): ?><p class="muted">Bağlı kanıt yok.</p><?php else: ?>
        <ul class="plain">
          <?php foreach ($evidence as $ev): $expired = $ev['valid_until'] && $ev['valid_until'] < date('Y-m-d'); ?>
            <li class="link-row">
              <span>
                <a href="/evidence/<?= (int) $ev['id'] ?>/download"><?= e($ev['title']) ?></a>
                <small class="muted"><?= e(fmt_bytes((int) $ev['size_bytes'])) ?> · geçerlilik <?= e(fmt_date($ev['valid_until'])) ?></small>
                <?php if ($expired): ?><span class="badge lv-medium">Süresi doldu</span><?php endif; ?>
              </span>
              <?php if (Auth::can('edit')): ?>
                <form method="post" action="/controls/<?= e($c['code']) ?>/evidence/<?= (int) $ev['id'] ?>/unlink"><?= csrf_field() ?><button class="btn-link danger">Ayır</button></form>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if (Auth::can('edit')): ?>
        <?php if ($other): ?>
        <form method="post" action="/controls/<?= e($c['code']) ?>/evidence" class="inline-form">
          <?= csrf_field() ?>
          <select name="evidence_id" required><option value="">Kütüphaneden bağla…</option>
            <?php foreach ($other as $ev): ?><option value="<?= (int) $ev['id'] ?>"><?= e($ev['title']) ?></option><?php endforeach; ?>
          </select>
          <button class="btn">Bağla</button>
        </form>
        <?php endif; ?>
        <details class="upload">
          <summary>Yeni kanıt yükle</summary>
          <form method="post" action="/evidence" enctype="multipart/form-data" class="stack">
            <?= csrf_field() ?>
            <input type="hidden" name="controls[]" value="<?= (int) $c['id'] ?>">
            <input type="hidden" name="back" value="/controls/<?= e($c['code']) ?>">
            <label>Dosya <input type="file" name="file" required></label>
            <label>Başlık <input name="title" maxlength="200"></label>
            <label>Geçerlilik sonu <input type="date" name="valid_until"></label>
            <button class="btn">Yükle</button>
          </form>
        </details>
      <?php endif; ?>
    </section>
  </div>
</div>

<div class="grid-2">
  <section class="card">
    <div class="section-head">
      <h2>Etkinlik testi</h2>
      <a class="small" href="/controls/<?= e($c['code']) ?>/tests"><?= $plan ? 'Testler →' : 'Test planı tanımla →' ?></a>
    </div>
    <?php if (!$plan): ?>
      <p class="muted">Test planı yok. “Uygulandı” beyanını desteklemek için bir test planı önerilir.</p>
    <?php else: ?>
      <dl class="kv">
        <dt>Sıklık</dt><dd><?= e(\Beyan\ControlTests::FREQUENCIES[(int) $plan['frequency_months']] ?? '') ?> · test eden <?= e($plan['tester_name'] ?? '—') ?></dd>
        <dt>Son test</dt><dd><?= $lastTest ? e(fmt_date($lastTest['tested_on'])) . ' ' . status_badge('result', $lastTest['result']) : '<span class="penalty">hiç test edilmedi</span>' ?></dd>
      </dl>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2>Dokümanlar</h2>
    <?php if (!$docs): ?><p class="muted">Bu kontrole bağlı politika ya da prosedür yok.</p><?php else: ?>
      <ul class="plain">
        <?php foreach ($docs as $d): ?>
          <li class="link-row"><span><a href="/documents/<?= e($d['code']) ?>"><b class="code"><?= e($d['code']) ?></b> <?= e($d['title']) ?></a> <small class="muted">s. <?= e($d['version']) ?></small></span><?= status_badge('doc', $d['status']) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>

<div class="grid-2">
  <section class="card">
    <div class="section-head">
      <h2>Aksiyonlar</h2>
      <?php if (Auth::can('edit')): ?><a class="small" href="/actions/new?<?= e(http_build_query(['source' => 'gap', 'control_id' => $c['id'], 'title' => 'A.' . $c['code'] . ': '])) ?>">Aksiyon aç</a><?php endif; ?>
    </div>
    <?php if (!$actions): ?><p class="muted">Aksiyon yok.</p><?php else: ?>
      <ul class="plain">
        <?php foreach ($actions as $x): ?>
          <li class="link-row"><span><a href="/actions/<?= e($x['code']) ?>"><b class="code"><?= e($x['code']) ?></b> <?= e($x['title']) ?></a>
            <small class="<?= $x['overdue'] ? 'penalty' : 'muted' ?>"><?= e(fmt_date($x['due_date'])) ?></small></span><?= status_badge('action', $x['status']) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2>Denetim bulguları</h2>
    <?php if (!$cfindings): ?><p class="muted">Bu kontrole yazılmış bulgu yok.</p><?php else: ?>
      <ul class="plain">
        <?php foreach ($cfindings as $f): ?>
          <li class="link-row"><span><a href="/findings/<?= e($f['code']) ?>"><b class="code"><?= e($f['code']) ?></b> <?= e($f['title']) ?></a></span>
            <span><?= status_badge('finding', $f['type']) ?> <span class="badge <?= $f['status'] === 'open' ? 't-part' : 't-ok' ?>"><?= $f['status'] === 'open' ? 'Açık' : 'Kapalı' ?></span></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>

<section class="card">
  <h2>Sürümler boyunca</h2>
  <table class="list">
    <thead><tr><th>Sürüm</th><th>Karar</th><th>Durum</th><th>Sorumlu</th><th>Gerekçe</th></tr></thead>
    <tbody>
    <?php foreach ($history as $h): $ha = $h['applicable'] === null ? null : (int) $h['applicable']; ?>
      <tr>
        <td class="nowrap"><a href="/soa/<?= (int) $h['version_no'] ?>">v<?= (int) $h['version_no'] ?></a> <span class="badge st-<?= e($h['version_status']) ?>"><?= e(VERSION_STATUSES[$h['version_status']]) ?></span></td>
        <td><?= e(applicability_label($ha)) ?></td>
        <td><?= e($h['impl_status'] ? IMPL_STATUSES[$h['impl_status']] : '—') ?></td>
        <td><?= e($h['owner_name'] ?? '—') ?></td>
        <td class="clip"><?= e($h['justification'] ?? '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<?php if (Auth::can('admin')): ?>
<details class="card">
  <summary><b>Lisanslı kontrol metni</b> <span class="muted small">— yalnızca bu kurulumda saklanır, depoda yer almaz</span></summary>
  <form method="post" action="/controls/<?= e($c['code']) ?>/licensed-text" class="stack">
    <?= csrf_field() ?>
    <textarea name="licensed_text" rows="5" placeholder="Kurumunuzun lisansladığı ISO/IEC 27001:2022 metnini buraya girebilirsiniz."><?= e($c['licensed_text'] ?? '') ?></textarea>
    <div><button class="btn">Kaydet</button></div>
  </form>
</details>
<?php elseif ($c['licensed_text']): ?>
<section class="card"><h2>Kontrol metni</h2><p class="pre"><?= e($c['licensed_text']) ?></p></section>
<?php endif; ?>
