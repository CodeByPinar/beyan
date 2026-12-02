<?php
use Beyan\Auth;
use Beyan\Db;
$me = Auth::user();
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
// Gruplu kenar çubuğu: [başlık => [href => [etiket, yetki, rozet-anahtarı]]]
$groups = [
    'Genel' => [
        '/'       => ['Panel', 'view', null],
        '/me'     => ['Benim işlerim', 'view', 'me'],
        '/search' => ['Arama', 'view', null],
    ],
    'Uygunluk' => [
        '/controls' => ['Ek A kontrolleri', 'view', null],
        '/clauses'  => ['Maddeler 4–10', 'view', null],
        '/soa'      => ['SoA sürümleri', 'view', null],
    ],
    'Güvence' => [
        '/tests'   => ['Kontrol testleri', 'view', null],
        '/audits'  => ['İç denetimler', 'view', 'findings'],
        '/reviews' => ['Yönetimin GG', 'view', null],
    ],
    'İyileştirme' => [
        '/actions' => ['Aksiyonlar', 'view', 'overdue'],
    ],
    'Belgeler' => [
        '/documents' => ['Dokümanlar', 'view', null],
        '/evidence'  => ['Kanıtlar', 'view', null],
    ],
    'Raporlar' => [
        '/reports' => ['Raporlar', 'view', null],
    ],
    'Yönetim' => [
        '/users'        => ['Kullanıcılar', 'admin', null],
        '/settings/api' => ['API anahtarları', 'admin', null],
        '/settings'     => ['Ayarlar', 'admin', null],
        '/audit'        => ['Denetim izi', 'admin', null],
    ],
];
$badges = [];
if ($me) {
    // Kenar çubuğu sayaçları: tek sorgu, ucuz.
    $b = Db::one(
        "SELECT (SELECT COUNT(*) FROM actions WHERE status IN ('open','in_progress') AND due_date < CURDATE()) AS overdue,
                (SELECT COUNT(*) FROM audit_findings WHERE status = 'open' AND type IN ('major_nc','minor_nc')) AS findings,
                (SELECT COUNT(*) FROM actions WHERE owner_user_id = ? AND status IN ('open','in_progress')) AS me",
        [$me['id']]
    );
    $badges = array_map('intval', $b ?? []);
}
// En uzun eşleşen bağlantı etkin sayılır (/settings ile /settings/api çakışmasın).
$best = '';
foreach ($groups as $items) {
    foreach (array_keys($items) as $href) {
        $hit = $href === '/' ? $path === '/' : ($path === $href || str_starts_with($path, $href . '/') || str_starts_with($path, $href . '.'));
        if ($hit && strlen($href) > strlen($best)) {
            $best = $href;
        }
    }
}
if ($best === '' && str_starts_with($path, '/findings/')) {
    $best = '/audits';
}
?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Beyan') ?> · Beyan</title>
<link rel="stylesheet" href="/assets/app.css">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<script src="/assets/app.js" defer></script>
</head>
<body>
<div class="shell<?= $me ? '' : ' no-side' ?>">
<?php if ($me): ?>
  <aside class="side">
    <a class="brand" href="/"><span class="brand-mark">B</span> Beyan</a>
    <form class="side-search" method="get" action="/search" role="search">
      <input type="search" name="q" placeholder="Ara: kontrol, aksiyon, doküman…" aria-label="Ara" value="<?= e($path === '/search' ? query('q') : '') ?>">
    </form>
    <nav class="side-nav">
      <?php foreach ($groups as $g => $items):
        $visible = array_filter($items, static fn ($i) => Auth::can($i[1]));
        if (!$visible) continue; ?>
        <div class="side-group">
          <p class="side-title"><?= e($g) ?></p>
          <?php foreach ($visible as $href => [$label, $_, $badge]): $n = $badge ? ($badges[$badge] ?? 0) : 0; ?>
            <a href="<?= e($href) ?>"<?= $best === $href ? ' class="on" aria-current="page"' : '' ?>>
              <span><?= e($label) ?></span>
              <?php if ($n): ?><span class="side-badge<?= $badge === 'me' ? ' soft' : '' ?>"><?= $n ?></span><?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
    <div class="side-who">
      <a href="/me/security" class="who-name"><?= e($me['name']) ?></a>
      <small class="muted"><?= e(ROLES[$me['role']]) ?><?= (int) ($me['totp_enabled'] ?? 0) ? ' · 2FA' : '' ?></small>
      <form method="post" action="/logout"><?= csrf_field() ?><button class="btn-link">Çıkış</button></form>
    </div>
  </aside>
<?php endif; ?>
  <div class="main">
    <main class="wrap">
      <?php foreach (take_flashes() as $f): ?>
        <div class="flash flash-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
      <?= $content ?>
    </main>
    <footer class="foot muted">Beyan <?= e(BEYAN_VERSION) ?> · ISO/IEC 27001:2022 BGYS uyum platformu · <?= e(setting('org_name')) ?></footer>
  </div>
</div>
</body>
</html>
