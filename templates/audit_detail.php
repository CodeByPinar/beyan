<?php
use Beyan\Audits;
use Beyan\Auth;
$open = in_array($a['status'], ['planned', 'in_progress'], true);
$byType = array_count_values(array_column($findings, 'type'));
?>
<p class="crumbs"><a href="/audits">İç denetimler</a></p>
<div class="page-head">
  <div>
    <h1><span class="code"><?= e($a['code']) ?></span> <?= e($a['title']) ?></h1>
    <p class="muted"><?= e(fmt_date($a['planned_start'])) ?> – <?= e(fmt_date($a['planned_end'])) ?> · Baş denetçi <?= e($a['lead_name']) ?></p>
  </div>
  <div class="actions">
    <?= status_badge('audit', $a['status']) ?>
    <a class="btn" href="/audits/<?= e($a['code']) ?>/report">Denetim raporu</a>
  </div>
</div>

<?php if ($warnings): ?>
  <div class="flash flash-error">
    Denetçi bağımsızlığı (9.2.2): baş denetçi, bulgu yazılan şu kontrollerin sorumlusu —
    <?= e(implode(', ', array_map(static fn ($w) => 'A.' . $w['code'], $warnings))) ?>. Bu bulguları başka bir denetçinin gözden geçirmesi önerilir.
  </div>
<?php endif; ?>

<div class="grid-2 wide-left">
  <section class="card">
    <h2>Denetim</h2>
    <dl class="kv">
      <dt>Kapsam</dt><dd class="pre"><?= e($a['scope']) ?></dd>
      <dt>Kriterler</dt><dd><?= e($a['criteria']) ?></dd>
      <dt>Bulgular</dt><dd>
        <?php foreach (Audits::FINDING_TYPES as $k => $l): ?>
          <span class="badge <?= $k === 'major_nc' ? 't-crit' : ($k === 'minor_nc' ? 't-part' : 't-low') ?>"><?= (int) ($byType[$k] ?? 0) ?> <?= e($l) ?></span>
        <?php endforeach; ?>
      </dd>
      <?php if ($a['summary']): ?><dt><?= $a['status'] === 'cancelled' ? 'İptal gerekçesi' : 'Sonuç özeti' ?></dt><dd class="pre"><?= e($a['summary']) ?></dd><?php endif; ?>
      <?php if ($a['completed_at']): ?><dt>Tamamlandı</dt><dd><?= e(fmt_date($a['completed_at'], true)) ?></dd><?php endif; ?>
    </dl>
    <?php if (Auth::can('edit') && $open): ?>
      <div class="input-block stack">
        <?php if ($a['status'] === 'planned'): ?>
          <form method="post" action="/audits/<?= e($a['code']) ?>/start"><?= csrf_field() ?><button class="btn btn-primary">Denetimi başlat</button></form>
        <?php else: ?>
          <form method="post" action="/audits/<?= e($a['code']) ?>/complete" class="stack">
            <?= csrf_field() ?>
            <label>Sonuç özeti <textarea name="summary" rows="3" required placeholder="Genel değerlendirme, BGYS'nin etkinliği, öne çıkan konular."></textarea></label>
            <div><button class="btn btn-primary" data-confirm="Denetim tamamlansın mı? Tamamlanan denetime bulgu eklenemez.">Denetimi tamamla</button></div>
          </form>
        <?php endif; ?>
        <details>
          <summary class="small">Denetimi iptal et</summary>
          <form method="post" action="/audits/<?= e($a['code']) ?>/cancel" class="inline-form">
            <?= csrf_field() ?>
            <input name="summary" placeholder="İptal gerekçesi" required>
            <button class="btn-link danger">İptal et</button>
          </form>
        </details>
      </div>
    <?php endif; ?>
  </section>

  <?php if (Auth::can('edit') && $a['status'] === 'in_progress'): ?>
  <section class="card">
    <h2>Bulgu ekle</h2>
    <form method="post" action="/audits/<?= e($a['code']) ?>/findings" class="stack">
      <?= csrf_field() ?>
      <label>Tür <select name="type" required><?= options(Audits::FINDING_TYPES, null, 'Seçin') ?></select></label>
      <label>Ek A kontrolü <select name="control_id"><?= control_options(null) ?></select></label>
      <label>ya da madde <select name="clause_id"><?= clause_options(null) ?></select></label>
      <label>Başlık <input name="title" required maxlength="255"></label>
      <label>Açıklama ve nesnel kanıt <textarea name="description" rows="4" required placeholder="Ne gözlendi, hangi şarta uymuyor, hangi kanıta dayanıyor?"></textarea></label>
      <div><button class="btn btn-primary">Bulguyu kaydet</button></div>
    </form>
  </section>
  <?php elseif ($a['status'] === 'planned'): ?>
  <section class="card"><p class="muted">Bulgular denetim başladıktan sonra eklenir.</p></section>
  <?php endif; ?>
</div>

<section class="card">
  <h2>Bulgular <small class="muted"><?= count($findings) ?></small></h2>
  <?php if (!$findings): ?><p class="muted">Bulgu yok.</p><?php else: ?>
    <table class="list">
      <thead><tr><th>Kod</th><th>Tür</th><th>Bulgu</th><th>Referans</th><th class="num">Aksiyon</th><th>Durum</th></tr></thead>
      <tbody>
      <?php foreach ($findings as $f): ?>
        <tr>
          <td class="code"><a href="/findings/<?= e($f['code']) ?>"><?= e($f['code']) ?></a></td>
          <td><?= status_badge('finding', $f['type']) ?></td>
          <td><?= e($f['title']) ?></td>
          <td class="codes small">
            <?php if ($f['control_code']): ?><a href="/controls/<?= e($f['control_code']) ?>">A.<?= e($f['control_code']) ?></a><?php endif; ?>
            <?php if ($f['clause_code']): ?><a href="/clauses/<?= e($f['clause_code']) ?>">M.<?= e($f['clause_code']) ?></a><?php endif; ?>
          </td>
          <td class="num"><?= (int) $f['verified_n'] ?>/<?= (int) $f['actions_n'] ?></td>
          <td><span class="badge <?= $f['status'] === 'open' ? 't-part' : 't-ok' ?>"><?= $f['status'] === 'open' ? 'Açık' : 'Kapalı' ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>
