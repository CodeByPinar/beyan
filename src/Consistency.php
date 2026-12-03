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
               JOIN " . Risks::OPEN_LINKS . " l ON l.control_id = e.control_id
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

        // 6) Açık büyük uygunsuzluk (kontrole bağlı olanlar kontrolle, maddeye bağlı olanlar maddeyle).
        foreach (Db::all(
            "SELECT f.code AS finding, f.title AS ftitle, COALESCE(c.code, CONCAT('Madde ', cl.code)) AS code,
                    COALESCE(c.title, cl.title) AS title
               FROM audit_findings f LEFT JOIN controls c ON c.id = f.control_id LEFT JOIN clauses cl ON cl.id = f.clause_id
              WHERE f.type = 'major_nc' AND f.status = 'open'"
        ) as $r) {
            $out[] = self::f('critical', 'open_major_nc', $r, "Açık büyük uygunsuzluk {$r['finding']}: {$r['ftitle']}.");
        }

        // 7) "Uygulandı" ama son etkinlik testi başarısız.
        foreach (Db::all(
            "SELECT c.code, c.title, t.tested_on
               FROM soa_entries e JOIN controls c ON c.id = e.control_id
               JOIN control_tests t ON t.id = (SELECT t2.id FROM control_tests t2 WHERE t2.control_id = c.id
                                                ORDER BY t2.tested_on DESC, t2.id DESC LIMIT 1)
              WHERE e.soa_version_id = ? AND e.applicable = 1 AND e.impl_status = 'implemented' AND t.result = 'ineffective'",
            [$versionId]
        ) as $r) {
            $out[] = self::f('high', 'implemented_but_ineffective', $r,
                'Uygulandı olarak işaretli, ancak son etkinlik testi (' . fmt_date($r['tested_on']) . ') “etkin değil” sonucu verdi.');
        }

        // 8) Test planı olan kontrolün testi gecikmiş.
        foreach (ControlTests::schedule() as $s) {
            if ($s['next_due'] < date('Y-m-d')) {
                $out[] = self::f('medium', 'test_overdue', $s, $s['last_tested']
                    ? 'Etkinlik testi gecikmiş: son test ' . fmt_date($s['last_tested']) . ', planlanan ' . fmt_date($s['next_due']) . '.'
                    : 'Test planı var, ancak kontrol hiç test edilmemiş.');
            }
        }

        // 9) Gözden geçirme tarihi geçmiş yürürlükteki doküman, bağlı kontrol üzerinden.
        foreach (Db::all(
            "SELECT d.code AS doc, d.title AS dtitle, d.next_review, c.code, c.title
               FROM documents d JOIN document_control dc ON dc.document_id = d.id JOIN controls c ON c.id = dc.control_id
              WHERE d.status = 'active' AND d.next_review < CURDATE()
           GROUP BY d.id ORDER BY d.next_review"
        ) as $r) {
            $out[] = self::f('medium', 'document_review_overdue', $r,
                "{$r['doc']} “{$r['dtitle']}” gözden geçirme tarihi (" . fmt_date($r['next_review']) . ') geçti.');
        }

        // 10) Gecikmiş yüksek öncelikli aksiyon.
        foreach (Db::all(
            "SELECT a.code AS action, a.title AS atitle, a.due_date, COALESCE(c.code, CONCAT('Madde ', cl.code), a.code) AS code,
                    COALESCE(c.title, cl.title, '') AS title
               FROM actions a LEFT JOIN controls c ON c.id = a.control_id LEFT JOIN clauses cl ON cl.id = a.clause_id
              WHERE a.status IN ('open','in_progress') AND a.priority = 'high' AND a.due_date < CURDATE()
           ORDER BY a.due_date"
        ) as $r) {
            $out[] = self::f('high', 'action_overdue', $r, "Yüksek öncelikli aksiyon {$r['action']} termini (" . fmt_date($r['due_date']) . ') geçti.');
        }

        // 11) İştahı aşan, işleme kararı verilmemiş risk.
        $ap = Risks::appetite();
        foreach (Db::all("SELECT code, title, inherent_score FROM risks WHERE status = 'open' AND inherent_score > ? ORDER BY inherent_score DESC", [$ap]) as $r) {
            $out[] = self::f('high', 'risk_undecided', $r, "Doğal risk {$r['inherent_score']} (iştah $ap) — işleme kararı verilmemiş.", "/risks/{$r['code']}");
        }

        // 12) İşleme planının hedef tarihi geçmiş risk.
        foreach (Db::all("SELECT code, title, target_date FROM risks WHERE status = 'treating' AND target_date < CURDATE() ORDER BY target_date") as $r) {
            $out[] = self::f('medium', 'risk_plan_late', $r, 'Risk işleme planının hedef tarihi (' . fmt_date($r['target_date']) . ') geçti.', "/risks/{$r['code']}");
        }

        // 13) Kabul edilmiş riskin periyodik gözden geçirmesi gecikmiş.
        foreach (Db::all("SELECT code, title, next_review FROM risks WHERE status = 'accepted' AND next_review < CURDATE() ORDER BY next_review") as $r) {
            $out[] = self::f('medium', 'risk_review_overdue', $r, 'Kabul edilmiş riskin gözden geçirmesi (' . fmt_date($r['next_review']) . ') gecikmiş.', "/risks/{$r['code']}");
        }

        // 14) KVKK 72 saatlik bildirim süresi aşılmış kişisel veri ihlali.
        foreach (Db::all("SELECT code, title, notify_deadline FROM incidents WHERE personal_data_breach = 1 AND authority_notified_at IS NULL
                            AND not_notifiable_reason IS NULL AND notify_deadline < NOW()") as $r) {
            $out[] = self::f('critical', 'kvkk_deadline', $r, 'Kişisel veri ihlali: Kurul bildirim süresi ' . fmt_date($r['notify_deadline'], true) . ' tarihinde doldu.', "/incidents/{$r['code']}");
        }

        // 15) SoA'da "uygulandı" denen kontrol son 12 ayda yüksek/kritik bir olayda yetersiz kalmış.
        foreach (Db::all(
            "SELECT c.code, c.title, GROUP_CONCAT(i.code ORDER BY i.detected_at SEPARATOR ', ') AS incidents
               FROM incident_controls ic JOIN incidents i ON i.id = ic.incident_id JOIN controls c ON c.id = ic.control_id
               JOIN soa_entries e ON e.control_id = c.id AND e.soa_version_id = ? AND e.applicable = 1 AND e.impl_status = 'implemented'
              WHERE i.severity IN ('high','critical') AND i.detected_at >= NOW() - INTERVAL 12 MONTH
           GROUP BY c.id, c.code, c.title, c.sort_key ORDER BY c.sort_key",
            [$versionId]
        ) as $r) {
            $out[] = self::f('medium', 'incident_vs_implemented', $r, "\"Uygulandı\" olarak beyan edilmiş, ancak şu olaylarda yetersiz kaldı: {$r['incidents']}. Etkinliği yeniden test edin.");
        }

        // 16) Etkin tedarikçi: eksik sözleşme maddesi ya da gecikmiş değerlendirme.
        foreach (Suppliers::list(['status' => 'active']) as $s) {
            $row = ['code' => $s['code'], 'title' => $s['name']];
            if ($miss = Suppliers::missingClauses($s)) {
                $out[] = self::f('high', 'supplier_clauses', $row, 'Sözleşmede eksik güvenlik maddesi: '
                    . implode(', ', array_map(static fn ($c) => Suppliers::CLAUSES[$c], $miss)) . ' (5.20).', "/suppliers/{$s['code']}");
            }
            if ($s['review_due']) {
                $out[] = self::f('medium', 'supplier_review', $row, $s['next_review']
                    ? 'Tedarikçi değerlendirmesi ' . fmt_date($s['next_review']) . ' tarihinde yenilenmeliydi (5.22).'
                    : 'Etkin tedarikçinin geçerli bir değerlendirmesi yok (5.22).', "/suppliers/{$s['code']}");
            }
        }

        // 17) Eğitim uyumu hedefin altında.
        $tm = Training::matrix();
        $target = (int) setting('training_target', '90');
        if ($tm['required'] > 0 && $tm['pct'] < $target) {
            $out[] = self::f($tm['pct'] < $target - 20 ? 'high' : 'medium', 'training_below_target', ['code' => 'Eğitim', 'title' => 'Eğitim matrisi'],
                "Zorunlu eğitim uyumu %{$tm['pct']}, hedef %$target (7.2, 7.3).", '/training');
        }

        // 18) Mevzuat gereksinimi, SoA'da hariç tutulmuş bir kontrole dayanıyor.
        foreach (Frameworks::conflicts() as $c) {
            $out[] = self::f('high', 'framework_conflict', ['code' => $c['fw']['code'] . ' ' . $c['req']['ref'], 'title' => $c['req']['title']],
                'Uygulanabilir gereksinim, SoA\'da hariç tutulan kontrole dayanıyor: ' . implode(', ', $c['req']['conflicts']) . '.',
                "/compliance/{$c['fw']['code']}/{$c['req']['id']}");
        }

        // 19) Yüksek kritik ya da kişisel veri içeren varlık için risk değerlendirmesi yok.
        foreach (Db::all("SELECT a.code, a.name AS title FROM assets a WHERE a.status = 'active' AND (a.criticality = 3 OR a.personal_data = 1)
                            AND NOT EXISTS (SELECT 1 FROM risk_assets ra JOIN risks r ON r.id = ra.risk_id WHERE ra.asset_id = a.id AND r.status <> 'closed')
                          ORDER BY a.code") as $r) {
            $out[] = self::f('low', 'asset_unassessed', $r, 'Kritik ya da kişisel veri içeren varlık için risk değerlendirmesi yok (8.2).', "/inventory/{$r['code']}");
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

    private static function f(string $level, string $code, array $row, string $message, ?string $url = null): array
    {
        $ref = (string) $row['code'];
        $url ??= match (true) {
            str_starts_with($ref, 'Madde ') => '/clauses/' . substr($ref, 6),
            str_starts_with($ref, 'AKS-')   => '/actions/' . $ref,
            default                         => '/controls/' . $ref,
        };
        return ['level' => $level, 'code' => $code, 'control' => $ref, 'title' => $row['title'], 'message' => $message, 'url' => $url];
    }
}
