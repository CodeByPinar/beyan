<?php use Beyan\Auth; ?>
<div class="page-head">
  <div>
    <h1>Yönetimin gözden geçirmesi</h1>
    <p class="muted">Üst yönetimin bilgi güvenliğini düzenli olarak gözden geçirdiği toplantılar (ISO 27001 9.3). Standardın istediği yedi konu ve alınan kararlar kaydedilir.</p>
  </div>
</div>

<div class="grid-2 wide-left">
  <section class="card">
    <h2>Toplantılar</h2>
    <?php if (!$rows): ?><p class="muted">Henüz bir gözden geçirme yok.</p><?php else: ?>
      <table class="list">
        <thead><tr><th>Kod</th><th>Toplantı</th><th>Tarih</th><th>Başkan</th><th class="num">Aksiyon</th><th>Durum</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="code"><a href="/reviews/<?= e($r['code']) ?>"><?= e($r['code']) ?></a></td>
            <td><?= e($r['title']) ?></td>
            <td class="nowrap"><?= e(fmt_date($r['held_on'])) ?></td>
            <td class="nowrap"><?= e($r['chair_name']) ?></td>
            <td class="num"><?= (int) $r['actions_n'] ?></td>
            <td><?= status_badge('review', $r['status']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>

  <?php if (Auth::can('edit')): ?>
  <section class="card">
    <h2>Yeni gözden geçirme</h2>
    <form method="post" action="/reviews" class="stack">
      <?= csrf_field() ?>
      <label>Başlık <input name="title" required maxlength="200" placeholder="2026 yılı BGYS yönetim gözden geçirmesi"></label>
      <div class="row">
        <label>Tarih <input type="date" name="held_on" required value="<?= e(date('Y-m-d')) ?>"></label>
        <label>Başkan <select name="chair_user_id" required><?= user_options(null, true, 'Seçin') ?></select></label>
      </div>
      <label>Katılımcılar <textarea name="attendees" rows="2" required placeholder="Genel Müdür, BT Müdürü, BGYS Yöneticisi…"></textarea></label>
      <div><button class="btn btn-primary">Oluştur</button></div>
      <p class="muted small">a) önceki aksiyonlar ve d) performans girdileri sistemden önceden doldurulur.</p>
    </form>
  </section>
  <?php endif; ?>
</div>
