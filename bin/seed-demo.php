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

echo "v$v2no taslağı hazırlandı.\n";

// ================================================================ v0.2: BGYS modülleri
$day = static fn (int $d): string => date('Y-m-d', strtotime(($d >= 0 ? '+' : '') . $d . ' days'));
$uid = static fn (string $k): int => (int) $users[$k]['id'];
$clid = array_column(Db::all('SELECT id, code FROM clauses'), 'id', 'code');

// ---------------------------------------------------------------- Maddeler 4–10
$editorId = $asUser('editor');
$clauseNotes = [
    '4.1'   => ['implemented', 'admin', 'Bağlam analizi (PESTLE + SWOT) yılda bir güncelleniyor; son güncelleme yönetim gözden geçirmesinde onaylandı.'],
    '4.2'   => ['implemented', 'admin', 'İlgili taraflar listesi: müşteriler, KVKK Kurumu, UDHB, sigorta, bulut tedarikçileri; beklentiler kayıt altında.'],
    '4.3'   => ['implemented', 'admin', 'Kapsam: İstanbul GM ve Gebze aktarma deposu; WMS, araç takip, e-posta, dosya paylaşımı.'],
    '4.4'   => ['implemented', 'admin', 'BGYS el kitabı süreç etkileşimlerini tanımlıyor.'],
    '5.1'   => ['implemented', 'admin', 'Genel müdür BGYS komitesine başkanlık ediyor; bütçe ve kaynak kararları tutanakta.'],
    '5.2'   => ['implemented', 'admin', 'POL-001 Bilgi Güvenliği Politikası yürürlükte.'],
    '5.3'   => ['implemented', 'admin', 'Roller ve sorumluluklar matrisi (RACI) yayımlandı.'],
    '6.1.1' => ['implemented', 'editor', 'Risk ve fırsatlar RiskOps üzerinden yönetiliyor.'],
    '6.1.2' => ['implemented', 'editor', 'Risk değerlendirme metodolojisi: 5x5 olasılık-etki; kabul kriteri yönetimce onaylı.'],
    '6.1.3' => ['implemented', 'editor', 'Risk işleme planı RiskOps üzerinde; SoA Beyan üzerinde yönetiliyor.'],
    '6.2'   => ['partial', 'admin', 'Hedefler belirlendi; ölçüm göstergelerinin yarısı henüz raporlanmıyor.'],
    '6.3'   => ['not_started', 'admin', ''],
    '7.1'   => ['implemented', 'admin', 'BGYS bütçesi 2026 planında ayrıldı.'],
    '7.2'   => ['partial', 'editor2', 'Yetkinlik matrisi var; eğitim kayıtları eksikti (bkz. iç denetim bulgusu).'],
    '7.3'   => ['implemented', 'editor2', 'Yıllık farkındalık eğitimi ve oltalama simülasyonu.'],
    '7.4'   => ['implemented', 'editor2', 'İletişim planı BGYS el kitabında.'],
    '7.5'   => ['implemented', 'editor', 'Doküman kaydı Beyan üzerinde; şablon, sürüm ve onay kuralları tanımlı.'],
    '8.1'   => ['implemented', 'editor', 'Değişiklik yönetimi ve tedarikçi süreçleri işletiliyor.'],
    '8.2'   => ['implemented', 'editor', 'Risk değerlendirmesi yılda bir ve büyük değişikliklerde yapılıyor.'],
    '8.3'   => ['implemented', 'editor', 'Risk işleme planı aksiyonları takip ediliyor.'],
    '9.1'   => ['partial', 'editor', 'Kontrol etkinlik testleri başladı; tüm kritik kontrollerde test planı yok.'],
    '9.2'   => ['implemented', 'admin', 'Yıllık iç denetim programı; denetçi bağımsızlığı kuralı tanımlı.'],
    '9.3'   => ['implemented', 'admin', 'Yılda bir yönetim gözden geçirmesi; girdiler 9.3.2 a–g.'],
    '10.1'  => ['implemented', 'editor', 'İyileştirme fırsatları aksiyon modülünde izleniyor.'],
    '10.2'  => ['implemented', 'editor', 'Uygunsuzluk ve düzeltici faaliyet prosedürü; kök neden analizi zorunlu.'],
];
foreach ($clauseNotes as $code => [$st, $owner, $note]) {
    if (!isset($clid[$code])) {
        fwrite(STDERR, "Uyarı: madde $code bulunamadı.\n");
        continue;
    }
    Beyan\Clauses::save(['id' => $clid[$code], 'code' => $code],
        ['status' => $st, 'owner_user_id' => (string) $uid($owner), 'notes' => $note], $editorId);
}

