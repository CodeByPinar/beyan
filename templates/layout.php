<?php
use Beyan\Auth;
use Beyan\Db;
$me = Auth::user();
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
// Gruplu kenar çubuğu: [başlık => [href => [etiket, yetki, rozet-anahtarı, ikon]]]
$groups = [
    'Genel' => [
        '/'       => ['Panel', 'view', null, 'home'],
        '/me'     => ['Benim işlerim', 'view', 'me', 'me'],
        '/search' => ['Arama', 'view', null, 'search'],
    ],
    'Uygunluk' => [
        '/controls'   => ['Güvenlik kontrolleri (Ek A)', 'view', null, 'shield'],
        '/clauses'    => ['Yönetim sistemi (4–10)', 'view', null, 'list'],
        '/soa'        => ['Uygulanabilirlik (SoA)', 'view', null, 'file'],
        '/compliance' => ['Mevzuat eşleme', 'view', null, 'scale'],
    ],
    'Risk' => [
        '/inventory' => ['Varlıklar', 'view', null, 'box'],
        '/risks'  => ['Riskler', 'view', 'risks', 'grid'],
    ],
    'Operasyon' => [
        '/incidents' => ['Olaylar', 'view', 'incidents', 'bolt'],
        '/suppliers' => ['Tedarikçiler', 'view', null, 'truck'],
        '/training'  => ['Eğitim', 'view', null, 'grad'],
    ],
    'Güvence' => [
        '/tests'   => ['Kontrol testleri', 'view', null, 'flask'],
        '/audits'  => ['İç denetimler', 'view', 'findings', 'clipboard'],
        '/reviews' => ['Yönetim gözden geçirme', 'view', null, 'board'],
    ],
    'İyileştirme' => [
        '/actions' => ['Aksiyonlar', 'view', 'overdue', 'target'],
    ],
    'Belgeler' => [
        '/documents' => ['Dokümanlar', 'view', null, 'folder'],
        '/evidence'  => ['Kanıtlar', 'view', null, 'clip'],
    ],
    'Raporlar' => [
        '/reports'            => ['Raporlar', 'view', null, 'chart'],
        '/reports/audit-pack' => ['Denetçi paketi', 'approve', null, 'package'],
    ],
    'Yönetim' => [
        '/users'        => ['Kullanıcılar', 'admin', null, 'users'],
        '/settings/api' => ['API anahtarları', 'admin', null, 'key'],
        '/settings'     => ['Ayarlar', 'admin', null, 'sliders'],
        '/admin/mail'      => ['E-posta', 'admin', null, 'mail'],
        '/admin/directory' => ['Dizin (LDAP)', 'admin', null, 'tree'],
        '/audit'        => ['Denetim izi', 'admin', null, 'history'],
    ],
];
$badges = [];
if ($me) {
    // Kenar çubuğu sayaçları: tek sorgu, ucuz.
    $b = Db::one(
        "SELECT (SELECT COUNT(*) FROM actions WHERE status IN ('open','in_progress') AND due_date < CURDATE()) AS overdue,
                (SELECT COUNT(*) FROM audit_findings WHERE status = 'open' AND type IN ('major_nc','minor_nc')) AS findings,
                (SELECT COUNT(*) FROM actions WHERE owner_user_id = ? AND status IN ('open','in_progress'))
                + (SELECT COUNT(*) FROM risks WHERE owner_user_id = ? AND status = 'treating') AS me,
                (SELECT COUNT(*) FROM risks WHERE status = 'open') AS risks,
                (SELECT COUNT(*) FROM incidents WHERE status IN ('new','triage')) AS incidents",
        [$me['id'], $me['id']]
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
if ($best === '' || $best === '/') {
    foreach (['/trainings' => '/training', '/people' => '/training', '/acks' => '/training'] as $pre => $to) {
        if (str_starts_with($path, $pre)) {
            $best = $to;
        }
    }
}
?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<title><?= e($title ?? 'Beyan') ?> · Beyan</title>
<script src="/assets/theme.js"></script>
<link rel="stylesheet" href="/assets/app.css">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<script src="/assets/app.js" defer></script>
</head>
<body>
<a class="skip" href="#icerik">İçeriğe geç</a>
<div class="shell<?= $me ? '' : ' no-side' ?>">
<?php if ($me): ?>
  <aside class="side" id="yan-menu">
    <a class="brand" href="/">
      <span class="brand-mark">B</span>
      <span class="brand-text"><b>Beyan</b><small><?= e(setting('org_name')) ?></small></span>
    </a>
    <nav class="side-nav" aria-label="Ana menü">
      <?php foreach ($groups as $g => $items):
        $visible = array_filter($items, static fn ($i) => Auth::can($i[1]));
        if (!$visible) continue; ?>
        <div class="side-group">
          <p class="side-title"><?= e($g) ?></p>
          <?php foreach ($visible as $href => [$label, $_, $badge, $ic]): $n = $badge ? ($badges[$badge] ?? 0) : 0; ?>
            <a href="<?= e($href) ?>"<?= $best === $href ? ' class="on" aria-current="page"' : '' ?>>
              <?= icon($ic) ?>
              <span class="lbl"><?= e($label) ?></span>
              <?php if ($n): ?><span class="side-badge<?= $badge === 'me' ? ' soft' : '' ?>"><?= $n ?></span><?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
    <p class="side-foot">ISO/IEC 27001:2022 · v<?= e(BEYAN_VERSION) ?></p>
  </aside>
  <button class="scrim" type="button" data-menu aria-label="Menüyü kapat" tabindex="-1"></button>
<?php endif; ?>
  <div class="main">
    <?php if ($me): ?>
    <header class="top">
      <button class="icon-btn menu-btn" type="button" data-menu aria-controls="yan-menu" aria-label="Menü"><?= icon('menu') ?></button>
      <form class="top-search" method="get" action="/search" role="search">
        <?= icon('search') ?>
        <input type="search" name="q" placeholder="Kontrol, aksiyon, doküman, bulgu ara…" aria-label="Ara" value="<?= e($path === '/search' ? query('q') : '') ?>">
      </form>
      <div class="top-right">
        <button class="icon-btn theme-btn" type="button" data-theme-toggle aria-label="Açık / koyu tema" title="Açık / koyu tema"><?= icon('moon', 'only-light') ?><?= icon('sun', 'only-dark') ?></button>
        <a class="who" href="/me/security" title="Hesap ve güvenlik">
          <span class="avatar"><?= e(initials($me['name'])) ?></span>
          <span class="who-text"><b><?= e($me['name']) ?></b><small><?= e(ROLES[$me['role']]) ?><?= (int) ($me['totp_enabled'] ?? 0) ? ' · 2FA' : '' ?></small></span>
        </a>
        <form method="post" action="/logout"><?= csrf_field() ?><button class="icon-btn" aria-label="Çıkış" title="Çıkış"><?= icon('logout') ?></button></form>
      </div>
    </header>
    <?php endif; ?>
    <main class="wrap" id="icerik">
      <?php foreach (take_flashes() as $f): ?>
        <div class="flash flash-<?= e($f['type']) ?>" role="status"><?= icon($f['type'] === 'ok' ? 'check' : 'alert') ?><span><?= e($f['message']) ?></span></div>
      <?php endforeach; ?>
      <?= $content ?>
    </main>
    <footer class="foot muted">Beyan <?= e(BEYAN_VERSION) ?> · ISO/IEC 27001:2022 BGYS uyum platformu · <?= e(setting('org_name')) ?></footer>
  </div>
</div>
</body>
</html>
