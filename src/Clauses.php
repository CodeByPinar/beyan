<?php
declare(strict_types=1);

namespace Beyan;

/** ISO 27001 4–10. maddeleri: yönetim sisteminin kendisi. */
final class Clauses
{
    public const SECTIONS = [
        4  => 'Kuruluşun bağlamı',
        5  => 'Liderlik',
        6  => 'Planlama',
        7  => 'Destek',
        8  => 'Operasyon',
        9  => 'Performans değerlendirme',
        10 => 'İyileştirme',
    ];

    public static function all(): array
    {
        return Db::all(
            "SELECT cl.*, s.status, s.owner_user_id, s.notes, s.updated_at, u.name AS owner_name,
                    (SELECT COUNT(*) FROM evidence_clause ec JOIN evidence e ON e.id = ec.evidence_id
                      WHERE ec.clause_id = cl.id AND e.deleted_at IS NULL) AS evidence_n,
                    (SELECT COUNT(*) FROM document_clause dc JOIN documents d ON d.id = dc.document_id
                      WHERE dc.clause_id = cl.id AND d.status = 'active') AS documents_n,
                    (SELECT COUNT(*) FROM audit_findings f WHERE f.clause_id = cl.id AND f.status = 'open') AS findings_n
               FROM clauses cl
               JOIN clause_status s ON s.clause_id = cl.id
          LEFT JOIN users u ON u.id = s.owner_user_id
           ORDER BY cl.sort_key"
        );
    }

    public static function get(string $code): ?array
    {
        return Db::one(
            'SELECT cl.*, s.status, s.owner_user_id, s.notes, s.updated_at, u.name AS owner_name, ub.name AS updated_name
               FROM clauses cl
               JOIN clause_status s ON s.clause_id = cl.id
          LEFT JOIN users u ON u.id = s.owner_user_id
          LEFT JOIN users ub ON ub.id = s.updated_by
              WHERE cl.code = ?',
            [$code]
        );
    }

    public static function save(array $clause, array $in, int $userId): void
    {
        $status = array_key_exists($in['status'] ?? '', IMPL_STATUSES) ? $in['status'] : 'not_started';
        $owner = ctype_digit((string) ($in['owner_user_id'] ?? '')) && (int) $in['owner_user_id'] > 0 ? (int) $in['owner_user_id'] : null;
        $notes = trim((string) ($in['notes'] ?? ''));
        Db::exec('UPDATE clause_status SET status = ?, owner_user_id = ?, notes = ?, updated_by = ? WHERE clause_id = ?',
            [$status, $owner, $notes === '' ? null : $notes, $userId, $clause['id']]);
        Audit::log('clause.update', 'clause', $clause['code'], ['status' => $status]);
    }

    public static function evidence(int $clauseId): array
    {
        return Db::all(
            'SELECT e.* FROM evidence e JOIN evidence_clause ec ON ec.evidence_id = e.id
              WHERE ec.clause_id = ? AND e.deleted_at IS NULL ORDER BY e.uploaded_at DESC',
            [$clauseId]
        );
    }

    public static function options(): array
    {
        return Db::all('SELECT id, code, title FROM clauses ORDER BY sort_key');
    }
}
