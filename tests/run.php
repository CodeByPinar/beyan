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

use Beyan\Auth;
use Beyan\Consistency;
use Beyan\Db;
use Beyan\Soa;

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

echo "\n" . ($failed ? "\033[31m$failed başarısız\033[0m, " : '') . "$passed başarılı\n";
exit($failed ? 1 : 0);
