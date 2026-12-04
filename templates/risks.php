<?php
use Beyan\Auth;
use Beyan\Risks;
$qs = static fn (array $over): string => '/risks?' . http_build_query(array_filter(array_merge($f, $over), static fn ($v) => $v !== '' && $v !== null));
$tabs = ['active' => 'Aktif', 'open' => 'Karar bekleyen', 'treating' => 'İşleniyor', 'accepted' => 'Kabul edildi', 'closed' => 'Kapatıldı', 'all' => 'Tümü'];
$view = $f['view'] === 'residual' ? 'residual' : 'inherent';
?>
<div class="page-head">
  <div>
    <h1>Risk kaydı</h1>
    <p class="muted">Kuruma zarar verebilecek olaylar, ne kadar olası ve zararlı oldukları ve bunlara karşı ne yapıldığı (ISO 27001 6.1.2, 6.1.3). Risk iştahı: <b><?= (int) $appetite ?></b> puan.</p>
  </div>
  <div class="actions">
    <a class="btn" href="/risks.csv">CSV indir</a>
    <?php if (Auth::can('edit')): ?><a class="btn btn-primary" href="/risks/new">Yeni risk</a><?php endif; ?>
  </div>
</div>

<section class="kpis five">
  <a class="kpi" href="/risks?status=active"><span class="kpi-label">Aktif risk</span><span class="kpi-value"><?= (int) ($stats['total'] ?? 0) ?></span></a>
  <a class="kpi <?= (int) ($stats['open_n'] ?? 0) ? 'kpi-warn' : '' ?>" href="/risks?status=open"><span class="kpi-label">Karar bekleyen</span><span class="kpi-value"><?= (int) ($stats['open_n'] ?? 0) ?></span></a>
  <a class="kpi <?= (int) ($stats['over_n'] ?? 0) ? 'kpi-crit' : '' ?>" href="/risks?status=active&amp;over=1"><span class="kpi-label">İştah üstü</span><span class="kpi-value"><?= (int) ($stats['over_n'] ?? 0) ?></span></a>
  <a class="kpi <?= (int) ($stats['late_n'] ?? 0) ? 'kpi-crit' : '' ?>" href="/risks?status=treating"><span class="kpi-label">Planı gecikmiş</span><span class="kpi-value"><?= (int) ($stats['late_n'] ?? 0) ?></span></a>
  <a class="kpi <?= (int) ($stats['review_due_n'] ?? 0) ? 'kpi-warn' : '' ?>" href="/risks?status=accepted"><span class="kpi-label">Gözden geçirme gecikmiş</span><span class="kpi-value"><?= (int) ($stats['review_due_n'] ?? 0) ?></span></a>
</section>

<div class="grid-2 wide-left">
  <section class="card">
    <div class="section-head">
      <h2>Isı haritası</h2>
      <nav class="tabs tabs-sm">
        <a href="<?= e($qs(['view' => 'inherent', 'l' => '', 'i' => ''])) ?>"<?= $view === 'inherent' ? ' class="on"' : '' ?>>Doğal risk</a>
        <a href="<?= e($qs(['view' => 'residual', 'l' => '', 'i' => ''])) ?>"<?= $view === 'residual' ? ' class="on"' : '' ?>>Kalan risk</a>
      </nav>
    </div>
    <?= Beyan\View::partial('_heatmap', ['heat' => $heat, 'view' => $view, 'appetite' => $appetite, 'sel' => [$f['l'], $f['i']]]) ?>
  </section>
  <section class="card">
    <h2>Yöntem</h2>
    <dl class="kv small">
      <dt>Puan</dt><dd>Olasılık (1–5) × Etki (1–5). Doğal risk mevcut durumu, kalan risk işleme planı uygulandıktan sonraki beklenen durumu gösterir.</dd>
      <dt>Karar</dt><dd>Azalt (Ek A kontrolleri seçilir ve SoA'daki risk gerekçesine yansır), aktar, kaçın ya da kabul et.</dd>
      <dt>Kabul</dt><dd>Kalan riski yalnızca risk sahibi kabul eder. İştahı aşan kabul yönetici ya da onaylayıcı rolündeki sahip ister.</dd>
      <dt>Gözden geçirme</dt><dd>Kabul edilmiş riskler seçilen sıklıkta (3–24 ay) yeniden gözden geçirilir.</dd>
    </dl>
  </section>
</div>

<nav class="tabs">
  <?php foreach ($tabs as $k => $l): ?>
    <a href="<?= e($qs(['status' => $k, 'over' => '', 'l' => '', 'i' => ''])) ?>"<?= $f['status'] === $k ? ' class="on"' : '' ?>><?= e($l) ?></a>
  <?php endforeach; ?>
</nav>

<form class="filters" method="get" action="/risks">
  <input type="hidden" name="status" value="<?= e($f['status']) ?>">
  <input type="hidden" name="view" value="<?= e($view) ?>">
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Kod, başlık, tehdit, zafiyet">
  <select name="level"><?= options(Risks::LEVELS, $f['level'], 'Tüm düzeyler') ?></select>
  <select name="owner"><?= user_options(id_or_null($f['owner']), true, 'Tüm sahipler') ?></select>
  <label class="check"><input type="checkbox" name="over" value="1"<?= $f['over'] === '1' ? ' checked' : '' ?>> İştah üstü</label>
  <button class="btn">Süz</button>
  <?php if ($f['l'] !== '' || $f['asset'] !== ''): ?><a class="btn btn-ghost" href="<?= e($qs(['l' => '', 'i' => '', 'asset' => ''])) ?>">Hücre/varlık süzgecini kaldır</a><?php endif; ?>
</form>

<p class="count muted"><?= count($rows) ?> risk</p>
<?php if (!$rows): ?>
  <section class="card empty"><p class="muted">Bu süzgece uyan risk yok.</p></section>
<?php else: ?>
<div class="table-wrap">
  <table class="list">
    <thead><tr><th>Kod</th><th>Risk</th><th>Sahip</th><th class="num">Doğal</th><th>Karar</th><th class="num">Kalan</th><th>Kontrol</th><th>Varlık</th><th>Durum</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
      $cur = $r['residual_score'] ?? $r['inherent_score']; ?>
      <tr>
        <td class="code"><a href="/risks/<?= e($r['code']) ?>"><?= e($r['code']) ?></a></td>
        <td><?= e($r['title']) ?><div class="muted small"><?= e($r['threat']) ?> · <?= e(Risks::CONSEQUENCES[$r['consequence']] ?? '') ?></div></td>
        <td class="nowrap"><?= e($r['owner_name']) ?></td>
        <td class="num"><?= risk_score($r['inherent_score']) ?></td>
        <td class="small"><?= $r['treatment'] ? e(explode(' (', Risks::TREATMENTS[$r['treatment']])[0]) : '<span class="muted">—</span>' ?>
          <?php if ($r['status'] === 'treating' && is_overdue($r['target_date'])): ?><div class="penalty small">hedef <?= e(fmt_date($r['target_date'])) ?></div><?php endif; ?></td>
        <td class="num"><?= $r['residual_score'] !== null ? risk_score($r['residual_score'], (int) $r['residual_score'] > $appetite) : '<span class="muted">—</span>' ?></td>
        <td class="num"><?= (int) $r['control_n'] ?: '<span class="muted">0</span>' ?></td>
        <td class="codes small"><?= e($r['asset_codes'] ?? '') ?></td>
        <td><?= status_badge('risk', $r['status']) ?><?= $r['review_due'] ? ' <span class="badge t-part">Gözden geçir</span>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
