<?php
declare(strict_types=1);

// DEMO verisi: hayali "Örnek Lojistik A.Ş." için onaylı v1 ve üzerinde
// çalışılan v2 taslağı. v2'ye denetçinin yakalayacağı türden kasıtlı
// tutarsızlıklar konmuştur (panelde "Tutarlılık denetimi").
//
// Kullanım: php bin/seed-demo.php
// GÜVENLİK: Veritabanında kullanıcı varsa çalışmaz. Demo parolası herkesçe
// bilinir; bu betik yalnızca deneme/sunum kurulumları içindir.

require __DIR__ . '/../src/bootstrap.php';

use Beyan\Auth;
use Beyan\Config;
use Beyan\Db;
use Beyan\Soa;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if ((int) Db::value('SELECT COUNT(*) FROM users') > 0) {
    fwrite(STDERR, "Veritabanında kullanıcı var; demo verisi yalnızca boş kuruluma yüklenir.\n");
    exit(1);
}

const DEMO_PASSWORD = 'demo-parola-2026';

$users = [];
foreach ([
    ['admin@ornek-lojistik.test',  'Deniz Yılmaz',  'admin'],
    ['ayse@ornek-lojistik.test',   'Ayşe Kaya',     'editor'],
    ['mehmet@ornek-lojistik.test', 'Mehmet Demir',  'approver'],
    ['zeynep@ornek-lojistik.test', 'Zeynep Arslan', 'editor'],
    ['denetci@ornek-lojistik.test','Can Öztürk',    'viewer'],
] as [$email, $name, $role]) {
    $users[$role === 'editor' && isset($users['editor']) ? 'editor2' : $role] = [
        'id' => Db::insert('INSERT INTO users (email, name, role, password_hash) VALUES (?, ?, ?, ?)',
            [$email, $name, $role, password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT)]),
        'email' => $email, 'name' => $name, 'role' => $role,
    ];
}
Db::exec("REPLACE INTO settings (k, v) VALUES ('org_name', 'Örnek Lojistik A.Ş.')");

$asUser = static function (string $key) use ($users): int {
    Auth::actAs($users[$key]);
    return (int) $users[$key]['id'];
};

$controls = Db::all('SELECT id, code, theme FROM controls ORDER BY sort_key');
$cid = array_column($controls, 'id', 'code');

// ---------------------------------------------------------------- Risk bağlantıları
$editorId = $asUser('editor');
$risks = [
    ['RISK-2026-0001', 'Depo yönetim sistemine yetkisiz erişim', ['5.15', '5.18', '8.2', '8.5']],
    ['RISK-2026-0003', 'Fidye yazılımı nedeniyle sevkiyat verisinin kaybı', ['8.7', '8.13', '5.30']],
    ['RISK-2026-0005', 'Yamasız sınır cihazlarının istismarı', ['8.8', '8.20']],
    ['RISK-2026-0007', 'Araç takip verisinin şifresiz aktarımı', ['8.24', '8.21']],
    ['RISK-2026-0011', 'Kritik bulut tedarikçisinin uzun süreli kesintisi', ['5.19', '5.23', '8.14']],
];
foreach ($risks as [$code, $title, $codes]) {
    foreach ($codes as $c) {
        Db::exec('INSERT INTO control_risk_links (control_id, risk_code, risk_title, linked_by) VALUES (?, ?, ?, ?)',
            [$cid[$c], $code, $title, $editorId]);
    }
}

// ---------------------------------------------------------------- v1 (onaylanacak)
$excluded = [
    '8.4'  => 'Kurum içinde yazılım geliştirilmiyor; kaynak kod barındırılmıyor. Kullanılan tüm uygulamalar hazır paket ya da SaaS.',
    '8.25' => 'Kurum yazılım geliştirmiyor. Tedarik edilen yazılımların güvenliği 5.19–5.22 ve 8.30 kapsamında değil, sözleşme gereklilikleriyle ele alınıyor.',
    '8.28' => 'Kurum içinde kod yazılmıyor.',
    '8.29' => 'Kurum içinde geliştirme yapılmıyor; kabul testleri tedarikçi sorumluluğunda ve sözleşmeyle güvence altında.',
    '8.30' => 'Dış kaynaklı yazılım geliştirme yaptırılmıyor; hazır ürün lisanslanıyor.',
    '8.31' => 'Geliştirme ve test ortamı bulunmuyor.',
    '8.33' => 'Test ortamı ve test verisi bulunmuyor.',
    '8.11' => 'Üretim verisi test ya da analiz amacıyla kopyalanmıyor; maskeleme gerektiren bir işleme yok.',
];
$owners = ['admin', 'editor', 'editor2', 'approver'];
$legal = ['5.31', '5.32', '5.33', '5.34', '6.2', '6.4', '6.6'];
$contract = ['5.19', '5.20', '5.21', '5.22', '5.23', '6.6', '7.13'];
$partial = ['5.7', '5.21', '5.23', '6.7', '7.4', '8.12', '8.16', '8.23'];
$notStarted = ['5.6', '8.9'];

