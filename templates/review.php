<?php
use Beyan\Auth;
use Beyan\Reviews;
$editable = $r['status'] === 'draft' && Auth::can('edit');
?>
<p class="crumbs"><a href="/reviews">Yönetimin gözden geçirmesi</a></p>
<div class="page-head">
  <div>
    <h1><span class="code"><?= e($r['code']) ?></span> <?= e($r['title']) ?></h1>
    <p class="muted"><?= e(fmt_date($r['held_on'])) ?> · Başkan <?= e($r['chair_name']) ?></p>
  </div>
  <div class="actions">
    <?= status_badge('review', $r['status']) ?>
    <a class="btn" href="/reviews/<?= e($r['code']) ?>/minutes">Toplantı tutanağı</a>
  </div>
</div>

<?php if ($editable): ?>
<form method="post" action="/reviews/<?= e($r['code']) ?>" class="card stack">
  <?= csrf_field() ?>
  <label>Katılımcılar <textarea name="attendees" rows="2" required><?= e($r['attendees']) ?></textarea></label>
  <h2>Girdiler (9.3.2)</h2>
  <?php foreach (Reviews::INPUTS as $k => [$letter, $label]): ?>
    <div class="input-block">
      <label><span><span class="input-letter"><?= $letter ?></span><?= e($label) ?></span>
        <textarea name="<?= $k ?>" rows="4"><?= e($r[$k] ?? '') ?></textarea></label>
    </div>
  <?php endforeach; ?>
  <h2>Çıktılar (9.3.3)</h2>
  <label>Kararlar <small class="muted">(sürekli iyileştirme fırsatları, BGYS'de değişiklik ihtiyaçları, kaynak kararları)</small>
    <textarea name="decisions" rows="6"><?= e($r['decisions'] ?? '') ?></textarea></label>
  <div class="actions"><button class="btn btn-primary">Kaydet</button></div>
</form>
<?php else: ?>
<section class="card">
  <dl class="kv">
    <dt>Katılımcılar</dt><dd class="pre"><?= e($r['attendees']) ?></dd>
    <?php foreach (Reviews::INPUTS as $k => [$letter, $label]): ?>
      <dt><span class="input-letter"><?= $letter ?></span></dt><dd><b><?= e($label) ?></b><div class="pre"><?= e($r[$k] ?? '—') ?></div></dd>
    <?php endforeach; ?>
    <dt>Kararlar</dt><dd class="pre"><?= e($r['decisions'] ?? '—') ?></dd>
    <?php if ($r['closed_at']): ?><dt>Kapatıldı</dt><dd><?= e(fmt_date($r['closed_at'], true)) ?></dd><?php endif; ?>
  </dl>
</section>
<?php endif; ?>

<section class="card">
  <div class="section-head">
    <h2>Kararlardan doğan aksiyonlar</h2>
    <?php if (Auth::can('edit')): ?><a class="btn" href="/actions/new?<?= e(http_build_query(['source' => 'review', 'review_id' => $r['id'], 'title' => $r['code'] . ': '])) ?>">Aksiyon aç</a><?php endif; ?>
  </div>
  <?php if (!$actions): ?><p class="muted">Aksiyon yok.</p><?php else: ?>
    <table class="list">
      <thead><tr><th>Kod</th><th>Başlık</th><th>Sorumlu</th><th>Termin</th><th>Durum</th></tr></thead>
      <tbody>
      <?php foreach ($actions as $x): ?>
        <tr>
          <td class="code"><a href="/actions/<?= e($x['code']) ?>"><?= e($x['code']) ?></a></td>
          <td><?= e($x['title']) ?></td>
          <td><?= e($x['owner_name']) ?></td>
          <td class="nowrap"><?= e(fmt_date($x['due_date'])) ?></td>
          <td><?= status_badge('action', $x['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>

<?php if ($editable): ?>
<section class="card danger-zone">
  <h2>Gözden geçirmeyi kapat</h2>
  <p class="small">Yedi girdinin tamamı ve kararlar dolu olmalı. Kapatılan kayıt değiştirilemez; tutanak kanıt niteliği kazanır.</p>
  <form method="post" action="/reviews/<?= e($r['code']) ?>/close"><?= csrf_field() ?>
    <button class="btn" data-confirm="Gözden geçirme kapatılsın mı? Bu geri alınamaz.">Kapat</button></form>
</section>
<?php endif; ?>
