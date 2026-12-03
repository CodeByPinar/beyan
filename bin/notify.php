<?php
declare(strict_types=1);

// E-posta bildirimleri.
//   php bin/notify.php --daily            kişisel günlük özet (yaklaşan/geciken işler) kuyruğa
//   php bin/notify.php --weekly [--force] haftalık yönetim özeti (yalnızca pazartesi; --force ile her gün)
//   php bin/notify.php --flush [--limit=N] kuyruktaki iletileri gönder
// systemd: beyan-notify.timer (07:30, --daily --weekly) ve beyan-mail.timer (2 dk, --flush).

require __DIR__ . '/../src/bootstrap.php';

use Beyan\Mailer;
use Beyan\Notify;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$args = array_slice($argv, 1);
if (!$args) {
    fwrite(STDERR, "Kullanım: notify.php --daily | --weekly [--force] | --flush [--limit=N]\n");
    exit(2);
}
$limit = 50;
foreach ($args as $a) {
    if (str_starts_with($a, '--limit=')) {
        $limit = max(1, min(500, (int) substr($a, 8)));
    }
}
$rc = 0;
if (in_array('--daily', $args, true)) {
    echo 'Günlük özet: ' . Notify::daily() . " ileti kuyruğa alındı\n";
}
if (in_array('--weekly', $args, true)) {
    echo 'Haftalık özet: ' . Notify::weekly(in_array('--force', $args, true)) . " ileti kuyruğa alındı\n";
}
if (in_array('--flush', $args, true)) {
    $r = Notify::flush($limit);
    if (!empty($r['skipped'])) {
        echo "Gönderim kapalı (mail.transport = " . Mailer::transport() . "); kuyruk bekliyor.\n";
    } else {
        echo "Gönderildi: {$r['sent']}, başarısız: {$r['failed']}\n";
        $rc = $r['failed'] > 0 && $r['sent'] === 0 ? 1 : 0;
    }
}
exit($rc);