// ---------------------------------------------------------------- Dokümanlar
$docs = [
    ['POL-001', 'Bilgi Güvenliği Politikası', 'policy', '3.0', 'admin', 'internal', ['5.1'], ['5.2'], true],
    ['PRS-001', 'Erişim Yönetimi Prosedürü', 'procedure', '2.1', 'editor', 'internal', ['5.15', '5.16', '5.18', '8.2', '8.5'], [], true],
    ['PRS-002', 'Yedekleme ve Geri Dönüş Prosedürü', 'procedure', '1.4', 'editor', 'internal', ['8.13'], [], true],
    ['PRS-003', 'Bilgi Güvenliği Olay Yönetimi Prosedürü', 'procedure', '1.2', 'editor2', 'internal', ['5.24', '5.25', '5.26', '5.27', '5.28'], ['10.2'], true],
    ['PLN-001', 'İş Sürekliliği Planı', 'plan', '0.9', 'editor2', 'confidential', ['5.29', '5.30'], [], false],
    ['STD-001', 'Kriptografi Standardı', 'standard', '1.0', 'editor', 'internal', ['8.24'], [], true],
];
foreach ($docs as [$code, $title, $type, $ver, $owner, $class, $ctrls, $cls, $approve]) {
    Beyan\Documents::save(null, [
        'code' => $code, 'title' => $title, 'doc_type' => $type, 'version' => $ver, 'owner_user_id' => (string) $uid($owner),
        'classification' => $class, 'review_months' => '12', 'evidence_id' => $code === 'POL-001' ? (string) $policyId : '',
        'summary' => "$title — Örnek Lojistik A.Ş. demo dokümanı.",
        'controls' => array_map(static fn ($c) => (string) $cid[$c], $ctrls),
        'clauses' => array_map(static fn ($c) => (string) $clid[$c], array_values(array_filter($cls, static fn ($c) => isset($clid[$c])))),
    ], $uid('editor'));
    if ($approve) {
        Beyan\Documents::approve(Beyan\Documents::get($code), $uid($owner === 'approver' ? 'admin' : 'approver'));
    }
}
// PRS-002'nin gözden geçirme tarihi geçmiş (Orta bulgu)
Db::exec("UPDATE documents SET approved_on = ?, next_review = ? WHERE code = 'PRS-002'", [$day(-380), $day(-15)]);

// ---------------------------------------------------------------- Kontrol testleri
$plans = [
    '8.13' => [3, 'editor', 'Rastgele seçilen 3 sunucunun yedeği izole ortama geri yüklenir; geri dönüş süresi RTO ile karşılaştırılır.'],
    '5.15' => [6, 'editor2', 'WMS rol listesinden 15 kullanıcı seçilir; rol ataması onaylı erişim talebiyle karşılaştırılır.'],
    '5.18' => [6, 'editor2', 'Son 6 ayda ayrılan personelden 10 kişi seçilir; AD ve WMS hesaplarının ayrılış gününde kapatıldığı doğrulanır.'],
    '8.8'  => [3, 'editor', 'Son tarama raporunda kritik/yüksek zafiyetlerin kapatılma süreleri SLA ile karşılaştırılır.'],
    '8.7'  => [6, 'editor', 'EDR konsolundan ajanı çalışmayan uç nokta sayısı alınır; envanterle karşılaştırılır.'],
];
foreach ($plans as $code => [$freq, $tester, $method]) {
    Beyan\ControlTests::savePlan(['id' => $cid[$code], 'code' => $code],
        ['frequency_months' => (string) $freq, 'tester_user_id' => (string) $uid($tester), 'method' => $method], $uid('editor'));
}
$ctl = static fn (string $code): array => Db::one('SELECT * FROM controls WHERE code = ?', [$code]);
$backupEv = (string) $evIds['Yedekten geri dönüş testi raporu 2026-Q2'];
Beyan\ControlTests::record($ctl('8.13'), ['tested_on' => $day(-40), 'result' => 'effective', 'sample' => 'DB01, FS02, WMS-APP',
    'notes' => '3 sunucu da 4 saatlik RTO içinde geri yüklendi.', 'evidence_id' => $backupEv], $uid('editor'));
Beyan\ControlTests::record($ctl('8.8'), ['tested_on' => $day(-110), 'result' => 'effective', 'sample' => 'Ocak taraması',
    'notes' => 'Kritik zafiyetlerin tamamı 15 gün içinde kapatılmış.'], $uid('editor'));
Beyan\ControlTests::record($ctl('5.15'), ['tested_on' => $day(-20), 'result' => 'partially', 'sample' => '15/212 WMS kullanıcısı',
    'notes' => '2 kullanıcının depo yöneticisi rolü için onaylı talep kaydı bulunamadı.'], $uid('editor2'));
