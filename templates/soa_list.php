<?php use Beyan\Auth; $me = Auth::user(); ?>
<div class="page-head">
  <div>
    <h1>SoA sürümleri</h1>
    <p class="muted">Uygulanabilirlik Bildirgesi (SoA): her Ek A kontrolünün kurumda uygulanıp uygulanmadığını ve nedenini gösteren belge. Onaylanmış sürüm değiştirilemez; değişiklik yeni taslakla yapılır.</p>
  </div>
  <div class="actions">
    <?php if ($open && $open['status'] === 'draft' && Auth::can('edit')): ?><a class="btn" href="/soa/import">CSV içe aktar</a><?php endif; ?>
    <?php if (count($versions) >= 2): ?><a class="btn" href="/soa/diff">Sürümleri karşılaştır</a><?php endif; ?>
    <?php if (!$open && Auth::can('edit')): ?>
      <form method="post" action="/soa/new"><?= csrf_field() ?><button class="btn btn-primary">Yeni taslak aç</button></form>
    <?php endif; ?>
  </div>
</div>

<?php if ($open): ?>
<section class="card open-version">
  <div class="open-head">
    <h2>v<?= (int) $open['version_no'] ?> <span class="badge st-<?= e($open['status']) ?>"><?= e(VERSION_STATUSES[$open['status']]) ?></span></h2>
    <a href="/soa/<?= (int) $open['version_no'] ?>">Önizle</a>
  </div>

  <?php if ($open['review_note']): ?>
    <div class="flash flash-error"><b>Ret gerekçesi:</b> <?= e($open['review_note']) ?></div>
  <?php endif; ?>

  <?php if ($open['status'] === 'draft'): ?>
    <p><?= $incomplete
        ? '<span class="badge lv-medium">' . $incomplete . ' kontrolde eksik bilgi</span> Onaya sunmadan önce her kontrolde karar, gerekçe ve (uygulanabilirse) durum ile dahil etme gerekçesi dolu olmalı. <a href="/controls?app=none">Karar bekleyenler</a>'
        : '<span class="badge impl-implemented">Tüm kontroller dolu</span> Onaya sunulabilir.' ?></p>

    <?php if (Auth::can('edit')): ?>
      <form method="post" action="/soa/<?= (int) $open['version_no'] ?>/scope" class="stack">
        <?= csrf_field() ?>
        <label>Kapsam <textarea name="scope_text" rows="3" required><?= e($open['scope_text']) ?></textarea></label>
        <div><button class="btn">Kapsamı kaydet</button></div>
      </form>
      <div class="actions">
        <form method="post" action="/soa/<?= (int) $open['version_no'] ?>/submit"><?= csrf_field() ?>
          <button class="btn btn-primary"<?= $incomplete ? ' disabled' : '' ?>>Onaya sun</button></form>
        <form method="post" action="/soa/<?= (int) $open['version_no'] ?>/delete"><?= csrf_field() ?>
          <button class="btn-link danger" data-confirm="v<?= (int) $open['version_no'] ?> taslağı silinsin mi? Bu geri alınamaz.">Taslağı sil</button></form>
      </div>
    <?php endif; ?>

  <?php else: /* in_review */ ?>
    <p>Onaya sunan: <b><?= e(\Beyan\Db::value('SELECT name FROM users WHERE id = ?', [$open['submitted_by']])) ?></b> · <?= e(fmt_date($open['submitted_at'], true)) ?></p>
    <?php if (Auth::can('approve')): ?>
      <?php if ((int) $open['submitted_by'] === (int) $me['id']): ?>
        <p class="muted">Kendi onaya sunduğunuz sürümü onaylayamazsınız; başka bir onaylayıcı gerekir (görevler ayrılığı, Ek A 5.3).</p>
      <?php else: ?>
        <div class="actions">
          <form method="post" action="/soa/<?= (int) $open['version_no'] ?>/approve"><?= csrf_field() ?>
            <button class="btn btn-primary" data-confirm="v<?= (int) $open['version_no'] ?> onaylansın mı? Onaydan sonra değiştirilemez.">Onayla</button></form>
        </div>
      <?php endif; ?>
      <form method="post" action="/soa/<?= (int) $open['version_no'] ?>/reject" class="inline-form">
        <?= csrf_field() ?>
        <input name="review_note" placeholder="Ret gerekçesi" required maxlength="1000">
        <button class="btn">Taslağa geri gönder</button>
      </form>
    <?php endif; ?>
  <?php endif; ?>
</section>
<?php endif; ?>

<section class="card">
  <h2>Tüm sürümler</h2>
  <?php if (!$versions): ?><p class="muted">Henüz sürüm yok.</p><?php else: ?>
  <table class="list">
    <thead><tr><th>Sürüm</th><th>Durum</th><th>Açan</th><th>Sunan</th><th>Onaylayan</th><th>SHA-256</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($versions as $v): ?>
      <tr>
        <td><a href="/soa/<?= (int) $v['version_no'] ?>"><b>v<?= (int) $v['version_no'] ?></b></a></td>
        <td><span class="badge st-<?= e($v['status']) ?>"><?= e(VERSION_STATUSES[$v['status']]) ?></span></td>
        <td><?= e($v['created_name']) ?><br><small class="muted"><?= e(fmt_date($v['created_at'], true)) ?></small></td>
        <td><?= e($v['submitted_name'] ?? '—') ?><?php if ($v['submitted_at']): ?><br><small class="muted"><?= e(fmt_date($v['submitted_at'], true)) ?></small><?php endif; ?></td>
        <td><?= e($v['approved_name'] ?? '—') ?><?php if ($v['approved_at']): ?><br><small class="muted"><?= e(fmt_date($v['approved_at'], true)) ?></small><?php endif; ?></td>
        <td class="hash"><?= $v['content_sha256'] ? '<code title="' . e($v['content_sha256']) . '">' . e(substr($v['content_sha256'], 0, 12)) . '…</code>' : '<span class="muted">—</span>' ?></td>
        <td class="nowrap">
          <?php if ($v['content_sha256']): ?>
            <a href="/soa/<?= (int) $v['version_no'] ?>/verify">Doğrula</a> ·
            <a href="/soa/<?= (int) $v['version_no'] ?>/json">JSON</a> ·
          <?php endif; ?>
          <a href="/soa/<?= (int) $v['version_no'] ?>/csv">CSV</a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
