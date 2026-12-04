<?php
declare(strict_types=1);

// Entegrasyon testleri — GERÇEK bir MariaDB'ye karşı çalışır ve test
// veritabanını SIFIRLAR. Asla üretim veritabanına yöneltmeyin.
//
//   BEYAN_CONFIG=tests/config.test.php php tests/run.php
//
// Testler uygulama hesabıyla (beyan_app) çalışır; böylece kuralların
// yalnızca uygulama kodunda değil, veritabanında da geçerli olduğu
// doğrulanır.

require __DIR__ . '/../src/bootstrap.php';

use Beyan\Actions;
use Beyan\Audits;
use Beyan\Auth;
use Beyan\Consistency;
use Beyan\ControlTests;
use Beyan\Csv;
use Beyan\Db;
use Beyan\Documents;
use Beyan\Reviews;
use Beyan\Seq;
use Beyan\Soa;
use Beyan\Totp;

if (!str_contains((string) Beyan\Config::get('db.dsn'), 'test')) {
    fwrite(STDERR, "Güvenlik: test veritabanı adında 'test' geçmeli.\n");
    exit(2);
}

$passed = 0;
$failed = 0;
function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "  \033[32m✓\033[0m $name\n";
    } catch (\Throwable $e) {
        $failed++;
        echo "  \033[31m✗\033[0m $name\n      " . get_class($e) . ': ' . $e->getMessage() . "\n";
    }
}
function ok(bool $cond, string $msg = 'beklenen koşul sağlanmadı'): void
{
    if (!$cond) {
        throw new \RuntimeException($msg);
    }
}
function throws(callable $fn, string $contains = ''): void
{
    try {
        $fn();
    } catch (\Throwable $e) {
        if ($contains !== '' && !str_contains($e->getMessage(), $contains)) {
            throw new \RuntimeException("Hata bekleniyordu ama mesaj farklı: {$e->getMessage()}");
        }
        return;
    }
    throw new \RuntimeException('Hata bekleniyordu, oluşmadı.' . ($contains ? " ($contains)" : ''));
}

// ------------------------------------------------------------------ Sıfırla ve kur
echo "Test veritabanı sıfırlanıyor…\n";
$mig = Db::connect('db_migrate');
$mig->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($mig->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
    $mig->exec("DROP TABLE `$t`");
}
$mig->exec('SET FOREIGN_KEY_CHECKS = 1');
passthru(PHP_BINARY . ' ' . escapeshellarg(__DIR__ . '/../bin/migrate.php'), $code);
ok($code === 0, 'migration başarısız');

$mk = static fn (string $email, string $role): array => [
    'id' => Db::insert('INSERT INTO users (email, name, role, password_hash) VALUES (?, ?, ?, ?)',
        [$email, ucfirst(strtok($email, '@')), $role, password_hash('x', PASSWORD_DEFAULT)]),
    'email' => $email, 'name' => $email, 'role' => $role,
];
$editor = $mk('editor@test.local', 'editor');
$approver = $mk('approver@test.local', 'approver');
Auth::actAs($editor);

$fillAll = static function (int $versionId) use ($editor): void {
    foreach (Db::all('SELECT id, code FROM controls') as $c) {
        $excluded = $c['code'] === '8.30';
        Soa::saveEntry($versionId, (int) $c['id'], $excluded
            ? ['applicable' => '0', 'justification' => 'Dış kaynaklı geliştirme yok.']
            : ['applicable' => '1', 'impl_status' => 'implemented', 'reason_business' => '1',
               'owner_user_id' => (string) $editor['id'], 'justification' => 'Uygulanıyor.'],
            (int) $editor['id']);
    }
};

echo "\nŞema ve seed\n";
test('93 kontrol yüklü', fn () => ok((int) Db::value('SELECT COUNT(*) FROM controls') === 93));
test('tema dağılımı 37/8/14/34', function () {
    $c = array_column(Db::all('SELECT theme, COUNT(*) n FROM controls GROUP BY theme'), 'n', 'theme');
    ok([(int) $c['org'], (int) $c['people'], (int) $c['physical'], (int) $c['tech']] === [37, 8, 14, 34]);
});
test('migration tekrar çalıştırılabilir', function () {
    exec(PHP_BINARY . ' ' . escapeshellarg(__DIR__ . '/../bin/migrate.php'), $out, $code);
    ok($code === 0 && str_contains(implode("\n", $out), 'güncel'));
});

echo "\nSürüm yaşam döngüsü\n";
$v1no = Soa::createDraft((int) $editor['id']);
$v1 = Soa::version($v1no);
test('ilk taslak 93 boş kayıtla açılır', fn () => ok((int) Db::value('SELECT COUNT(*) FROM soa_entries WHERE soa_version_id = ? AND applicable IS NULL', [$v1['id']]) === 93));
test('aynı anda ikinci açık sürüm açılamaz (UNIQUE open_flag)', fn () => throws(fn () => Soa::createDraft((int) $editor['id'])));
test('eksik kayıtla onaya sunulamaz', fn () => throws(fn () => Soa::submit($v1, (int) $editor['id']), 'eksik'));
test('hariç kontrole uygulama durumu yazılamaz (CHECK)', fn () => throws(fn () => Db::exec(
    "UPDATE soa_entries SET applicable = 0, impl_status = 'implemented' WHERE soa_version_id = ? LIMIT 1", [$v1['id']])));

$fillAll((int) $v1['id']);
test('eksik kayıt kalmadı', fn () => ok(Soa::incompleteCount((int) $v1['id']) === 0));
Soa::submit(Soa::version($v1no), (int) $editor['id']);
test('incelemedeki sürümün kaydı değiştirilemez (tetikleyici)', fn () => throws(fn () => Db::exec(
    'UPDATE soa_entries SET justification = ? WHERE soa_version_id = ?', ['x', $v1['id']]), 'değiştirilemez'));
test('görevler ayrılığı: sunan kişi onaylayamaz', fn () => throws(fn () => Soa::approve(Soa::version($v1no), (int) $editor['id']), 'Görevler ayrılığı'));

Auth::actAs($approver);
$hash = Soa::approve(Soa::version($v1no), (int) $approver['id']);
$v1 = Soa::version($v1no);
test('onaylandı ve özet kaydedildi', fn () => ok($v1['status'] === 'approved' && $v1['content_sha256'] === $hash));
test('özet kanonik JSON\'un SHA-256\'sı', fn () => ok(hash('sha256', Soa::canonicalContent((int) $v1['id'])) === $hash));

