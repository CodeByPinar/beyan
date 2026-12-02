<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Beyan') ?> · <?= e(setting('org_name')) ?></title>
<link rel="stylesheet" href="/assets/print.css">
<script src="/assets/app.js" defer></script>
</head>
<body>
<div class="toolbar no-print">
  <a href="<?= e($back ?? '/soa') ?>">← Geri</a>
  <button type="button" data-print>Yazdır / PDF</button>
</div>
<?= $content ?>
</body>
</html>
