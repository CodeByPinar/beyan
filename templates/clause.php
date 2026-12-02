<?php
use Beyan\Auth;
use Beyan\Clauses;
$linkedIds = array_column($evidence, 'id');
$other = array_filter($library, static fn ($e) => !in_array($e['id'], $linkedIds, true));
?>
<p class="crumbs"><a href="/clauses">Maddeler</a> / <?= (int) $cl['section'] ?>. <?= e(Clauses::SECTIONS[(int) $cl['section']]) ?></p>
<div class="page-head">
  <div>
    <h1><span class="code">Madde <?= e($cl['code']) ?></span> <?= e($cl['title']) ?></h1>
    <p class="muted"><?= $cl['updated_name'] ? 'Son güncelleyen ' . e($cl['updated_name']) . ' · ' . e(fmt_date($cl['updated_at'], true)) : 'Henüz değerlendirilmedi' ?></p>
  </div>
  <?= status_badge('impl', $cl['status']) ?>
</div>

<div class="grid-2 wide-left">
  <section class="card">
    <h2>Değerlendirme</h2>
    <?php if (Auth::can('edit')): ?>
      <form method="post" action="/clauses/<?= e($cl['code']) ?>" class="stack">
        <?= csrf_field() ?>
        <div class="row">
          <label>Durum <select name="status"><?= options(IMPL_STATUSES, $cl['status']) ?></select></label>
          <label>Sorumlu <select name="owner_user_id"><?= user_options(id_or_null($cl['owner_user_id'])) ?></select></label>
        </div>
        <label>Nasıl karşılanıyor? <small class="muted">(süreç, kayıt, toplantı, sorumluluk — denetçiye anlatacağınız şekilde)</small>
          <textarea name="notes" rows="8"><?= e($cl['notes'] ?? '') ?></textarea></label>
        <div><button class="btn btn-primary">Kaydet</button></div>
      </form>
    <?php else: ?>
      <dl class="kv">
        <dt>Sorumlu</dt><dd><?= e($cl['owner_name'] ?? '—') ?></dd>
        <dt>Açıklama</dt><dd class="pre"><?= e($cl['notes'] ?? '—') ?></dd>
      </dl>
    <?php endif; ?>
  </section>

  <div class="stack-gap">
    <section class="card">
      <h2>Dokümanlar</h2>
      <?php if (!$documents): ?><p class="muted">Bu maddeye bağlı doküman yok.</p><?php else: ?>
        <ul class="plain">
          <?php foreach ($documents as $d): ?>
            <li class="link-row"><span><a href="/documents/<?= e($d['code']) ?>"><b class="code"><?= e($d['code']) ?></b> <?= e($d['title']) ?></a> <small class="muted">s. <?= e($d['version']) ?></small></span><?= status_badge('doc', $d['status']) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <section class="card">
      <h2>Kanıtlar</h2>
      <?php if (!$evidence): ?><p class="muted">Bağlı kanıt yok.</p><?php else: ?>
        <ul class="plain">
          <?php foreach ($evidence as $ev): ?>
            <li class="link-row"><span><a href="/evidence/<?= (int) $ev['id'] ?>/download"><?= e($ev['title']) ?></a>
              <small class="muted">geçerlilik <?= e(fmt_date($ev['valid_until'])) ?></small></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if (Auth::can('edit') && $other): ?>
        <form method="post" action="/clauses/<?= e($cl['code']) ?>/evidence" class="inline-form">
          <?= csrf_field() ?>
          <select name="evidence_id" required><option value="">Kütüphaneden bağla…</option>
            <?php foreach ($other as $ev): ?><option value="<?= (int) $ev['id'] ?>"><?= e($ev['title']) ?></option><?php endforeach; ?>
          </select>
          <button class="btn">Bağla</button>
        </form>
      <?php endif; ?>
    </section>
  </div>
</div>

<div class="grid-2">
  <section class="card">
    <h2>Denetim bulguları</h2>
    <?php if (!$findings): ?><p class="muted">Bu maddeye yazılmış bulgu yok.</p><?php else: ?>
      <ul class="plain">
        <?php foreach ($findings as $f): ?>
          <li class="link-row"><span><a href="/findings/<?= e($f['code']) ?>"><b class="code"><?= e($f['code']) ?></b> <?= e($f['title']) ?></a></span>
            <span><?= status_badge('finding', $f['type']) ?> <span class="badge <?= $f['status'] === 'open' ? 't-part' : 't-ok' ?>"><?= $f['status'] === 'open' ? 'Açık' : 'Kapalı' ?></span></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
  <section class="card">
    <div class="section-head">
      <h2>Aksiyonlar</h2>
      <?php if (Auth::can('edit')): ?><a href="/actions/new?<?= e(http_build_query(['source' => 'gap', 'clause_id' => $cl['id'], 'title' => 'Madde ' . $cl['code'] . ': '])) ?>">Aksiyon aç</a><?php endif; ?>
    </div>
    <?php if (!$actions): ?><p class="muted">Aksiyon yok.</p><?php else: ?>
      <ul class="plain">
        <?php foreach ($actions as $x): ?>
          <li class="link-row"><span><a href="/actions/<?= e($x['code']) ?>"><b class="code"><?= e($x['code']) ?></b> <?= e($x['title']) ?></a> <small class="muted"><?= e(fmt_date($x['due_date'])) ?></small></span><?= status_badge('action', $x['status']) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>