echo "\nDeğiştirilemezlik (uygulama hesabıyla, kod atlanarak)\n";
test('onaylı kayıt UPDATE edilemez', fn () => throws(fn () => Db::exec(
    "UPDATE soa_entries SET applicable = 0, impl_status = NULL, reason_business = 0 WHERE soa_version_id = ?", [$v1['id']]), 'değiştirilemez'));
test('onaylı kayıt DELETE edilemez', fn () => throws(fn () => Db::exec('DELETE FROM soa_entries WHERE soa_version_id = ?', [$v1['id']])));
test('onaylı sürüme kayıt eklenemez', fn () => throws(fn () => Db::exec(
    'INSERT INTO soa_entries (soa_version_id, control_id) VALUES (?, 1)', [$v1['id']])));
test('onaylı sürümün kapsamı değiştirilemez', fn () => throws(fn () => Db::exec(
    'UPDATE soa_versions SET scope_text = ? WHERE id = ?', ['başka', $v1['id']]), 'Onaylanmış'));
test('onaylı sürümün özeti değiştirilemez', fn () => throws(fn () => Db::exec(
    'UPDATE soa_versions SET content_sha256 = ? WHERE id = ?', [str_repeat('0', 64), $v1['id']])));
test('onaylı sürüm taslağa döndürülemez', fn () => throws(fn () => Db::exec(
    "UPDATE soa_versions SET status = 'draft' WHERE id = ?", [$v1['id']])));
test('onaylı sürüm silinemez', fn () => throws(fn () => Db::exec('DELETE FROM soa_versions WHERE id = ?', [$v1['id']])));
test('doğrudan onaylı sürüm eklenemez', fn () => throws(fn () => Db::exec(
    "INSERT INTO soa_versions (version_no, status, scope_text, created_by) VALUES (99, 'approved', 'x', ?)", [$editor['id']])));
test('denetim izi değiştirilemez', fn () => throws(fn () => Db::exec("UPDATE audit_log SET action = 'x'")));
test('denetim izi silinemez', fn () => throws(fn () => Db::exec('DELETE FROM audit_log')));
test('uygulama hesabı tetikleyiciyi silemez (yetki yok)', fn () => throws(fn () => Db::pdo()->exec('DROP TRIGGER trg_entries_bu')));
test('uygulama hesabı tablo silemez (yetki yok)', fn () => throws(fn () => Db::pdo()->exec('DROP TABLE audit_log')));
test('içerik hâlâ onay özetine eşit', fn () => ok(Soa::contentHash((int) $v1['id']) === $hash));

echo "\nYeni sürüm, risk ve tutarlılık\n";
Auth::actAs($editor);
$c824 = (int) Db::value("SELECT id FROM controls WHERE code = '8.24'");
Beyan\Riskops::addLink($c824, 'RISK-2026-0007', 'Şifresiz aktarım', (int) $editor['id']);
test('hatalı risk kodu reddedilir', fn () => throws(fn () => Beyan\Riskops::addLink($c824, 'R-1', null, (int) $editor['id']), 'biçiminde'));

$v2no = Soa::createDraft((int) $editor['id']);
$v2 = Soa::version($v2no);
test('yeni taslak onaylı sürümün kopyası', fn () => ok(Soa::incompleteCount((int) $v2['id']) === 0
    && (int) Db::value('SELECT COUNT(*) FROM soa_entries WHERE soa_version_id = ?', [$v2['id']]) === 93));
test('açık riske bağlı kontrolde "risk" gerekçesi otomatik', fn () => ok((int) Soa::entry((int) $v2['id'], $c824)['reason_risk'] === 1));
Soa::saveEntry((int) $v2['id'], $c824, ['applicable' => '0', 'justification' => 'Tedarikçi sorumluluğunda.'], (int) $editor['id']);
test('riske bağlı kontrol hariç tutulunca kritik bulgu', function () use ($v2) {
    $f = array_filter(Consistency::findings((int) $v2['id']), fn ($x) => $x['code'] === 'excluded_with_risk');
    ok(count($f) === 1 && reset($f)['control'] === '8.24' && reset($f)['level'] === 'critical');
});
test('kanıtsız "uygulandı" bulgusu üretilir', fn () => ok(count(array_filter(
    Consistency::findings((int) $v2['id']), fn ($x) => $x['code'] === 'implemented_without_evidence')) > 0));
test('sürüm farkı 8.24 değişikliğini gösterir', function () use ($v1, $v2) {
    $codes = array_unique(array_column(Soa::diff((int) $v1['id'], (int) $v2['id']), 'code'));
    ok($codes === ['8.24'], 'fark: ' . implode(',', $codes));
});
test('taslak reddedilip silinebilir', function () use ($v2no) {
    Soa::deleteDraft(Soa::version($v2no));
    ok(Soa::version($v2no) === null);
});

// ================================================================== v0.2

$ctrl = static fn (string $code): array => Db::one('SELECT * FROM controls WHERE code = ?', [$code]);
$day = static fn (int $d): string => date('Y-m-d', strtotime(($d >= 0 ? '+' : '') . $d . ' days'));

echo "\nYardımcılar: sıra numarası, TOTP, CSV\n";
test('sıra numarası yıl bazında artar', function () {
    $a = Seq::next('TST');
    $b = Seq::next('TST');
    ok($a === 'TST-' . date('Y') . '-0001' && $b === 'TST-' . date('Y') . '-0002', "$a / $b");
});
// RFC 6238 Ek B test vektörleri (SHA-1, son 6 hane)
$rfc = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
test('TOTP RFC 6238 vektörü (T=59)', fn () => ok(Totp::code($rfc, 1) === '287082'));
test('TOTP RFC 6238 vektörü (T=1111111109)', fn () => ok(Totp::code($rfc, intdiv(1111111109, 30)) === '081804'));
test('TOTP ±1 adım tolerans', fn () => ok(Totp::verify($rfc, '287082', null, 59 + 30) === 1));
test('TOTP aynı kod ikinci kez kabul edilmez (replay)', fn () => ok(Totp::verify($rfc, '287082', 1, 59) === null));
test('TOTP yanlış kod reddedilir', fn () => ok(Totp::verify($rfc, '000000', null, 59) === null));
test('CSV formül enjeksiyonu kaçışı', fn () => ok(Csv::cell('=HYPERLINK("x")') === "'=HYPERLINK(\"x\")"
    && Csv::cell('-2+3') === "'-2+3" && Csv::cell('@SUM') === "'@SUM" && Csv::cell('5.1') === '5.1'));