$v1no = Soa::createDraft($editorId);
$v1 = Soa::version($v1no);
Db::exec('UPDATE soa_versions SET scope_text = ? WHERE id = ?', [
    "Örnek Lojistik A.Ş. İstanbul genel müdürlüğü ve Gebze aktarma deposu; depo yönetim sistemi (WMS), araç takip platformu, "
    . "kurumsal e-posta ve bulut dosya paylaşımı ile bunları destekleyen BT altyapısı ve personel.",
    $v1['id'],
]);

foreach ($controls as $i => $c) {
    $code = $c['code'];
    if (isset($excluded[$code])) {
        $in = ['applicable' => '0', 'justification' => $excluded[$code], 'owner_user_id' => (string) $users['admin']['id']];
    } else {
        $status = in_array($code, $partial, true) ? 'partial' : (in_array($code, $notStarted, true) ? 'not_started' : 'implemented');
        $in = [
            'applicable'      => '1',
            'impl_status'     => $status,
            'owner_user_id'   => (string) $users[$owners[$i % count($owners)]]['id'],
            'target_date'     => $status === 'implemented' ? '' : date('Y-m-d', strtotime('+' . (60 + $i) . ' days')),
            'reason_legal'    => in_array($code, $legal, true) ? '1' : '',
            'reason_contract' => in_array($code, $contract, true) ? '1' : '',
            'reason_business' => '1',
            'justification'   => justification($code, $c['theme']),
        ];
    }
    Soa::saveEntry((int) $v1['id'], (int) $c['id'], $in, $editorId);
}

Soa::submit(Soa::version($v1no), $editorId);
$approverId = $asUser('approver');
Soa::approve(Soa::version($v1no), $approverId);
echo "v$v1no onaylandı.\n";

// ---------------------------------------------------------------- Kanıtlar
$dir = rtrim((string) Config::get('evidence_dir'), '/\\');
if (!is_dir($dir)) {
    mkdir($dir, 0750, true);
}
$evidence = [
    ['BGYS politika ve prosedür seti 2026', 'bgys-politika-seti-2026.txt', '+300 days', null],
    ['Yedekten geri dönüş testi raporu 2026-Q2', 'yedek-geri-donus-testi-2026q2.txt', '-12 days', ['8.13', '5.30']],
    ['Dış sızma testi raporu', 'sizma-testi-raporu.txt', '+20 days', ['8.8', '8.20']],
    ['Farkındalık eğitimi katılım listesi', 'farkindalik-egitimi-katilim.csv', '+200 days', ['6.3']],
    ['Kartlı geçiş sistemi erişim kayıtları', 'kartli-gecis-kayitlari.csv', null, ['7.2']],
];
$evIds = [];
$editorId = $asUser('editor');
foreach ($evidence as [$title, $file, $valid, $codes]) {
    $body = "DEMO KANITI — Örnek Lojistik A.Ş.\n$title\nBu dosya Beyan demo verisidir.\n";
    $stored = bin2hex(random_bytes(32));
    file_put_contents("$dir/$stored", $body);
    $mime = str_ends_with($file, '.csv') ? 'text/csv' : 'text/plain';
    $evIds[$title] = Db::insert(
        'INSERT INTO evidence (title, original_name, stored_name, mime, size_bytes, sha256, valid_until, uploaded_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$title, $file, $stored, $mime, strlen($body), hash('sha256', $body),
         $valid ? date('Y-m-d', strtotime($valid)) : null, $editorId]
    );
    foreach ($codes ?? [] as $code) {
        Db::exec('INSERT INTO evidence_control (evidence_id, control_id) VALUES (?, ?)', [$evIds[$title], $cid[$code]]);
    }
}
// Politika seti, uygulanmış kontrollerin çoğunun kanıtı; 8.15 ve 7.4 kasıtlı olarak dışarıda.
$policyId = $evIds['BGYS politika ve prosedür seti 2026'];
foreach ($controls as $c) {
    if (!isset($excluded[$c['code']]) && !in_array($c['code'], ['8.15', '7.7', '8.13', '8.8', '8.20', '5.30', '6.3', '7.2'], true)) {
        Db::exec('INSERT IGNORE INTO evidence_control (evidence_id, control_id) VALUES (?, ?)', [$policyId, $c['id']]);
    }
}