Beyan\ControlTests::record($ctl('5.18'), ['tested_on' => $day(-12), 'result' => 'ineffective', 'sample' => '10/27 ayrılan personel',
    'notes' => '4 eski çalışanın WMS hesabı ayrılıştan 30+ gün sonra hâlâ etkindi. AD hesapları kapatılmış.'], $uid('editor2'));
// 8.7: plan var, hiç test edilmedi.

// ---------------------------------------------------------------- İç denetim
$auditCode = Beyan\Audits::create([
    'title' => '2026 yıllık BGYS iç denetimi',
    'scope' => "4–10. maddeler ve Ek A'nın erişim, yedekleme, olay yönetimi kontrolleri; İstanbul GM ve Gebze deposu.",
    'criteria' => 'ISO/IEC 27001:2022, POL-001, PRS-001…003', 'lead_auditor_id' => (string) $uid('viewer'),
    'planned_start' => $day(-60), 'planned_end' => $day(-56),
], $uid('admin'));
Beyan\Audits::start(Beyan\Audits::get($auditCode));
$audit = Beyan\Audits::get($auditCode);
$fMajor = Beyan\Audits::addFinding($audit, ['type' => 'major_nc', 'control_id' => (string) $cid['5.18'],
    'title' => 'Ayrılan personelin uygulama erişimleri kapatılmıyor',
    'description' => "İK ayrılış listesi ile WMS kullanıcı listesi karşılaştırıldı: 27 ayrılan personelden 6'sının WMS hesabı etkin. PRS-001 madde 4.3 ihlali; sistematik."], $uid('admin'));
$fMinor = Beyan\Audits::addFinding($audit, ['type' => 'minor_nc', 'clause_id' => (string) $clid['7.2'],
    'title' => 'Yetkinlik kanıtları eksik',
    'description' => 'BT operasyon ekibinden 3 kişinin rolü için tanımlı eğitimlere ait kayıt bulunamadı.'], $uid('admin'));
Beyan\Audits::addFinding($audit, ['type' => 'observation', 'control_id' => (string) $cid['8.16'],
    'title' => 'SIEM alarm eşikleri belgelenmemiş', 'description' => 'Alarm kuralları çalışıyor ancak eşiklerin gerekçesi yazılı değil.'], $uid('admin'));
Beyan\Audits::addFinding($audit, ['type' => 'ofi', 'clause_id' => (string) $clid['6.2'],
    'title' => 'BGYS hedefleri için gösterge paneli', 'description' => 'Hedeflerin aylık izlenmesi tek panelde toplanabilir.'], $uid('admin'));
Beyan\Audits::complete(Beyan\Audits::get($auditCode),
    'BGYS genel olarak etkin. Erişim yönetiminde sistematik bir uygunsuzluk (büyük) ve yetkinlik kayıtlarında küçük bir uygunsuzluk tespit edildi.');
$findingId = static fn (string $code): int => (int) Db::value('SELECT id FROM audit_findings WHERE code = ?', [$code]);

// Küçük uygunsuzluk: aksiyon tamamlandı (editor2), doğrulandı (approver), bulgu kapatıldı.
$a = Beyan\Actions::create(['title' => "$fMinor: eğitim kayıtlarının tamamlanması", 'source' => 'audit', 'priority' => 'medium',
    'finding_id' => (string) $findingId($fMinor), 'clause_id' => (string) $clid['7.2'], 'owner_user_id' => (string) $uid('editor2'),
    'due_date' => $day(-10), 'root_cause' => 'Eğitim kayıtları e-posta ile toplanıyordu; merkezi kayıt yoktu.',
    'description' => 'Eksik eğitim kayıtlarını tamamla, kayıtları İK sisteminde merkezileştir.'], $uid('editor'));
Beyan\Actions::start(Beyan\Actions::get($a));
Beyan\Actions::complete(Beyan\Actions::get($a), 'Eksik 3 kişinin eğitimleri tamamlandı; sertifikalar İK sistemine yüklendi.', $uid('editor2'));
Beyan\Actions::verify(Beyan\Actions::get($a), 'İK sisteminde BT operasyon ekibinin tamamının eğitim kaydı görüldü.', $uid('approver'));
Beyan\Audits::closeFinding(Beyan\Audits::finding($fMinor), $uid('approver'));

// Büyük uygunsuzluk: aksiyon sürüyor; bulgu açık kalır (hazırlık skorunda ceza ve engelleyici).
$a = Beyan\Actions::create(['title' => "$fMajor: ayrılış sürecine uygulama hesaplarının eklenmesi", 'source' => 'audit', 'priority' => 'high',
    'finding_id' => (string) $findingId($fMajor), 'control_id' => (string) $cid['5.18'], 'owner_user_id' => (string) $uid('editor'),
    'due_date' => $day(20), 'root_cause' => 'Ayrılış iş akışı yalnızca AD hesabını tetikliyor; WMS yerel kullanıcı veritabanı kullanıyor.',
    'description' => 'WMS uygulamasını AD ile tek oturum açmaya bağla ya da ayrılış iş akışına WMS adımı ekle; mevcut 6 hesabı kapat.'], $uid('editor'));
