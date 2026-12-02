<?php
declare(strict_types=1);

namespace Beyan;

/** İç denetim programı ve bulguları (ISO 27001 9.2). */
final class Audits
{
    public const STATUSES = [
        'planned'     => 'Planlandı',
        'in_progress' => 'Sürüyor',
        'completed'   => 'Tamamlandı',
        'cancelled'   => 'İptal',
    ];
    public const FINDING_TYPES = [
        'major_nc'    => 'Büyük uygunsuzluk',
        'minor_nc'    => 'Küçük uygunsuzluk',
        'observation' => 'Gözlem',
        'ofi'         => 'İyileştirme fırsatı',
    ];

    public static function create(array $in, int $userId): string
    {
        $title = trim((string) ($in['title'] ?? ''));
        $scope = trim((string) ($in['scope'] ?? ''));
        $lead = (int) ($in['lead_auditor_id'] ?? 0);
        $start = (string) ($in['planned_start'] ?? '');
        $end = (string) ($in['planned_end'] ?? '');
        if ($title === '' || $scope === '' || $lead <= 0 || !self::isDate($start) || !self::isDate($end)) {
            throw new \DomainException('Başlık, kapsam, baş denetçi ve tarihler zorunlu.');
        }
        if ($end < $start) {
            throw new \DomainException('Bitiş tarihi başlangıçtan önce olamaz.');
        }
        return Db::tx(static function () use ($in, $title, $scope, $lead, $start, $end, $userId): string {
            $code = Seq::next('DEN', 2, (int) substr($start, 0, 4));
            Db::insert(
                'INSERT INTO audits (code, title, scope, criteria, lead_auditor_id, planned_start, planned_end, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$code, mb_substr($title, 0, 200), $scope,
                 mb_substr(trim((string) ($in['criteria'] ?? '')) ?: 'ISO/IEC 27001:2022, kurum politikaları', 0, 500),
                 $lead, $start, $end, $userId]
            );
            Audit::log('audit.create', 'audit', $code);
            return $code;
        });
    }

    public static function get(string $code): ?array
    {
        return Db::one(
            'SELECT a.*, u.name AS lead_name FROM audits a JOIN users u ON u.id = a.lead_auditor_id WHERE a.code = ?',
            [$code]
        );
    }

    public static function list(): array
    {
        return Db::all(
            "SELECT a.*, u.name AS lead_name,
                    (SELECT COUNT(*) FROM audit_findings f WHERE f.audit_id = a.id) AS findings_n,
                    (SELECT COUNT(*) FROM audit_findings f WHERE f.audit_id = a.id AND f.type IN ('major_nc','minor_nc')) AS nc_n,
                    (SELECT COUNT(*) FROM audit_findings f WHERE f.audit_id = a.id AND f.status = 'open') AS open_n
               FROM audits a JOIN users u ON u.id = a.lead_auditor_id
           ORDER BY a.planned_start DESC"
        );
    }

    public static function start(array $a): void
    {
        Db::exec("UPDATE audits SET status = 'in_progress' WHERE id = ? AND status = 'planned'", [$a['id']]);
        Audit::log('audit.start', 'audit', $a['code']);
    }

    public static function complete(array $a, string $summary): void
    {
        if (trim($summary) === '') {
            throw new \DomainException('Denetim sonuç özeti yazılmalı.');
        }
        Db::exec("UPDATE audits SET status = 'completed', summary = ?, completed_at = NOW() WHERE id = ?", [$summary, $a['id']]);
        Audit::log('audit.complete', 'audit', $a['code']);
    }

    public static function cancel(array $a, string $note): void
    {
        if (trim($note) === '') {
            throw new \DomainException('İptal gerekçesi yazılmalı.');
        }
        Db::exec("UPDATE audits SET status = 'cancelled', summary = ? WHERE id = ?", [$note, $a['id']]);
        Audit::log('audit.cancel', 'audit', $a['code']);
    }

    /**
     * Denetçinin bağımsızlığı (9.2.2 c): baş denetçi, kapsamdaki bir kontrolün
     * sorumlusuysa uyarı verilir. Kural değil uyarı: küçük kurumlarda kaçınılmaz olabilir.
     */
    public static function independenceWarnings(array $audit): array
    {
        $v = Soa::workingVersion();
        if (!$v) {
            return [];
        }
        return Db::all(
            'SELECT DISTINCT c.code, c.title FROM audit_findings f
               JOIN controls c ON c.id = f.control_id
               JOIN soa_entries e ON e.control_id = c.id AND e.soa_version_id = ?
              WHERE f.audit_id = ? AND e.owner_user_id = ?
           ORDER BY c.code',
            [$v['id'], $audit['id'], $audit['lead_auditor_id']]
        );
    }

    public static function addFinding(array $audit, array $in, int $userId): string
    {
        $type = (string) ($in['type'] ?? '');
        $title = trim((string) ($in['title'] ?? ''));
        $desc = trim((string) ($in['description'] ?? ''));
        $control = ctype_digit((string) ($in['control_id'] ?? '')) && (int) $in['control_id'] > 0 ? (int) $in['control_id'] : null;
        $clause = ctype_digit((string) ($in['clause_id'] ?? '')) && (int) $in['clause_id'] > 0 ? (int) $in['clause_id'] : null;
        if (!isset(self::FINDING_TYPES[$type]) || $title === '' || $desc === '') {
            throw new \DomainException('Bulgu türü, başlık ve açıklama zorunlu.');
        }
        if ($control === null && $clause === null) {
            throw new \DomainException('Bulgu bir Ek A kontrolüne ya da bir maddeye bağlanmalı.');
        }
        return Db::tx(static function () use ($audit, $type, $title, $desc, $control, $clause, $userId): string {
            $code = Seq::next('BUL');
            Db::insert(
                'INSERT INTO audit_findings (code, audit_id, type, control_id, clause_id, title, description, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$code, $audit['id'], $type, $control, $clause, mb_substr($title, 0, 255), $desc, $userId]
            );
            Audit::log('finding.create', 'finding', $code, ['audit' => $audit['code'], 'type' => $type]);
            return $code;
        });
    }

    public static function findings(?int $auditId = null, bool $openOnly = false): array
    {
        $where = ['1=1'];
        $p = [];
        if ($auditId !== null) {
            $where[] = 'f.audit_id = ?';
            $p[] = $auditId;
        }
        if ($openOnly) {
            $where[] = "f.status = 'open'";
        }
        return Db::all(
            "SELECT f.*, a.code AS audit_code, c.code AS control_code, c.title AS control_title,
                    cl.code AS clause_code, cl.title AS clause_title,
                    (SELECT COUNT(*) FROM actions x WHERE x.finding_id = f.id) AS actions_n,
                    (SELECT COUNT(*) FROM actions x WHERE x.finding_id = f.id AND x.status = 'verified') AS verified_n
               FROM audit_findings f
               JOIN audits a ON a.id = f.audit_id
          LEFT JOIN controls c ON c.id = f.control_id
          LEFT JOIN clauses cl ON cl.id = f.clause_id
              WHERE " . implode(' AND ', $where) . "
           ORDER BY FIELD(f.status, 'open','closed'), FIELD(f.type, 'major_nc','minor_nc','observation','ofi'), f.id",
            $p
        );
    }

    public static function finding(string $code): ?array
    {
        return Db::one(
            'SELECT f.*, a.code AS audit_code, a.title AS audit_title, a.status AS audit_status,
                    c.code AS control_code, c.title AS control_title, cl.code AS clause_code, cl.title AS clause_title,
                    u.name AS created_name, cu.name AS closed_name
               FROM audit_findings f
               JOIN audits a ON a.id = f.audit_id
               JOIN users u ON u.id = f.created_by
          LEFT JOIN users cu ON cu.id = f.closed_by
          LEFT JOIN controls c ON c.id = f.control_id
          LEFT JOIN clauses cl ON cl.id = f.clause_id
              WHERE f.code = ?',
            [$code]
        );
    }

    public static function closeFinding(array $f, int $userId): void
    {
        Db::exec("UPDATE audit_findings SET status = 'closed', closed_by = ?, closed_at = NOW() WHERE id = ?", [$userId, $f['id']]);
        Audit::log('finding.close', 'finding', $f['code']);
    }

    private static function isDate(string $d): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
    }
}