echo "\nAksiyonlar (10.2)\n";
Auth::actAs($editor);
$code = Actions::create(['title' => 'Test aksiyonu', 'source' => 'gap', 'owner_user_id' => (string) $editor['id'],
    'due_date' => $day(10), 'control_id' => (string) $ctrl('5.18')['id']], (int) $editor['id']);
test('aksiyon kodu AKS-YYYY-NNNN', fn () => ok((bool) preg_match('/^AKS-\d{4}-\d{4}$/', $code)));
test('termin olmadan aksiyon açılamaz', fn () => throws(fn () => Actions::create(['title' => 'x', 'source' => 'gap',
    'owner_user_id' => (string) $editor['id']], (int) $editor['id']), 'zorunlu'));
Actions::start(Actions::get($code));
test('not yazmadan tamamlanamaz', fn () => throws(fn () => Actions::complete(Actions::get($code), ' ', (int) $editor['id'])));
Actions::complete(Actions::get($code), 'Yapıldı.', (int) $editor['id']);
test('doğrulama beklerken içerik değiştirilemez (tetikleyici)', fn () => throws(fn () => Db::exec(
    'UPDATE actions SET title = ? WHERE code = ?', ['değişti', $code]), 'düzenlenemez'));
test('tamamlayan kişi doğrulayamaz (tetikleyici)', fn () => throws(fn () => Actions::verify(Actions::get($code), 'Bence oldu.', (int) $editor['id']), 'Görevler ayrılığı'));
test('doğrulama bekleyen aksiyon iptal edilemez', fn () => throws(fn () => Actions::cancel(Actions::get($code), 'vazgeçtik'), 'Geçersiz'));
Actions::verify(Actions::get($code), 'Örneklemle doğrulandı.', (int) $approver['id']);
test('başka biri doğrulayınca kapanır', fn () => ok(Actions::get($code)['status'] === 'verified'));
test('doğrulanmış aksiyon değiştirilemez', fn () => throws(fn () => Db::exec(
    "UPDATE actions SET status = 'in_progress' WHERE code = ?", [$code]), 'değiştirilemez'));
test('aksiyon silinemez', fn () => throws(fn () => Db::exec('DELETE FROM actions WHERE code = ?', [$code]), 'silinemez'));
test('CHECK: notsuz "tamamlandı" yazılamaz', function () use ($editor, $day) {
    $c = Actions::create(['title' => 'y', 'source' => 'other', 'owner_user_id' => (string) $editor['id'], 'due_date' => $day(5)], (int) $editor['id']);
    throws(fn () => Db::exec("UPDATE actions SET status = 'done' WHERE code = ?", [$c]));
});

echo "\nİç denetim ve bulgular (9.2)\n";
$aud = Audits::create(['title' => 'Test denetimi', 'scope' => 'Erişim yönetimi', 'lead_auditor_id' => (string) $approver['id'],
    'planned_start' => $day(-3), 'planned_end' => $day(-1)], (int) $editor['id']);
test('denetim kodu DEN-YYYY-NN', fn () => ok((bool) preg_match('/^DEN-\d{4}-\d{2}$/', $aud)));
test('bitiş başlangıçtan önce olamaz', fn () => throws(fn () => Audits::create(['title' => 'x', 'scope' => 'x',
    'lead_auditor_id' => (string) $approver['id'], 'planned_start' => $day(5), 'planned_end' => $day(1)], (int) $editor['id']), 'önce'));
Audits::start(Audits::get($aud));
test('bulgu bir kontrole ya da maddeye bağlanmalı', fn () => throws(fn () => Audits::addFinding(Audits::get($aud),
    ['type' => 'minor_nc', 'title' => 'x', 'description' => 'y'], (int) $editor['id']), 'bağlanmalı'));
$fc = Audits::addFinding(Audits::get($aud), ['type' => 'major_nc', 'control_id' => (string) $ctrl('5.18')['id'],
    'title' => 'Ayrılan personel hesapları açık', 'description' => '6 hesap etkin.'], (int) $editor['id']);
$f = Audits::finding($fc);
test('uygunsuzluk aksiyonsuz kapatılamaz (tetikleyici)', fn () => throws(fn () => Audits::closeFinding($f, (int) $approver['id']), 'doğrulanmadan'));
$ac = Actions::create(['title' => 'Hesapları kapat', 'source' => 'audit', 'finding_id' => (string) $f['id'],
    'owner_user_id' => (string) $editor['id'], 'due_date' => $day(7)], (int) $editor['id']);
Actions::complete(Actions::get($ac), 'Kapatıldı.', (int) $editor['id']);
test('aksiyon doğrulanmadan bulgu kapatılamaz', fn () => throws(fn () => Audits::closeFinding($f, (int) $approver['id']), 'doğrulanmadan'));
Actions::verify(Actions::get($ac), 'Hesap listesi kontrol edildi.', (int) $approver['id']);
Audits::closeFinding($f, (int) $approver['id']);
test('doğrulanmış aksiyonla bulgu kapanır', fn () => ok(Audits::finding($fc)['status'] === 'closed'));
test('kapatılmış bulgu değiştirilemez', fn () => throws(fn () => Db::exec(
    "UPDATE audit_findings SET title = 'x' WHERE code = ?", [$fc]), 'Kapatılmış'));
test('bulgu silinemez', fn () => throws(fn () => Db::exec('DELETE FROM audit_findings WHERE code = ?', [$fc]), 'silinemez'));
test('özetsiz denetim tamamlanamaz', fn () => throws(fn () => Audits::complete(Audits::get($aud), ''), 'özeti'));
Audits::complete(Audits::get($aud), 'Bir büyük uygunsuzluk; kapatıldı.');
test('tamamlanmış denetime bulgu eklenemez', fn () => throws(fn () => Audits::addFinding(Audits::get($aud), ['type' => 'ofi',
    'clause_id' => '1', 'title' => 'x', 'description' => 'y'], (int) $editor['id']), 'eklenemez'));
test('tamamlanmış denetim değiştirilemez', fn () => throws(fn () => Db::exec(
    "UPDATE audits SET scope = 'x' WHERE code = ?", [$aud]), 'değiştirilemez'));

