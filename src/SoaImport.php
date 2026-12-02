<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Excel'de tutulan mevcut bir SoA'yı taslağa aktarır.
 * Beklenen sütunlar (başlık satırı, büyük/küçük harf önemsiz):
 *   kontrol; karar; gerekce; durum; sorumlu_eposta; hedef_tarih; yasal; sozlesme; is
 * karar: evet|hayır|uygulanabilir|hariç   durum: uygulandı|kısmen|başlanmadı
 * Önce kuru çalıştırma (dry run) yapılır; hata varsa hiçbir satır yazılmaz.
 */
final class SoaImport
{
    public const COLUMNS = ['kontrol', 'karar', 'gerekce', 'durum', 'sorumlu_eposta', 'hedef_tarih', 'yasal', 'sozlesme', 'is'];

    public static function run(array $version, string $file, int $userId, bool $apply): array
    {
        if ($version['status'] !== 'draft') {
            throw new \DomainException('İçe aktarma yalnızca taslak sürüme yapılabilir.');
        }
        $rows = Csv::parse($file);
        if (!$rows) {
            throw new \DomainException('Dosyada veri satırı yok.');
        }
        $missing = array_diff(['kontrol', 'karar', 'gerekce'], array_keys($rows[0]));
        if ($missing) {
            throw new \DomainException('Eksik sütun: ' . implode(', ', $missing) . '. Örnek dosyayı indirip kullanın.');
        }

        $controls = array_column(Db::all('SELECT id, code FROM controls'), 'id', 'code');
        $users = array_column(Db::all('SELECT id, email FROM users WHERE is_active = 1'), 'id', 'email');
        $yes = static fn (string $v): bool => in_array(mb_strtolower(trim($v)), ['1', 'evet', 'e', 'x', 'yes', 'true', '✓'], true);
        $plan = [];
        $errors = [];

        foreach ($rows as $i => $r) {
            $line = $i + 2;
            $code = preg_replace('/^A\./i', '', trim($r['kontrol'] ?? ''));
            if (!isset($controls[$code])) {
                $errors[] = "Satır $line: bilinmeyen kontrol “{$r['kontrol']}”.";
                continue;
            }
            $kar = mb_strtolower(trim($r['karar'] ?? ''));
            $app = match (true) {
                in_array($kar, ['evet', 'uygulanabilir', '1', 'yes', 'e'], true) => '1',
                in_array($kar, ['hayır', 'hayir', 'hariç', 'haric', '0', 'no', 'h'], true) => '0',
                $kar === '' => '',
                default => null,
            };
            if ($app === null) {
                $errors[] = "Satır $line ($code): karar “{$r['karar']}” anlaşılmadı (evet/hayır).";
                continue;
            }
            $dur = mb_strtolower(trim($r['durum'] ?? ''));
            $impl = match ($dur) {
                'uygulandı', 'uygulandi', 'tamam', 'implemented' => 'implemented',
                'kısmen', 'kismen', 'partial' => 'partial',
                'başlanmadı', 'baslanmadi', 'yok', 'not_started' => 'not_started',
                '' => '',
                default => null,
            };
            if ($impl === null) {
                $errors[] = "Satır $line ($code): durum “{$r['durum']}” anlaşılmadı.";
                continue;
            }
            $email = mb_strtolower(trim($r['sorumlu_eposta'] ?? ''));
            if ($email !== '' && !isset($users[$email])) {
                $errors[] = "Satır $line ($code): sorumlu “$email” kayıtlı değil.";
                continue;
            }
            $date = trim($r['hedef_tarih'] ?? '');
            if ($date !== '' && preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $date, $m)) {
                $date = "$m[3]-$m[2]-$m[1]";
            }
            if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $errors[] = "Satır $line ($code): hedef tarih “$date” (GG.AA.YYYY ya da YYYY-AA-GG).";
                continue;
            }
            $plan[(int) $controls[$code]] = [
                'applicable'      => $app,
                'justification'   => trim($r['gerekce'] ?? ''),
                'impl_status'     => $impl,
                'owner_user_id'   => $email !== '' ? (string) $users[$email] : '',
                'target_date'     => $date,
                'reason_legal'    => $yes($r['yasal'] ?? '') ? '1' : '',
                'reason_contract' => $yes($r['sozlesme'] ?? '') ? '1' : '',
                'reason_business' => $yes($r['is'] ?? '') || ($app === '1' && !$yes($r['yasal'] ?? '') && !$yes($r['sozlesme'] ?? '')) ? '1' : '',
            ];
        }

        if ($apply && !$errors) {
            Db::tx(static function () use ($plan, $version, $userId): void {
                foreach ($plan as $cid => $in) {
                    Soa::saveEntry((int) $version['id'], $cid, $in, $userId);
                }
                Audit::log('soa.import', 'soa_version', (string) $version['version_no'], ['rows' => count($plan)]);
            });
        }
        return ['rows' => count($rows), 'valid' => count($plan), 'errors' => $errors, 'applied' => $apply && !$errors];
    }
}