Beyan\Actions::start(Beyan\Actions::get($a));

// ---------------------------------------------------------------- Diğer aksiyonlar
Beyan\Actions::create(['title' => 'A.5.6: özel ilgi gruplarına üyelik', 'source' => 'gap', 'priority' => 'high', 'control_id' => (string) $cid['5.6'],
    'owner_user_id' => (string) $uid('admin'), 'due_date' => $day(-5), 'description' => 'Sektörel ISAC ve USOM üyeliklerini başlat.'], $uid('editor'));
$a = Beyan\Actions::create(['title' => 'A.8.24: araç takip API trafiğinde TLS zorunluluğu', 'source' => 'risk', 'priority' => 'high',
    'control_id' => (string) $cid['8.24'], 'risk_code' => 'RISK-2026-0007', 'owner_user_id' => (string) $uid('editor2'),
    'due_date' => $day(15), 'description' => 'Tedarikçiyle HTTP uç noktasının kapatılması.'], $uid('editor'));
Beyan\Actions::start(Beyan\Actions::get($a));
$a = Beyan\Actions::create(['title' => 'A.7.4: ofis katı kamera kapsamının genişletilmesi', 'source' => 'gap', 'priority' => 'medium',
    'control_id' => (string) $cid['7.4'], 'owner_user_id' => (string) $uid('editor2'), 'due_date' => $day(5),
    'description' => '2 ek kamera, kayıt süresi 30 gün.'], $uid('editor'));
Beyan\Actions::start(Beyan\Actions::get($a));
Beyan\Actions::complete(Beyan\Actions::get($a), 'Kameralar takıldı; kayıt sunucusu 30 gün saklayacak şekilde ayarlandı.', $uid('editor2'));
$a = Beyan\Actions::create(['title' => 'Eski FTP sunucusunun kapatılması', 'source' => 'other', 'priority' => 'low',
    'owner_user_id' => (string) $uid('editor'), 'due_date' => $day(30)], $uid('editor'));
Beyan\Actions::cancel(Beyan\Actions::get($a), 'Sunucu tedarikçi değişikliğiyle zaten devreden çıktı.');

// ---------------------------------------------------------------- Yönetimin gözden geçirmesi
$rc = Beyan\Reviews::create(['title' => '2026 BGYS yönetim gözden geçirmesi', 'held_on' => $day(-30),
    'chair_user_id' => (string) $uid('admin'),
    'attendees' => "Deniz Yılmaz (Genel Müdür, başkan)\nMehmet Demir (BGYS Yöneticisi)\nAyşe Kaya (BT Müdürü)\nZeynep Arslan (Operasyon)"], $uid('admin'));
$r = Beyan\Reviews::get($rc);
Beyan\Reviews::save($r, [
    'attendees' => $r['attendees'], 'in_prev_actions' => $r['in_prev_actions'], 'in_performance' => $r['in_performance'],
    'in_context_changes' => 'Yeni Gebze deposu devreye girdi; iki büyük e-ticaret müşterisi güvenlik denetim hakkı talep ediyor.',
    'in_party_needs' => 'Müşteriler ISO 27001 sertifikası ve yıllık sızma testi raporu bekliyor; KVKK yeni yönetmeliği izleniyor.',
    'in_party_feedback' => 'Bir müşteri tedarikçi değerlendirme anketinde erişim yönetimini “iyileştirilmeli” olarak işaretledi.',
    'in_risk_treatment' => '23 riskten 18 tanesi kabul edilebilir seviyede; RISK-2026-0007 ve RISK-2026-0001 için işleme sürüyor.',
    'in_improvement' => 'Erişim yönetiminde tek oturum açma; hedef göstergeleri için tek panel.',
    'decisions' => "1. WMS için tek oturum açma projesine 2026 Q4 bütçesi ayrıldı.\n2. Belgelendirme denetimi 2027 Q1 hedefleniyor.\n3. BGYS hedefleri aylık raporlanacak.",
]);
Beyan\Reviews::close(Beyan\Reviews::get($rc));
Beyan\Actions::create(['title' => "$rc: WMS tek oturum açma projesinin başlatılması", 'source' => 'review', 'priority' => 'high',
    'review_id' => (string) $r['id'], 'control_id' => (string) $cid['5.17'], 'owner_user_id' => (string) $uid('editor'),
    'due_date' => $day(75)], $uid('admin'));

Auth::actAs(null);
echo "BGYS modülleri: " . count($clauseNotes) . " madde, " . count($docs) . " doküman, " . count($plans) . " test planı, $auditCode, $rc.\n\n";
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
