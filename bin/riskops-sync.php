<?php
declare(strict_types=1);

// Bağlı risklerin başlık/durumunu RiskOps'tan tazeler (beyan-riskops-sync.timer).

require __DIR__ . '/../src/bootstrap.php';

use Beyan\Riskops;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (!Riskops::enabled()) {
    echo "RiskOps yapılandırılmamış; atlanıyor.\n";
    exit(0);
}
$r = Riskops::syncAll();
echo "{$r['synced']} risk güncellendi.\n";
foreach ($r['errors'] as $err) {
    fwrite(STDERR, "HATA: $err\n");
}
exit($r['errors'] ? 1 : 0);
