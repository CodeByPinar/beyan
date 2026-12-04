<?php
use Beyan\Audits;
use Beyan\Auth;
?>
<div class="page-head">
  <div>
    <h1>İç denetimler</h1>
    <p class="muted">Kurumun kendi yaptığı denetimler ve bulguları (ISO 27001 9.2). Bir uygunsuzluk, düzeltildiği doğrulanmadan kapanmaz.</p>
  </div>
</div>

<div class="grid-2 wide-left">
  <section class="card">
    <h2>Denetim programı</h2>
    <?php if (!$audits): ?>
      <p class="muted">Henüz planlanmış bir iç denetim yok.</p>
    <?php else: ?>
      <table class="list">
        <thead><tr><th>Kod</th><th>Denetim</th><th>Tarih</th><th>Baş denetçi</th><th class="num">Bulgu</th><th>Durum</th></tr></thead>
        <tbody>
        <?php foreach ($audits as $a): ?>
          <tr>
            <td class="code"><a href="/audits/<?= e($a['code']) ?>"><?= e($a['code']) ?></a></td>
            <td><?= e($a['title']) ?></td>
            <td class="nowrap small"><?= e(fmt_date($a['planned_start'])) ?> – <?= e(fmt_date($a['planned_end'])) ?></td>
            <td class="nowrap"><?= e($a['lead_name']) ?></td>
            <td class="num"><?= (int) $a['findings_n'] ?><?= (int) $a['open_n'] ? ' <small class="muted">(' . (int) $a['open_n'] . ' açık)</small>' : '' ?></td>
            <td><?= status_badge('audit', $a['status']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>

  <?php if (Auth::can('edit')): ?>
  <section class="card">
    <h2>Denetim planla</h2>
    <form method="post" action="/audits" class="stack">
      <?= csrf_field() ?>
      <label>Başlık <input name="title" required maxlength="200" placeholder="2026 yıllık BGYS iç denetimi"></label>
      <label>Kapsam <textarea name="scope" rows="3" required placeholder="Hangi süreçler, lokasyonlar, maddeler ve kontroller?"></textarea></label>
      <label>Kriterler <input name="criteria" maxlength="500" placeholder="ISO/IEC 27001:2022, kurum politikaları"></label>
      <label>Baş denetçi <select name="lead_auditor_id" required><?= user_options(null, true, 'Seçin') ?></select></label>
      <div class="row">
        <label>Başlangıç <input type="date" name="planned_start" required></label>
        <label>Bitiş <input type="date" name="planned_end" required></label>
      </div>
      <div><button class="btn btn-primary">Planla</button></div>
    </form>
  </section>
  <?php endif; ?>
</div>

<section class="card">
  <h2>Açık bulgular <small class="muted"><?= count($findings) ?></small></h2>
  <?php if (!$findings): ?>
    <p class="ok-note">Açık bulgu yok.</p>
  <?php else: ?>
    <table class="list">
      <thead><tr><th>Kod</th><th>Tür</th><th>Bulgu</th><th>Referans</th><th>Denetim</th><th class="num">Aksiyon</th></tr></thead>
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
          <td class="code small"><a href="/audits/<?= e($f['audit_code']) ?>"><?= e($f['audit_code']) ?></a></td>
          <td class="num"><?= (int) $f['verified_n'] ?>/<?= (int) $f['actions_n'] ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <p class="muted small">Aksiyon sütunu: doğrulanmış / toplam.</p>
  <?php endif; ?>
</section>