echo "\nKontrol testleri (9.1)\n";
ControlTests::savePlan($ctrl('8.13'), ['frequency_months' => '3', 'method' => 'Geri yükleme testi', 'tester_user_id' => (string) $editor['id']], (int) $editor['id']);
test('geçersiz sıklık reddedilir', fn () => throws(fn () => ControlTests::savePlan($ctrl('8.13'), ['frequency_months' => '5', 'method' => 'x'], (int) $editor['id'])));
test('ileri tarihli test kaydı reddedilir', fn () => throws(fn () => ControlTests::record($ctrl('8.13'),
    ['tested_on' => $day(3), 'result' => 'effective', 'notes' => 'x'], (int) $editor['id']), 'ileri'));
$r1 = ControlTests::record($ctrl('8.13'), ['tested_on' => $day(-1), 'result' => 'effective', 'notes' => 'Geri yüklendi.'], (int) $editor['id']);
test('etkin sonuç aksiyon açmaz', fn () => ok($r1['action'] === null));
$r2 = ControlTests::record($ctrl('8.13'), ['tested_on' => $day(0), 'result' => 'ineffective', 'notes' => 'Geri yükleme başarısız.'], (int) $editor['id']);
test('etkin değil sonucu otomatik yüksek öncelikli aksiyon açar', function () use ($r2) {
    $a = Actions::get((string) $r2['action']);
    ok($a !== null && $a['source'] === 'test' && $a['priority'] === 'high' && (int) $a['test_id'] === (int) $r2['id']);
});
test('test kaydı değiştirilemez', fn () => throws(fn () => Db::exec("UPDATE control_tests SET result = 'effective' WHERE id = ?", [$r1['id']]), 'değiştirilemez'));
test('test kaydı silinemez', fn () => throws(fn () => Db::exec('DELETE FROM control_tests WHERE id = ?', [$r1['id']]), 'silinemez'));
test('takvimde son sonuç ve sıradaki tarih', function () {
    $s = array_values(array_filter(ControlTests::schedule(), fn ($x) => $x['code'] === '8.13'))[0];
    ok($s['last_result'] === 'ineffective' && $s['next_due'] === date('Y-m-d', strtotime('+3 months')), json_encode($s));
});

echo "\nDokümanlar (7.5)\n";
Documents::save(null, ['code' => 'pol-001', 'title' => 'Politika', 'doc_type' => 'policy', 'version' => '1.0',
    'owner_user_id' => (string) $editor['id'], 'controls' => [(string) $ctrl('5.1')['id']]], (int) $editor['id']);
test('kod büyük harfe çevrilir, taslak başlar', fn () => ok(Documents::get('POL-001')['status'] === 'draft'));
test('aynı kod ikinci kez kullanılamaz', fn () => throws(fn () => Documents::save(null, ['code' => 'POL-001', 'title' => 'x',
    'doc_type' => 'policy', 'version' => '1', 'owner_user_id' => (string) $editor['id']], (int) $editor['id']), 'zaten'));
test('doküman sahibi kendi dokümanını onaylayamaz', fn () => throws(fn () => Documents::approve(Documents::get('POL-001'), (int) $editor['id']), 'Görevler ayrılığı'));
Documents::approve(Documents::get('POL-001'), (int) $approver['id']);
test('onaylanınca yürürlüğe girer ve gözden geçirme tarihi atanır', function () {
    $d = Documents::get('POL-001');
    ok($d['status'] === 'active' && $d['next_review'] === date('Y-m-d', strtotime('+12 months')));
});
Documents::save(Documents::get('POL-001'), ['title' => 'Politika', 'doc_type' => 'policy', 'version' => '1.1',
    'owner_user_id' => (string) $editor['id']], (int) $editor['id']);
test('sürüm değişince yeniden onaya düşer', fn () => ok(Documents::get('POL-001')['status'] === 'draft' && Documents::get('POL-001')['approved_by'] === null));
test('CHECK: onaysız doküman yürürlüğe alınamaz', fn () => throws(fn () => Db::exec(
    "UPDATE documents SET status = 'active' WHERE code = 'POL-001'")));

echo "\nYönetimin gözden geçirmesi (9.3)\n";
$rc = Reviews::create(['title' => 'YGG', 'held_on' => $day(0), 'chair_user_id' => (string) $approver['id'], 'attendees' => 'Yönetim'], (int) $editor['id']);
test('a) ve d) girdileri önceden doldurulur', function () use ($rc) {
    $r = Reviews::get($rc);
    ok(trim((string) $r['in_prev_actions']) !== '' && str_contains((string) $r['in_performance'], 'hazırlık skoru'));
});
test('eksik girdiyle kapatılamaz', fn () => throws(fn () => Reviews::close(Reviews::get($rc)), 'doldurulmalı'));
test('CHECK: girdiler boşken veritabanında da kapatılamaz', fn () => throws(fn () => Db::exec(
    "UPDATE reviews SET status = 'closed', closed_at = NOW() WHERE code = ?", [$rc])));
$full = array_fill_keys(array_keys(Reviews::INPUTS), 'Değerlendirildi.') + ['decisions' => 'Devam.', 'attendees' => 'Yönetim'];
Reviews::save(Reviews::get($rc), $full);
Reviews::close(Reviews::get($rc));
test('kapatılmış gözden geçirme değiştirilemez', fn () => throws(fn () => Db::exec(
    "UPDATE reviews SET decisions = 'x' WHERE code = ?", [$rc]), 'değiştirilemez'));
test('kapatılmış gözden geçirme silinemez', fn () => throws(fn () => Db::exec('DELETE FROM reviews WHERE code = ?', [$rc]), 'silinemez'));

echo "\nİçe aktarma, hazırlık skoru, API\n";
$v3no = Soa::createDraft((int) $editor['id']);
$v3 = Soa::version($v3no);
$tmp = tempnam(sys_get_temp_dir(), 'byn');
file_put_contents($tmp, "\xEF\xBB\xBFkontrol;karar;gerekce;durum;sorumlu_eposta;hedef_tarih\n"
    . "A.5.1;evet;Politika seti var.;kısmen;editor@test.local;31.12.2026\n8.30;hayır;Geliştirme yok.;;;\n");
$before = Soa::entry((int) $v3['id'], (int) $ctrl('5.1')['id']);
$dry = Beyan\SoaImport::run($v3, $tmp, (int) $editor['id'], false);
test('kuru çalıştırma hiçbir şey yazmaz', fn () => ok($dry['valid'] === 2 && !$dry['applied'] && !$dry['errors']
    && Soa::entry((int) $v3['id'], (int) $ctrl('5.1')['id'])['impl_status'] === $before['impl_status']));
