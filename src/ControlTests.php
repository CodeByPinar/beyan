<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Kontrol etkinlik testleri. Bir kontrolün "uygulandı" olması, çalıştığı
 * anlamına gelmez; test planı (sıklık, yöntem) ve yalnızca eklenebilir
 * test kayıtları bunu gösterir.
 */
final class ControlTests
{
    public const RESULTS = [
        'effective'   => 'Etkin',
        'partially'   => 'Kısmen etkin',
        'ineffective' => 'Etkin değil',
    ];
    public const FREQUENCIES = [1 => 'Aylık', 3 => '3 ayda bir', 6 => '6 ayda bir', 12 => 'Yıllık', 24 => '2 yılda bir'];

    public static function plan(int $controlId): ?array
    {
        return Db::one(
            'SELECT p.*, u.name AS tester_name FROM control_test_plans p LEFT JOIN users u ON u.id = p.tester_user_id
              WHERE p.control_id = ?',
            [$controlId]
        );
    }

    public static function savePlan(array $control, array $in, int $userId): void
    {
        $freq = (int) ($in['frequency_months'] ?? 0);
        $method = trim((string) ($in['method'] ?? ''));
        if (!isset(self::FREQUENCIES[$freq]) || $method === '') {
            throw new \DomainException('Test sıklığı ve yöntemi zorunlu.');
        }
        $tester = ctype_digit((string) ($in['tester_user_id'] ?? '')) && (int) $in['tester_user_id'] > 0 ? (int) $in['tester_user_id'] : null;
        Db::exec(
            'INSERT INTO control_test_plans (control_id, frequency_months, method, tester_user_id, updated_by)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE frequency_months = VALUES(frequency_months), method = VALUES(method),
                                     tester_user_id = VALUES(tester_user_id), updated_by = VALUES(updated_by)',
            [$control['id'], $freq, $method, $tester, $userId]
        );
        Audit::log('test.plan', 'control', $control['code'], ['frequency' => $freq]);
    }

    /** Test kaydı ekler; sonuç "etkin değil" ya da "kısmen" ise otomatik aksiyon açar. */
    public static function record(array $control, array $in, int $userId): array
    {
        $result = (string) ($in['result'] ?? '');
        $date = (string) ($in['tested_on'] ?? '');
        $notes = trim((string) ($in['notes'] ?? ''));
        if (!isset(self::RESULTS[$result]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $notes === '') {
            throw new \DomainException('Test tarihi, sonucu ve bulgular zorunlu.');
        }
        if ($date > date('Y-m-d')) {
            throw new \DomainException('Test tarihi ileri bir tarih olamaz.');
        }
        $evidence = ctype_digit((string) ($in['evidence_id'] ?? '')) && (int) $in['evidence_id'] > 0 ? (int) $in['evidence_id'] : null;

        return Db::tx(static function () use ($control, $result, $date, $notes, $evidence, $in, $userId): array {
            $id = Db::insert(
                'INSERT INTO control_tests (control_id, tested_on, tester_id, result, sample, notes, evidence_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$control['id'], $date, $userId, $result, mb_substr(trim((string) ($in['sample'] ?? '')), 0, 500) ?: null, $notes, $evidence]
            );
            Audit::log('test.record', 'control', $control['code'], ['result' => $result, 'test_id' => $id]);
            $action = null;
            if ($result !== 'effective') {
                $owner = (int) (Db::value(
                    'SELECT e.owner_user_id FROM soa_entries e JOIN soa_versions v ON v.id = e.soa_version_id
                      WHERE e.control_id = ? ORDER BY v.version_no DESC LIMIT 1', [$control['id']]) ?: $userId);
                $action = Actions::create([
                    'title'         => "{$control['code']} {$control['title']}: test sonucu " . mb_strtolower(self::RESULTS[$result]),
                    'description'   => $notes,
                    'source'        => 'test',
                    'test_id'       => (string) $id,
                    'control_id'    => (string) $control['id'],
                    'priority'      => $result === 'ineffective' ? 'high' : 'medium',
                    'owner_user_id' => (string) $owner,
                    'due_date'      => date('Y-m-d', strtotime($result === 'ineffective' ? '+30 days' : '+60 days')),
                ], $userId);
            }
            return ['id' => $id, 'action' => $action];
        });
    }

    public static function history(int $controlId): array
    {
        return Db::all(
            'SELECT t.*, u.name AS tester_name, e.title AS evidence_title,
                    (SELECT code FROM actions a WHERE a.test_id = t.id LIMIT 1) AS action_code
               FROM control_tests t
               JOIN users u ON u.id = t.tester_id
          LEFT JOIN evidence e ON e.id = t.evidence_id
              WHERE t.control_id = ?
           ORDER BY t.tested_on DESC, t.id DESC',
            [$controlId]
        );
    }

    /** Planı olan tüm kontroller, son test ve bir sonraki test tarihiyle. */
    public static function schedule(): array
    {
        return Db::all(
            "SELECT c.id, c.code, c.title, p.frequency_months, u.name AS tester_name,
                    lt.tested_on AS last_tested, lt.result AS last_result,
                    DATE_ADD(COALESCE(lt.tested_on, DATE(p.updated_at)), INTERVAL IF(lt.tested_on IS NULL, 0, p.frequency_months) MONTH) AS next_due
               FROM control_test_plans p
               JOIN controls c ON c.id = p.control_id
          LEFT JOIN users u ON u.id = p.tester_user_id
          LEFT JOIN control_tests lt ON lt.id = (
                    SELECT t.id FROM control_tests t WHERE t.control_id = c.id ORDER BY t.tested_on DESC, t.id DESC LIMIT 1)
           ORDER BY next_due, c.sort_key"
        );
    }

    public static function recent(int $limit = 20): array
    {
        return Db::all(
            'SELECT t.*, c.code, c.title, u.name AS tester_name FROM control_tests t
               JOIN controls c ON c.id = t.control_id JOIN users u ON u.id = t.tester_id
           ORDER BY t.tested_on DESC, t.id DESC LIMIT ' . max(1, $limit)
        );
    }
}
