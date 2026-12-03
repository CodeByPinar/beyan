<?php
use Beyan\Auth;
use Beyan\Incidents;
$me = Auth::user();
$isHandler = (int) ($i['handler_user_id'] ?? 0) === (int) $me['id'];
$canWork = Auth::can('edit') || $isHandler;
$open = $i['status'] !== 'closed';
$moveLabels = ['triage' => 'Ön değerlendirmeye al', 'contained' => 'Kontrol altına alındı', 'resolved' => 'Çözüldü', 'closed' => 'Kapat'];
$kindLabels = ['note' => 'Not', 'status' => 'Durum', 'notification' => 'Bildirim', 'evidence' => 'Kanıt', 'action' => 'Aksiyon'];
?>
<p class="crumbs"><a href="/incidents">Olay kaydı</a> / <?= e(Incidents::CATEGORIES[$i['category']]) ?></p>
<div class="page-head">
  <div>
    <h1><span class="code"><?= e($i['code']) ?></span> <?= e($i['title']) ?></h1>
    <p class="muted">Bildiren <?= e($i['reporter_name']) ?> · tespit <?= e(fmt_date($i['detected_at'], true)) ?></p>
  </div>
  <div class="head-badges">
    <?= status_badge('sev', $i['severity']) ?>
    <?= status_badge('incident', $i['status']) ?>
    <?php if ((int) $i['personal_data_breach']): ?><span class="badge t-crit">Kişisel veri ihlali</span><?php endif; ?>
  </div>
</div>

<?php if ($left !== null): ?>
  <section class="card countdown <?= $left < 0 ? 'cd-late' : ($left < 24 ? 'cd-crit' : 'cd-warn') ?>">
    <div class="cd-num"><?= $left < 0 ? e(number_format(-$left, 1)) . ' sa gecikti' : e(number_format($left, 1)) . ' sa kaldı' ?></div>
    <div>
      <b>KVKK m.12/5 — Kurul bildirimi</b>
      <p class="small">Son: <?= e(fmt_date($i['notify_deadline'], true)) ?> (tespitten itibaren 72 saat). Bildirim yapıldıysa ya da gerekmediği değerlendirildiyse aşağıdan kaydedin.</p>
    </div>
  </section>
<?php endif; ?>

