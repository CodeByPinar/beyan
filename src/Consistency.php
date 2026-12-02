<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Denetçinin ilk bakacağı tutarsızlıklar. Her bulgu:
 *   level: critical | high | medium | low
 *   code, control, title, message
 */
final class Consistency
{
    public const LEVELS = [
        'critical' => 'Kritik',
        'high'     => 'Yüksek',
        'medium'   => 'Orta',
        'low'      => 'Düşük',
    ];

    public static function findings(int $versionId): array
    {
        $warnDays = max(0, (int) setting('evidence_warn_days', '30'));
        $out = [];

        // 1) Hariç tutulmuş ama açık riske bağlı kontrol.
        foreach (Db::all(
            "SELECT c.code, c.title, GROUP_CONCAT(l.risk_code ORDER BY l.risk_code SEPARATOR ', ') AS risks
               FROM soa_entries e
               JOIN controls c ON c.id = e.control_id
               JOIN control_risk_links l ON l.control_id = e.control_id AND l.risk_open = 1
              WHERE e.soa_version_id = ? AND e.applicable = 0
           GROUP BY c.id, c.code, c.title, c.sort_key ORDER BY c.sort_key",
            [$versionId]
        ) as $r) {
            $out[] = self::f('critical', 'excluded_with_risk', $r,
                "Kapsam dışı bırakılmış, ancak açık risklerin azaltımı bu kontrole dayanıyor: {$r['risks']}.");
        }

        // 2) "Uygulandı" denmiş ama geçerli kanıtı yok.
        foreach (Db::all(
            "SELECT c.code, c.title
               FROM soa_entries e JOIN controls c ON c.id = e.control_id
              WHERE e.soa_version_id = ? AND e.applicable = 1 AND e.impl_status = 'implemented'
                AND NOT EXISTS (
                    SELECT 1 FROM evidence_control ec JOIN evidence ev ON ev.id = ec.evidence_id
                     WHERE ec.control_id = e.control_id AND ev.deleted_at IS NULL
                       AND (ev.valid_until IS NULL OR ev.valid_until >= CURDATE()))
           ORDER BY c.sort_key",
            [$versionId]
        ) as $r) {
            $out[] = self::f('high', 'implemented_without_evidence', $r,
                'Uygulandı olarak işaretli, ancak geçerli bir kanıt bağlı değil.');
        }

        // 3) Hedef tarihi geçmiş, hâlâ tamamlanmamış.
        foreach (Db::all(
            "SELECT c.code, c.title, e.target_date
               FROM soa_entries e JOIN controls c ON c.id = e.control_id
              WHERE e.soa_version_id = ? AND e.applicable = 1
                AND e.impl_status IN ('not_started','partial') AND e.target_date < CURDATE()
           ORDER BY c.sort_key",
            [$versionId]
        ) as $r) {
            $out[] = self::f('high', 'overdue', $r, 'Hedef tarih (' . fmt_date($r['target_date']) . ') geçti, kontrol henüz tamamlanmadı.');
        }

        // 4) Uygulanabilir bir kontrolün kanıtının süresi dolmuş ya da dolmak üzere.
        foreach (Db::all(
            "SELECT c.code, c.title, ev.title AS ev_title, ev.valid_until
               FROM soa_entries e
               JOIN controls c ON c.id = e.control_id
               JOIN evidence_control ec ON ec.control_id = e.control_id
               JOIN evidence ev ON ev.id = ec.evidence_id AND ev.deleted_at IS NULL
              WHERE e.soa_version_id = ? AND e.applicable = 1
                AND ev.valid_until IS NOT NULL AND ev.valid_until <= CURDATE() + INTERVAL ? DAY
           ORDER BY ev.valid_until, c.sort_key",
            [$versionId, $warnDays]
        ) as $r) {
            $expired = $r['valid_until'] < date('Y-m-d');
            $out[] = self::f('medium', $expired ? 'evidence_expired' : 'evidence_expiring', $r,
                "“{$r['ev_title']}” kanıtının geçerliliği " . fmt_date($r['valid_until'])
                . ($expired ? ' tarihinde sona erdi.' : ' tarihinde sona eriyor.'));
        }

        // 5) Uygulanabilir ama sorumlusu yok / tamamlanmamış ve hedef tarihi yok.
        foreach (Db::all(
            "SELECT c.code, c.title, e.owner_user_id, e.target_date, e.impl_status
               FROM soa_entries e JOIN controls c ON c.id = e.control_id
              WHERE e.soa_version_id = ? AND e.applicable = 1
                AND (e.owner_user_id IS NULL
                     OR (e.impl_status IN ('not_started','partial') AND e.target_date IS NULL))
           ORDER BY c.sort_key",
            [$versionId]
        ) as $r) {
            $msg = $r['owner_user_id'] === null ? 'Sorumlu atanmamış.' : 'Tamamlanmamış, ancak hedef tarihi yok.';
            $out[] = self::f('low', 'missing_owner_or_date', $r, $msg);
        }

        $order = array_flip(array_keys(self::LEVELS));
        usort($out, static fn ($x, $y) => $order[$x['level']] <=> $order[$y['level']]);
        return $out;
    }

    public static function counts(array $findings): array
    {
        $c = array_fill_keys(array_keys(self::LEVELS), 0);
        foreach ($findings as $f) {
            $c[$f['level']]++;
        }
        return $c;
    }

    private static function f(string $level, string $code, array $row, string $message): array
    {
        return ['level' => $level, 'code' => $code, 'control' => $row['code'], 'title' => $row['title'], 'message' => $message];
    }
}
