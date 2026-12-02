<?php
declare(strict_types=1);

// Günlük kanıt süresi denetimi (systemd: beyan-evidence-check.timer).
// Süresi dolmuş ya da uyarı penceresinde olan, uygulanabilir kontrollere
// bağlı kanıtları listeler. Çıktı journald'a gider; notify_email
// ayarlıysa ayrıca e-posta gönderilir.

require __DIR__ . '/../src/bootstrap.php';

use Beyan\Config;
use Beyan\Db;
use Beyan\Soa;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$v = Soa::workingVersion();
if (!$v) {
    echo "SoA sürümü yok, denetlenecek kanıt yok.\n";
    exit(0);
}
$days = (int) setting('evidence_warn_days', '30');
$rows = Db::all(
    "SELECT ev.id, ev.title, ev.valid_until, GROUP_CONCAT(c.code ORDER BY c.sort_key SEPARATOR ', ') AS controls,
            GROUP_CONCAT(DISTINCT u.email SEPARATOR ', ') AS owners
       FROM evidence ev
       JOIN evidence_control ec ON ec.evidence_id = ev.id
       JOIN controls c ON c.id = ec.control_id
       JOIN soa_entries e ON e.control_id = c.id AND e.soa_version_id = ? AND e.applicable = 1
  LEFT JOIN users u ON u.id = e.owner_user_id
      WHERE ev.deleted_at IS NULL AND ev.valid_until IS NOT NULL
        AND ev.valid_until <= CURDATE() + INTERVAL ? DAY
   GROUP BY ev.id ORDER BY ev.valid_until",
    [$v['id'], $days]
);

if (!$rows) {
    echo "Süresi yaklaşan kanıt yok (pencere: $days gün).\n";
    exit(0);
}

$lines = [];
foreach ($rows as $r) {
    $state = $r['valid_until'] < date('Y-m-d') ? 'SÜRESİ DOLDU' : 'yaklaşıyor';
    $lines[] = sprintf('[%s] %s — %s · kontroller: %s · sorumlular: %s',
        $r['valid_until'], $state, $r['title'], $r['controls'], $r['owners'] ?: '—');
}
echo implode("\n", $lines), "\n";

$to = (string) Config::get('notify_email', '');
if ($to !== '') {
    $subject = '=?UTF-8?B?' . base64_encode('[Beyan] ' . count($rows) . ' kanıtın süresi doluyor') . '?=';
    $ok = mail($to, $subject, implode("\n", $lines), "Content-Type: text/plain; charset=UTF-8\r\n");
    echo $ok ? "E-posta gönderildi: $to\n" : "E-posta gönderilemedi (sunucuda MTA kurulu mu?).\n";
}