<div class="grid-2 wide-left">
  <div class="stack-gap">
    <section class="card">
      <div class="section-head">
        <h2>Olay</h2>
        <?php if (Auth::can('edit') && $open): ?><a href="/incidents/<?= e($i['code']) ?>/edit">Düzenle</a><?php endif; ?>
      </div>
      <dl class="kv">
        <dt>Açıklama</dt><dd class="pre"><?= e($i['description']) ?></dd>
        <dt>Kategori</dt><dd><?= e(Incidents::CATEGORIES[$i['category']]) ?></dd>
        <dt>Gerçekleşme</dt><dd><?= e(fmt_date($i['occurred_at'], true)) ?: '—' ?></dd>
        <dt>Sorumlu</dt><dd><?= e($i['handler_name'] ?? 'Atanmadı') ?></dd>
        <?php if ($i['supplier_code']): ?><dt>Tedarikçi</dt><dd><a href="/suppliers/<?= e($i['supplier_code']) ?>"><?= e($i['supplier_code'] . ' ' . $i['supplier_name']) ?></a></dd><?php endif; ?>
        <?php if ($i['affected_records'] !== null): ?><dt>Etkilenen kayıt</dt><dd><?= e(number_format((int) $i['affected_records'], 0, ',', '.')) ?></dd><?php endif; ?>
        <dt>Varlıklar</dt><dd class="codes"><?php foreach ($assets as $a): ?><a href="/inventory/<?= e($a['code']) ?>"><?= e($a['code']) ?> <?= e($a['name']) ?></a><?php endforeach; ?><?= $assets ? '' : '—' ?></dd>
        <dt>Kontroller</dt><dd class="codes"><?php foreach ($controls as $c): ?><a href="/controls/<?= e($c['code']) ?>"><?= e($c['code']) ?></a><?php endforeach; ?><?= $controls ? '' : '—' ?></dd>
        <dt>Süreler</dt><dd class="small">Kontrol altı <?= e(fmt_date($i['contained_at'], true)) ?: '—' ?> · çözüm <?= e(fmt_date($i['resolved_at'], true)) ?: '—' ?> · kapanış <?= e(fmt_date($i['closed_at'], true)) ?: '—' ?></dd>
        <dt>Kök neden</dt><dd class="pre"><?= e($i['root_cause'] ?? '—') ?></dd>
        <dt>Çıkarılan dersler</dt><dd class="pre"><?= e($i['lessons_learned'] ?? '—') ?></dd>
      </dl>
    </section>

    <section class="card">
      <h2>Zaman çizelgesi</h2>
      <ol class="timeline">
        <?php foreach ($events as $ev): ?>
          <li class="tl-<?= e($ev['kind']) ?>"><b><?= e($kindLabels[$ev['kind']] ?? $ev['kind']) ?></b>
            <span class="muted small"><?= e($ev['user_name'] ?? 'sistem') ?> · <?= e(fmt_date($ev['at'], true)) ?></span>
            <p class="pre small"><?= e($ev['body']) ?></p></li>
        <?php endforeach; ?>
      </ol>
      <?php if ($open && ($canWork || (int) $i['reporter_user_id'] === (int) $me['id'])): ?>
        <form method="post" action="/incidents/<?= e($i['code']) ?>/note" class="stack">
          <?= csrf_field() ?>
          <label>Not ekle <textarea name="body" rows="2" required></textarea></label>
          <div><button class="btn">Ekle</button></div>
        </form>
        <p class="muted small">Zaman çizelgesi kayıtları sonradan değiştirilemez (5.28 kanıt toplama).</p>
      <?php endif; ?>
    </section>
  </div>

  <div class="stack-gap">
    <?php if ($open && $canWork && Incidents::NEXT[$i['status']]): ?>
      <section class="card">
        <h2>İlerlet</h2>
        <form method="post" action="/incidents/<?= e($i['code']) ?>/move" class="stack">
          <?= csrf_field() ?>
          <label>Yeni durum <select name="to" required>
            <?php foreach (Incidents::NEXT[$i['status']] as $to): ?><option value="<?= e($to) ?>"><?= e($to === 'triage' && $i['status'] === 'resolved' ? 'Yeniden aç (ön değerlendirme)' : $moveLabels[$to]) ?></option><?php endforeach; ?>
          </select></label>
          <?php if (!$i['handler_user_id'] && Auth::can('edit')): ?>
            <label>Olay sorumlusu <select name="handler_user_id" required><?= user_options(null, true, 'Seçin') ?></select></label>
          <?php endif; ?>
          <?php if (in_array('closed', Incidents::NEXT[$i['status']], true)): ?>
            <label>Kök neden <textarea name="root_cause" rows="2"><?= e($i['root_cause']) ?></textarea></label>
            <label>Çıkarılan dersler <textarea name="lessons_learned" rows="2"><?= e($i['lessons_learned']) ?></textarea></label>
            <p class="muted small">Kapanış için kök neden ve dersler zorunlu; açık aksiyonu olan ya da KVKK bildirimi tamamlanmamış olay kapanamaz.</p>
          <?php endif; ?>
          <label>Not <textarea name="note" rows="2" placeholder="İsteğe bağlı"></textarea></label>
          <div><button class="btn btn-primary">Kaydet</button></div>
        </form>
      </section>
    <?php endif; ?>

    <?php if ((int) $i['personal_data_breach'] && $canWork): ?>
      <section class="card">
        <h2>KVKK bildirimi</h2>
        <dl class="kv small">
          <dt>Kurul</dt><dd><?= $i['authority_notified_at'] ? e(fmt_date($i['authority_notified_at'], true)) . ($i['authority_ref'] ? ' · ' . e($i['authority_ref']) : '') : '—' ?></dd>
          <dt>İlgili kişiler</dt><dd><?= e(fmt_date($i['subjects_notified_at'], true)) ?: '—' ?></dd>
          <?php if ($i['not_notifiable_reason']): ?><dt>Gerekmedi</dt><dd class="pre"><?= e($i['not_notifiable_reason']) ?></dd><?php endif; ?>
        </dl>
        <?php if ($open): ?>
        <form method="post" action="/incidents/<?= e($i['code']) ?>/kvkk" class="stack">
          <?= csrf_field() ?>
          <?php if (!$i['authority_notified_at']): ?>
            <div class="row">
              <label>Kurula bildirim <input type="datetime-local" name="authority_notified_at"></label>
              <label>Başvuru no <input name="authority_ref" maxlength="100"></label>
            </div>
          <?php endif; ?>
          <?php if (!$i['subjects_notified_at']): ?><label>İlgili kişilere bildirim <input type="datetime-local" name="subjects_notified_at"></label><?php endif; ?>
          <?php if (!$i['authority_notified_at'] && !$i['not_notifiable_reason']): ?>
            <label>ya da bildirim gerekmeme gerekçesi <textarea name="not_notifiable_reason" rows="2" placeholder="Örn. veriler şifreliydi ve anahtar ele geçmedi"></textarea></label>
          <?php endif; ?>
          <div><button class="btn">Kaydet</button></div>
        </form>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <section class="card">
      <div class="section-head">
        <h2>Aksiyonlar</h2>
        <?php if (Auth::can('edit') && $open): ?><a href="/actions/new?source=incident&amp;incident_id=<?= (int) $i['id'] ?>&amp;title=<?= e(rawurlencode($i['code'] . ': ')) ?>">Aksiyon aç</a><?php endif; ?>
      </div>
      <?php if ($actions): ?>
        <ul class="plain"><?php foreach ($actions as $a): ?><li><a class="code" href="/actions/<?= e($a['code']) ?>"><?= e($a['code']) ?></a> <?= e($a['title']) ?> <?= status_badge('action', $a['status']) ?></li><?php endforeach; ?></ul>
      <?php else: ?><p class="muted small">Düzeltici faaliyet yok.</p><?php endif; ?>
    </section>
  </div>
</div>