// ---------------------------------------------------------------- v2 taslağı (kasıtlı tutarsızlıklarla)
$editor2Id = $asUser('editor2');
$v2no = Soa::createDraft($editor2Id);
$v2 = Soa::version($v2no);
$edit = static function (string $code, array $changes) use ($v2, $cid, $editor2Id): void {
    $cur = Soa::entry((int) $v2['id'], $cid[$code]);
    $in = [
        'applicable'      => $cur['applicable'] === null ? '' : (string) $cur['applicable'],
        'impl_status'     => (string) $cur['impl_status'],
        'owner_user_id'   => (string) $cur['owner_user_id'],
        'target_date'     => (string) $cur['target_date'],
        'reason_legal'    => (string) $cur['reason_legal'],
        'reason_contract' => (string) $cur['reason_contract'],
        'reason_business' => (string) $cur['reason_business'],
        'justification'   => (string) $cur['justification'],
    ];
    Soa::saveEntry((int) $v2['id'], $cid[$code], array_merge($in, $changes), $editor2Id);
};

// Kritik: 8.24 hariç tutuldu, ama RISK-2026-0007 ona dayanıyor.
$edit('8.24', ['applicable' => '0',
    'justification' => 'Araç takip platformu tedarikçi tarafından yönetiliyor; şifreleme tedarikçinin sorumluluğunda.']);
// (8.15 ve 7.7 "uygulandı" ama kanıtsız: politika setinden kasıtlı ayrık → Yüksek bulgu.)
// Sürüm farkında görünsün: 8.16 kısmen → uygulandı.
$edit('8.16', ['impl_status' => 'implemented', 'target_date' => '',
    'justification' => 'SIEM devreye alındı; kritik sunucuların günlükleri merkezi olarak izleniyor.']);
// Yüksek: hedef tarihi geçmiş.
$edit('5.6', ['target_date' => date('Y-m-d', strtotime('-9 days'))]);
// Düşük: sorumlu atanmamış.
$edit('7.4', ['owner_user_id' => '']);
// Karar bekleyen: 5.7 yeniden değerlendiriliyor.
$edit('5.7', ['applicable' => '', 'justification' => '']);

Auth::actAs(null);
echo "v$v2no taslağı hazırlandı.\n\n";
echo "Demo kullanıcıları (parola: " . DEMO_PASSWORD . "):\n";
foreach ($users as $u) {
    printf("  %-30s %s\n", $u['email'], ROLES[$u['role']]);
}

function justification(string $code, string $theme): string
{
    $specific = [
        '5.1'  => 'Yönetim kurulu onaylı bilgi güvenliği politikası yılda bir gözden geçiriliyor.',
        '5.7'  => 'Sektörel tehdit bültenleri ve USOM bildirimleri takip ediliyor; değerlendirme süreci olgunlaştırılıyor.',
        '5.15' => 'WMS ve araç takip platformuna erişim rol tabanlı; erişim talepleri yönetici onayıyla açılıyor.',
        '5.23' => 'Bulut dosya paylaşımı ve e-posta SaaS olarak alınıyor; tedarikçi güvence raporları yıllık inceleniyor.',
        '5.31' => 'Taşımacılık mevzuatı, KVKK ve müşteri sözleşmelerindeki güvenlik yükümlülükleri envanterde izleniyor.',
        '5.34' => 'Sürücü ve alıcı kişisel verileri işleniyor; KVKK kapsamında aydınlatma, VERBİS ve saklama-imha politikası mevcut.',
        '6.7'  => 'Ofis personeli haftada iki gün uzaktan çalışıyor; VPN ve yönetilen cihaz zorunluluğu kısmen uygulanıyor.',
        '7.4'  => 'Depo çevresi kamerayla izleniyor; ofis katı için izleme kapsamı genişletiliyor.',
        '8.7'  => 'Tüm uç noktalarda merkezi yönetilen EDR çözümü kullanılıyor.',
        '8.8'  => 'Aylık zafiyet taraması ve yıllık dış sızma testi yapılıyor; kritik bulgular 15 günde kapatılıyor.',
        '8.13' => 'Günlük artımlı, haftalık tam yedek; bir kopya değiştirilemez (immutable) depolamada tutuluyor.',
        '8.16' => 'Kritik sunucuların günlükleri toplanıyor; merkezi izleme (SIEM) devreye alma aşamasında.',
        '8.20' => 'Ağ VLAN ile bölümlendirilmiş; sınır güvenlik duvarı kuralları üç ayda bir gözden geçiriliyor.',
        '8.24' => 'Araç takip verisi TLS 1.2+ ile aktarılıyor; dizüstü bilgisayarlarda tam disk şifreleme zorunlu.',
    ];
    if (isset($specific[$code])) {
        return $specific[$code];
    }
    return match ($theme) {
        'org'      => 'Risk değerlendirmesi ve iş gereksinimleri doğrultusunda uygulanıyor; ilgili prosedür BGYS politika setinde tanımlı.',
        'people'   => 'Tüm personel ve sözleşmeli çalışanlar için İK süreçleriyle birlikte uygulanıyor.',
        'physical' => 'Genel müdürlük ve Gebze deposunda fiziksel güvenlik prosedürü kapsamında uygulanıyor.',
        default    => 'BT altyapısında teknik standartlar ve yapılandırma kılavuzlarıyla uygulanıyor.',
    };
}
