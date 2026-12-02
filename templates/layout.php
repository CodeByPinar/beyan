<?php
use Beyan\Auth;
$me = Auth::user();
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$nav = [
    '/'         => ['Panel', 'view'],
    '/controls' => ['Kontroller', 'view'],
    '/soa'      => ['SoA sürümleri', 'view'],
    '/evidence' => ['Kanıtlar', 'view'],
    '/users'    => ['Kullanıcılar', 'admin'],
    '/audit'    => ['Denetim izi', 'admin'],
    '/settings' => ['Ayarlar', 'admin'],
];
$active = static fn (string $href): bool => $href === '/' ? $path === '/' : str_starts_with($path, $href);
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
<header class="top">
  <a class="brand" href="/"><span class="brand-mark">B</span> Beyan</a>
  <?php if ($me): ?>
  <nav class="nav">
    <?php foreach ($nav as $href => [$label, $ability]): if (!Auth::can($ability)) continue; ?>
      <a href="<?= e($href) ?>"<?= $active($href) ? ' class="on" aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="who">
    <span><?= e($me['name']) ?> <small class="muted">· <?= e(ROLES[$me['role']]) ?></small></span>
    <form method="post" action="/logout"><?= csrf_field() ?><button class="btn-link">Çıkış</button></form>
  </div>
  <?php endif; ?>
</header>
<main class="wrap">
  <?php foreach (take_flashes() as $f): ?>
    <div class="flash flash-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div>
  <?php endforeach; ?>
  <?= $content ?>
</main>
<footer class="foot muted">Beyan <?= e(BEYAN_VERSION) ?> · ISO/IEC 27001:2022 Uygulanabilirlik Bildirgesi yöneticisi · <?= e(setting('org_name')) ?></footer>
</body>
</html>