$res = Beyan\SoaImport::run($v3, $tmp, (int) $editor['id'], true);
test('aktarım uygulanır (GG.AA.YYYY tarih, A. öneki)', function () use ($res, $v3, $ctrl) {
    $e = Soa::entry((int) $v3['id'], (int) $ctrl('5.1')['id']);
    ok($res['applied'] && $e['impl_status'] === 'partial' && $e['target_date'] === '2026-12-31');
});
file_put_contents($tmp, "kontrol;karar;gerekce\n9.99;evet;x\n5.2;belki;x\n");
test('hatalı satırlar raporlanır, hiçbiri yazılmaz', function () use ($tmp, $v3, $editor) {
    $r = Beyan\SoaImport::run($v3, $tmp, (int) $editor['id'], true);
    ok(count($r['errors']) === 2 && !$r['applied']);
});
unlink($tmp);

test('hazırlık skoru 0–100 ve engelleyiciler listelenir', function () {
    $r = Beyan\Readiness::compute();
    ok($r['score'] >= 0 && $r['score'] <= 100 && count($r['parts']) === 8 && is_array($r['blockers']));
});
test('API anahtarı yalnızca özetiyle saklanır', function () use ($editor) {
    $t = Beyan\Api::createToken('test', (int) $editor['id']);
    ok(str_starts_with($t, 'byn_') && strlen($t) === 52
        && (int) Db::value('SELECT COUNT(*) FROM api_tokens WHERE token_hash = ?', [hash('sha256', $t)]) === 1
        && (int) Db::value('SELECT COUNT(*) FROM api_tokens WHERE token_hash = ? OR token_prefix = ?', [$t, $t]) === 0);
});
test('arama birden çok modülde sonuç döner', function () {
    $g = Beyan\Search::run('8.13');
    ok(isset($g['Ek A kontrolleri']) && isset($g['Aksiyonlar']), implode(',', array_keys($g)));
});

echo "\nRisk kaydı ve varlıklar\n";
$admin = $mk('admin@test.local', 'admin');
$asset = Beyan\Assets::create(['name' => 'Test WMS', 'asset_type' => 'software', 'owner_user_id' => (string) $editor['id'],
    'classification' => 'confidential', 'conf' => '3', 'integ' => '2', 'avail' => '3', 'personal_data' => '1'], (int) $editor['id']);
$assetRow = Beyan\Assets::get($asset);
test('varlık kritikliği GBE değerlerinin en yükseği', fn () => ok((int) $assetRow['criticality'] === 3));
test('varlık silinemez (tetikleyici)', fn () => throws(fn () => Db::exec('DELETE FROM assets WHERE id = ?', [$assetRow['id']]), 'silinemez'));

$rk = Beyan\Risks::create(['title' => 'Test fidye yazılımı', 'threat' => 'Fidye yazılımı', 'vulnerability' => 'Yama eksik', 'consequence' => 'availability', 'owner_user_id' => (string) $editor['id'],
    'likelihood' => '5', 'impact' => '5', 'asset_ids' => [(int) $assetRow['id']]], (int) $editor['id']);
$risk = static fn () => Beyan\Risks::get($rk);
test('risk "değerlendirildi" açılır, doğal puan olasılık × etki', fn () => ok($risk()['status'] === 'open' && (int) $risk()['inherent_score'] === 25));
test('yeni risk doğrudan "işleniyor" eklenemez', fn () => throws(fn () => Db::exec(
    "INSERT INTO risks (code, title, consequence, owner_user_id, likelihood, impact, status, created_by, updated_by)
     VALUES ('RSK-X', 'x', 'integrity', ?, 1, 1, 'treating', ?, ?)", [$editor['id'], $editor['id'], $editor['id']]), 'değerlendirildi'));
test('azaltma kararı kontrolsüz verilemez (6.1.3 b)', fn () => throws(fn () => Beyan\Risks::decide($risk(),
    ['treatment' => 'reduce', 'res_likelihood' => '4', 'res_impact' => '4', 'treatment_plan' => 'EDR', 'target_date' => date('Y-m-d', strtotime('+30 days'))],
    (int) $editor['id']), 'kontrol'));
test('işleme planı ve hedef tarih zorunlu', fn () => throws(fn () => Beyan\Risks::decide($risk(),
    ['treatment' => 'transfer', 'res_likelihood' => '3', 'res_impact' => '3'], (int) $editor['id']), 'zorunlu'));
Beyan\Risks::setControls($risk(), [(int) $ctrl('8.7')['id'], (int) $ctrl('8.13')['id']]);
Beyan\Risks::decide($risk(), ['treatment' => 'reduce', 'res_likelihood' => '4', 'res_impact' => '4', 'treatment_plan' => 'EDR ve yedek',
    'target_date' => date('Y-m-d', strtotime('+30 days'))], (int) $editor['id']);
test('karar sonrası "işleniyor", kalan puan 16', fn () => ok($risk()['status'] === 'treating' && (int) $risk()['residual_score'] === 16));
test('azaltılan riske bağlı kontrol SoA risk bağlantılarında görünür', fn () => ok(Soa::hasOpenRisk((int) $ctrl('8.7')['id'])));
test('kalan riski risk sahibi dışında biri kabul edemez', fn () => throws(fn () => Beyan\Risks::accept($risk(), 'Kabul', (int) $approver['id']), 'risk sahibi'));
test('iştahı aşan kalan riski düzenleyici rolündeki sahip kabul edemez', fn () => throws(fn () => Beyan\Risks::accept($risk(), 'Kabul', (int) $editor['id']), 'iştah'));
test('azaltılan riskin son kontrolü kaldırılamaz', fn () => throws(fn () => Beyan\Risks::setControls($risk(), [])));
test('risk silinemez', fn () => throws(fn () => Db::exec('DELETE FROM risks WHERE code = ?', [$rk]), 'silinemez'));
test('risk geçmişi kayıtlı ve değiştirilemez', function () use ($risk) {
    ok(count(Beyan\Risks::history((int) $risk()['id'])) >= 2);
    throws(fn () => Db::exec('UPDATE risk_history SET status = ? WHERE risk_id = ?', ['closed', $risk()['id']]));
});
test('ısı haritası doğal riski doğru hücrede sayar', fn () => ok((int) (Beyan\Risks::heatmap('inherent')[5][5] ?? 0) === 1));

echo "\nTedarikçiler\n";
$yes = array_fill_keys(array_keys(Beyan\Suppliers::QUESTIONS), 'yes');
$no = array_fill_keys(array_keys(Beyan\Suppliers::QUESTIONS), 'no');
$sc = Beyan\Suppliers::create(['name' => 'Test Bulut', 'service' => 'IaaS', 'category' => 'cloud', 'criticality' => 'high',
    'data_access' => 'personal', 'owner_user_id' => (string) $editor['id'], 'cl_nda' => '1', 'cl_security' => '1', 'cl_incident_notice' => '1'], (int) $editor['id']);
$sup = static fn () => Beyan\Suppliers::get($sc);
test('anket puanı ağırlıklı ve "uygulanmaz" paydadan düşer', fn () => ok(Beyan\Suppliers::score($yes) === 100 && Beyan\Suppliers::score($no) === 0
    && Beyan\Suppliers::score(['policy' => 'yes'] + array_fill_keys(array_keys(Beyan\Suppliers::QUESTIONS), 'na')) === 100));
test('değerlendirilmemiş tedarikçi etkinleştirilemez (5.19)', fn () => throws(fn () => Beyan\Suppliers::setStatus($sup(), 'active', (int) $editor['id']), 'değerlendirme'));
test('70 altı puanla doğrudan onay verilemez', fn () => throws(fn () => Beyan\Suppliers::assess($sup(), ['q' => $no, 'result' => 'approved'], (int) $editor['id']), '70'));
Beyan\Suppliers::assess($sup(), ['q' => $yes, 'result' => 'approved', 'assessed_on' => date('Y-m-d')], (int) $editor['id']);
test('kişisel veri işleyen tedarikçi DPA olmadan etkinleşemez (KVKK)', fn () => throws(fn () => Beyan\Suppliers::setStatus($sup(), 'active', (int) $editor['id']), 'veri işleme'));
test('eksik sözleşme maddeleri profile göre hesaplanır', fn () => ok(Beyan\Suppliers::missingClauses($sup()) === ['cl_data_return', 'cl_dpa', 'cl_subprocessor', 'cl_sla'],
    implode(',', Beyan\Suppliers::missingClauses($sup()))));
Db::exec('UPDATE suppliers SET cl_dpa = 1, cl_data_return = 1 WHERE code = ?', [$sc]);
test('DPA eklenince etkinleşir', function () use ($sup, $editor) {
    Beyan\Suppliers::setStatus($sup(), 'active', (int) $editor['id']);
    ok($sup()['status'] === 'active');
});
test('değerlendirmeler değiştirilemez', fn () => throws(fn () => Db::exec('UPDATE supplier_assessments SET score = 1')));
test('ret sonucu çalışan tedarikçiyi askıya alır', function () use ($sup, $editor, $no) {
    Beyan\Suppliers::assess($sup(), ['q' => $no, 'result' => 'rejected', 'assessed_on' => date('Y-m-d')], (int) $editor['id']);
    ok($sup()['status'] === 'suspended');
});
test('sonlandırma veri iadesi açıklaması ister', fn () => throws(fn () => Beyan\Suppliers::setStatus($sup(), 'terminated', (int) $editor['id']), '5.22'));

echo "\nOlay kaydı\n";
$detected = date('Y-m-d H:i:00', strtotime('-10 hours'));
$ic = Beyan\Incidents::create(['title' => 'Test ihlali', 'description' => 'Test açıklaması', 'category' => 'data_leak', 'severity' => 'high', 'detected_at' => $detected,
    'personal_data_breach' => '1', 'asset_ids' => [(int) $assetRow['id']], 'control_ids' => [(int) $ctrl('8.12')['id']]], (int) $editor['id']);
$inc = static fn () => Beyan\Incidents::get($ic);
test('KVKK bildirim süresi tespit + 72 saat', fn () => ok($inc()['notify_deadline'] === date('Y-m-d H:i:s', strtotime($detected) + 72 * 3600)
    && abs(Beyan\Incidents::hoursLeft($inc()) - 62) < 0.2));
test('geçersiz durum geçişi reddedilir', fn () => throws(fn () => Beyan\Incidents::transition($inc(), 'closed', (int) $editor['id'])));
test('sorumlu atanmadan ön değerlendirmeye alınamaz', fn () => throws(fn () => Beyan\Incidents::transition($inc(), 'triage', (int) $editor['id']), 'sorumlu'));
Beyan\Incidents::transition($inc(), 'triage', (int) $editor['id'], ['handler_user_id' => (string) $editor['id']]);
test('Kurul bildirimi tespit zamanından önce olamaz', fn () => throws(fn () => Beyan\Incidents::kvkk($inc(),
    ['authority_notified_at' => date('Y-m-d\TH:i', strtotime('-20 hours'))], (int) $editor['id'])));
Beyan\Incidents::kvkk($inc(), ['authority_notified_at' => date('Y-m-d\TH:i'), 'authority_ref' => 'KVKK-2026-1'], (int) $editor['id']);
test('bildirilen ihlalin kişisel veri işareti kaldırılamaz', fn () => throws(fn () => Db::exec(
    'UPDATE incidents SET personal_data_breach = 0 WHERE code = ?', [$ic]), 'kaldırılamaz'));
Beyan\Incidents::transition($inc(), 'resolved', (int) $editor['id']);
test('kök neden ve ders olmadan kapatılamaz (5.27)', fn () => throws(fn () => Beyan\Incidents::transition($inc(), 'closed', (int) $editor['id']), '5.27'));
test('olay zaman çizelgesi değiştirilemez', fn () => throws(fn () => Db::exec('UPDATE incident_events SET body = ?', ['x'])));
test('uygulandı denen kontrol yüksek olayda tutarlılık bulgusu üretir', function () {
    $codes = array_column(Consistency::findings((int) Soa::workingVersion()['id']), 'code');
    ok(in_array('incident_vs_implemented', $codes, true), implode(',', array_unique($codes)));
});

echo "\nEğitim ve farkındalık\n";
Beyan\Training::savePerson(null, ['sicil' => 'T-1', 'name' => 'Test Kişi', 'department' => 'BT', 'email' => 'Editor@Test.Local']);
Beyan\Training::savePerson(null, ['sicil' => 'T-2', 'name' => 'İkinci Kişi', 'department' => 'Muhasebe']);
$p1 = Db::one("SELECT * FROM personnel WHERE sicil = 'T-1'");
$p2 = Db::one("SELECT * FROM personnel WHERE sicil = 'T-2'");
test('personel aynı e-postalı kullanıcıya bağlanır', fn () => ok((int) $p1['user_id'] === (int) $editor['id']));
$tc = Beyan\Training::saveTraining(null, ['title' => 'Farkındalık', 'topic' => 'awareness', 'audience' => 'all', 'validity_months' => '12',
    'pass_score' => '70', 'mandatory' => '1', 'owner_user_id' => (string) $editor['id']], (int) $editor['id']);
$tr = Beyan\Training::training($tc);
test('geçme puanlı eğitimde puansız kayıt girilemez', fn () => throws(fn () => Beyan\Training::record($tr, [(int) $p1['id']], date('Y-m-d'), 'online', [], null, (int) $editor['id']), 'puan'));
test('ileri tarihli eğitim kaydı girilemez', fn () => throws(fn () => Beyan\Training::record($tr, [(int) $p1['id']],
    date('Y-m-d', strtotime('+2 days')), 'online', [(int) $p1['id'] => '90'], null, (int) $editor['id']), 'ileri'));
Beyan\Training::record($tr, [(int) $p1['id'], (int) $p2['id']], date('Y-m-d'), 'online', [(int) $p1['id'] => '90', (int) $p2['id'] => '50'], null, (int) $editor['id']);
test('eğitim matrisi: biri geçerli, biri başarısız → %50', function () {
    $m = Beyan\Training::matrix();
    ok($m['required'] === 2 && $m['pct'] === 50, json_encode(['r' => $m['required'], 'p' => $m['pct']]));
});
test('eğitim kayıtları değiştirilemez', fn () => throws(fn () => Db::exec('UPDATE training_records SET score = 100')));
test('personel silinemez', fn () => throws(fn () => Db::exec('DELETE FROM personnel WHERE id = ?', [$p2['id']]), 'silinemez'));
Beyan\Training::leave($p2, date('Y-m-d'));
test('ayrılan personele eğitim kaydı girilemez', fn () => throws(fn () => Beyan\Training::record($tr, [(int) $p2['id']], date('Y-m-d'), 'online',
    [(int) $p2['id'] => '90'], null, (int) $editor['id']), 'Ayrılmış'));

echo "\nMevzuat eşleme\n";
test('BİG Rehberi, KVKK ve NIST CSF 2.0 yüklü', fn () => ok((int) Db::value("SELECT COUNT(*) FROM frameworks WHERE code IN ('BIG-REHBER','KVKK-TIT','NIST-CSF-2')") === 3
    && (int) Db::value('SELECT COUNT(*) FROM fw_requirements') >= 30 && (int) Db::value('SELECT COUNT(*) FROM fw_mappings') > 0));
test('hariç tutulan kontrole dayanan gereksinim çelişki olarak raporlanır', function () use ($ctrl) {
    $req = Db::one("SELECT r.id FROM fw_requirements r JOIN frameworks f ON f.id = r.framework_id WHERE f.code = 'NIST-CSF-2' ORDER BY r.sort_key LIMIT 1");
    Db::exec('INSERT IGNORE INTO fw_mappings (requirement_id, control_id) VALUES (?, ?)', [$req['id'], $ctrl('8.30')['id']]);
    ok(in_array((int) $req['id'], array_map(static fn ($c) => (int) $c['req']['id'], Beyan\Frameworks::conflicts()), true));
});
test('kapsam dışı gereksinim gerekçe ister', function () {
    $r = Beyan\Frameworks::requirement((int) Db::value('SELECT id FROM fw_requirements LIMIT 1'));
    throws(fn () => Beyan\Frameworks::saveRequirement($r, ['applicable' => '0'], 1), 'gerekçe');
});

echo "\nBildirimler ve e-posta\n";
test('ileti başlıkları UTF-8 kodlu, gövde base64', function () {
    $m = Beyan\Mailer::message('a@b.test', "Konu\r\nBcc: x@y.test ğüş", "Merhaba\nDünya");
    ok(str_contains($m, 'Subject: =?UTF-8?B?') && !str_contains($m, "\r\nBcc:") && str_contains($m, 'Content-Transfer-Encoding: base64'));
});
test('aynı anahtarlı bildirim ikinci kez kuyruğa girmez', function () use ($editor) {
    $u = Db::one('SELECT * FROM users WHERE id = ?', [$editor['id']]);
    ok(Beyan\Notify::enqueue($u, 'immediate', 'test', 'Deneme', 'x', 'k1') && !Beyan\Notify::enqueue($u, 'immediate', 'test', 'Deneme', 'x', 'k1'));
});
test('kapatılan tercihte bildirim kuyruğa girmez', function () use ($approver) {
    Beyan\Notify::savePrefs((int) $approver['id'], ['immediate' => '0', 'daily' => '1', 'digest' => 'weekly']);
    $u = Db::one('SELECT * FROM users WHERE id = ?', [$approver['id']]);
    ok(!Beyan\Notify::enqueue($u, 'immediate', 'test', 'Deneme', 'x', 'k2') && Beyan\Notify::enqueue($u, 'daily', 'test', 'Deneme', 'x', 'k3'));
});
test('risk kabul bekliyor bildirimi sahibine gider', function () use ($rk, $editor) {
    Beyan\Notify::riskAwaitingAcceptance($rk);
    ok((int) Db::value("SELECT COUNT(*) FROM mail_queue WHERE to_user_id = ? AND subject LIKE ?", [$editor['id'], "%$rk%"]) >= 1);
});

echo "\nLDAP / Active Directory\n";
Beyan\Config::set('ldap', ['enabled' => true, 'role_map' => [
    'CN=Beyan-Okur,OU=Gruplar,DC=ornek,DC=local' => 'viewer',
    'CN=Beyan-Onay,OU=Gruplar,DC=ornek,DC=local' => 'approver',
]]);
Beyan\Ldap::use(new Beyan\FakeDirectory([
    'ali'    => ['password' => 'p1', 'dn' => 'CN=Ali,DC=ornek,DC=local', 'email' => 'ali@ornek.local', 'name' => 'Ali Veli',
                 'groups' => ['cn=beyan-okur, ou=gruplar, dc=ornek, dc=local', 'CN=Beyan-Onay,OU=Gruplar,DC=ornek,DC=local']],
    'yok'    => ['password' => 'p2', 'dn' => 'CN=Yok', 'email' => 'yok@ornek.local', 'name' => 'Yok', 'groups' => ['CN=Baska']],
    'editor' => ['password' => 'p3', 'dn' => 'CN=E', 'email' => 'editor@test.local', 'name' => 'Çakışma', 'groups' => ['CN=Beyan-Onay,OU=Gruplar,DC=ornek,DC=local']],
]));
test('dizin kullanıcısı en yüksek eşlenen rolle oluşturulur (DN büyük/küçük harf duyarsız)', function () {
    $u = Beyan\Ldap::login('ali', 'p1');
    ok($u !== null && $u['role'] === 'approver' && $u['auth_source'] === 'ldap');
});
test('yanlış parola ve boş parola reddedilir', fn () => ok(Beyan\Ldap::login('ali', 'x') === null && Beyan\Ldap::login('ali', '') === null));
test('hiçbir grubu eşlenmeyen kullanıcı reddedilir', fn () => ok(Beyan\Ldap::login('yok', 'p2') === null
    && !Db::value("SELECT 1 FROM users WHERE email = 'yok@ornek.local'")));
test('dizin, aynı e-postalı yerel hesabı ele geçiremez', fn () => ok(Beyan\Ldap::login('editor', 'p3') === null
    && Db::value("SELECT role FROM users WHERE email = 'editor@test.local'") === 'editor'));
test('grup değişince rol eşitlenir', function () {
    Beyan\Config::set('ldap.role_map', ['CN=Beyan-Okur,OU=Gruplar,DC=ornek,DC=local' => 'viewer']);
    ok(Beyan\Ldap::login('ali', 'p1')['role'] === 'viewer');
});
Beyan\Config::set('ldap', ['enabled' => false]);
Beyan\Ldap::use(null);

echo "\nDenetçi paketi\n";
if (!Beyan\AuditPack::available()) {
    echo "  (atlandı: ZipArchive yok)\n";
} else {
    test('paket bölümleri, manifest ve SHA256SUMS içerir', function () use ($editor) {
        $p = Beyan\AuditPack::build(['sections' => ['soa', 'registers', 'training', 'frameworks', 'auditlog'], 'log_months' => 1], (int) $editor['id']);
        $z = new ZipArchive();
        ok($z->open($p['path']) === true);
        $names = [];
        for ($k = 0; $k < $z->numFiles; $k++) {
            $names[] = $z->getNameIndex($k);
        }
        $sums = (string) $z->getFromName('SHA256SUMS');
        $soa = $z->getFromName('01-soa/' . basename((string) current(array_filter($names, static fn ($n) => str_starts_with($n, '01-soa/') && str_ends_with($n, '.json')))));
        $z->close();
        $sha = hash_file('sha256', $p['path']);
        unlink($p['path']);
        ok(in_array('manifest.json', $names, true) && $sums !== '' && $soa !== false
            && (bool) array_filter($names, static fn ($n) => str_starts_with($n, '02-kayitlar/')) && $sha === $p['sha256'], implode(',', $names));
        ok((int) Db::value('SELECT COUNT(*) FROM audit_packs WHERE sha256 = ?', [$sha]) === 1);
    });
    test('paket kaydı değiştirilemez', fn () => throws(fn () => Db::exec('UPDATE audit_packs SET sha256 = ?', ['x'])));
}

echo "\nSayfalar (duman testi)\n";
// Yol dosyaları kendi değişkenlerini tanımlar; testin değişkenlerini ezmesinler.
$routes = (static function (): array {
    $r = require __DIR__ . '/../src/routes.php';
    foreach (glob(__DIR__ . '/../src/routes/*.php') as $file) {
        $r = array_merge($r, require $file);
    }
    return $r;
})();
$get = static function (string $path) use ($routes): string {
    foreach ($routes as [$m, $pattern, $handler]) {
        if ($m === 'GET' && preg_match('#^' . $pattern . '$#u', $path, $match)) {
            return (string) $handler(...array_filter($match, 'is_string', ARRAY_FILTER_USE_KEY));
        }
    }
    throw new \RuntimeException("Yol yok: $path");
};
Auth::actAs($admin);
foreach (['/', '/risks', '/risks/new', '/incidents', '/incidents/new', '/suppliers', '/suppliers/new', '/inventory', '/inventory/new',
          '/setup', '/settings', '/controls', '/clauses', '/soa', '/users', '/audit'] as $p) {
    test("GET $p", function () use ($get, $p) {
        $_GET = [];
        $html = $get($p);
        ok(str_contains($html, '</html>') && !str_contains($html, 'Warning:') && !str_contains($html, 'Deprecated:'), 'sayfa eksik ya da uyarı içeriyor');
    });
}
test('adım adım formlar işaretlenmiş', function () use ($get) {
    foreach (['/risks/new', '/incidents/new', '/suppliers/new', '/inventory/new', '/setup'] as $p) {
        $html = $get($p);
        ok(str_contains($html, 'data-stepper') && substr_count($html, 'class="step') >= 3 && str_contains($html, 'data-step-submit'), "$p adım adım değil");
    }
});
test('yeni kurulumda yöneticiye panelde kurulum kartı görünür, kurulumdan sonra görünmez', function () use ($get) {
    settings_reset();
    $before = $get('/');
    Db::exec("REPLACE INTO settings (k, v) VALUES ('setup_done', '1')");
    settings_reset();
    $after = $get('/');
    ok(str_contains($before, 'href="/setup"') && !str_contains($after, 'href="/setup"'));
});
test('olay bildiriminde kişisel veri ihlali uyarısı ve ekip adımı', function () use ($get) {
    $html = $get('/incidents/new');
    ok(str_contains($html, 'data-show-when="personal_data_breach=1"') && str_contains($html, 'Ekip değerlendirmesi'));
});
Auth::actAs($mk('viewer@test.local', 'viewer'));
test('izleyici olay bildirebilir ama ekip adımını görmez', function () use ($get) {
    $html = $get('/incidents/new');
    ok(str_contains($html, 'data-stepper') && !str_contains($html, 'Ekip değerlendirmesi'));
});
test('izleyici kurulum sihirbazını açamaz', fn () => throws(fn () => $get('/setup')));

echo "\n" . ($failed ? "\033[31m$failed başarısız\033[0m, " : '') . "$passed başarılı\n";
exit($failed ? 1 : 0);
