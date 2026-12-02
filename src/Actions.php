<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Aksiyon / düzeltici faaliyet yaşam döngüsü (ISO 27001 10.2):
 *   açık → devam ediyor → tamamlandı → doğrulandı
 *                       ↘ iptal
 * Etkinlik doğrulaması tamamlayandan farklı biri tarafından yapılır
 * (005_isms_triggers.sql). Doğrulanan aksiyon değiştirilemez.
 */
final class Actions
{
    public const STATUSES = [
        'open'        => 'Açık',
        'in_progress' => 'Devam ediyor',
        'done'        => 'Doğrulama bekliyor',
        'verified'    => 'Doğrulandı',
        'cancelled'   => 'İptal',
    ];
    public const SOURCES = [
        'gap'    => 'Boşluk (kontrol/madde)',
        'audit'  => 'İç denetim bulgusu',
        'test'   => 'Kontrol testi',
        'review' => 'Yönetimin gözden geçirmesi',
        'risk'   => 'Risk işleme (RiskOps)',
        'other'  => 'Diğer',
    ];
    public const PRIORITIES = ['high' => 'Yüksek', 'medium' => 'Orta', 'low' => 'Düşük'];

    public static function create(array $in, int $userId): string
    {
        $title = trim((string) ($in['title'] ?? ''));
        $source = (string) ($in['source'] ?? 'other');
        $owner = (int) ($in['owner_user_id'] ?? 0);
        $due = (string) ($in['due_date'] ?? '');
        if ($title === '' || !isset(self::SOURCES[$source]) || $owner <= 0 || !self::isDate($due)) {
            throw new \DomainException('Başlık, kaynak, sorumlu ve termin zorunlu.');
        }
        $priority = isset(self::PRIORITIES[$in['priority'] ?? '']) ? $in['priority'] : 'medium';
        $ref = static fn (string $k): ?int => ctype_digit((string) ($in[$k] ?? '')) && (int) $in[$k] > 0 ? (int) $in[$k] : null;
        $risk = strtoupper(trim((string) ($in['risk_code'] ?? '')));
        if ($risk !== '' && !preg_match('/^RISK-\d{4}-\d{4,}$/', $risk)) {
            throw new \DomainException('Risk kodu RISK-YYYY-NNNN biçiminde olmalı.');
        }

        return Db::tx(static function () use ($in, $title, $source, $owner, $due, $priority, $ref, $risk, $userId): string {
            $code = Seq::next('AKS');
            Db::insert(
                'INSERT INTO actions (code, title, description, source, priority, control_id, clause_id, finding_id,
                        review_id, test_id, risk_code, root_cause, owner_user_id, due_date, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$code, mb_substr($title, 0, 255), self::nn($in['description'] ?? null), $source, $priority,
                 $ref('control_id'), $ref('clause_id'), $ref('finding_id'), $ref('review_id'), $ref('test_id'),
                 $risk === '' ? null : $risk, self::nn($in['root_cause'] ?? null), $owner, $due, $userId]
            );
            Audit::log('action.create', 'action', $code, ['source' => $source]);
            return $code;
        });
    }

    public static function get(string $code): ?array
    {
        return Db::one(
            'SELECT a.*, o.name AS owner_name, cb.name AS completed_name, vb.name AS verified_name, cr.name AS created_name,
                    c.code AS control_code, c.title AS control_title, cl.code AS clause_code, cl.title AS clause_title,
                    f.code AS finding_code, f.title AS finding_title, r.code AS review_code, t.tested_on AS test_date
               FROM actions a
               JOIN users o ON o.id = a.owner_user_id
               JOIN users cr ON cr.id = a.created_by
          LEFT JOIN users cb ON cb.id = a.completed_by
          LEFT JOIN users vb ON vb.id = a.verified_by
          LEFT JOIN controls c ON c.id = a.control_id
          LEFT JOIN clauses cl ON cl.id = a.clause_id
          LEFT JOIN audit_findings f ON f.id = a.finding_id
          LEFT JOIN reviews r ON r.id = a.review_id
          LEFT JOIN control_tests t ON t.id = a.test_id
              WHERE a.code = ?',
            [$code]
        );
    }

    public static function list(array $f = []): array
    {
        $where = ['1=1'];
        $p = [];
        if (($f['status'] ?? '') === 'active') {
            $where[] = "a.status IN ('open','in_progress','done')";
        } elseif (isset(self::STATUSES[$f['status'] ?? ''])) {
            $where[] = 'a.status = ?';
            $p[] = $f['status'];
        }
        if (isset(self::SOURCES[$f['source'] ?? ''])) {
            $where[] = 'a.source = ?';
            $p[] = $f['source'];
        }
        if (ctype_digit((string) ($f['owner'] ?? ''))) {
            $where[] = 'a.owner_user_id = ?';
            $p[] = (int) $f['owner'];
        }
        if (($f['overdue'] ?? '') === '1') {
            $where[] = "a.status IN ('open','in_progress') AND a.due_date < CURDATE()";
        }
        if (($f['q'] ?? '') !== '') {
            $where[] = '(a.code LIKE ? OR a.title LIKE ?)';
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            array_push($p, $like, $like);
        }
        if (isset($f['control_id'])) {
            $where[] = 'a.control_id = ?';
            $p[] = (int) $f['control_id'];
        }
        if (isset($f['finding_id'])) {
            $where[] = 'a.finding_id = ?';
            $p[] = (int) $f['finding_id'];
        }
        if (isset($f['review_id'])) {
            $where[] = 'a.review_id = ?';
            $p[] = (int) $f['review_id'];
        }
        return Db::all(
            "SELECT a.*, o.name AS owner_name, c.code AS control_code, cl.code AS clause_code, f.code AS finding_code,
                    (a.status IN ('open','in_progress') AND a.due_date < CURDATE()) AS overdue
               FROM actions a
               JOIN users o ON o.id = a.owner_user_id
          LEFT JOIN controls c ON c.id = a.control_id
          LEFT JOIN clauses cl ON cl.id = a.clause_id
          LEFT JOIN audit_findings f ON f.id = a.finding_id
              WHERE " . implode(' AND ', $where) . "
           ORDER BY FIELD(a.status, 'open','in_progress','done','verified','cancelled'),
                    FIELD(a.priority, 'high','medium','low'), a.due_date",
            $p
        );
    }

    public static function update(array $a, array $in): void
    {
        $title = trim((string) ($in['title'] ?? ''));
        $due = (string) ($in['due_date'] ?? '');
        if ($title === '' || !self::isDate($due) || !ctype_digit((string) ($in['owner_user_id'] ?? ''))) {
            throw new \DomainException('Başlık, sorumlu ve termin zorunlu.');
        }
        Db::exec(
            'UPDATE actions SET title = ?, description = ?, root_cause = ?, priority = ?, owner_user_id = ?, due_date = ?
              WHERE id = ?',
            [mb_substr($title, 0, 255), self::nn($in['description'] ?? null), self::nn($in['root_cause'] ?? null),
             isset(self::PRIORITIES[$in['priority'] ?? '']) ? $in['priority'] : $a['priority'],
             (int) $in['owner_user_id'], $due, $a['id']]
        );
        Audit::log('action.update', 'action', $a['code']);
    }

    public static function start(array $a): void
    {
        Db::exec("UPDATE actions SET status = 'in_progress' WHERE id = ?", [$a['id']]);
        Audit::log('action.start', 'action', $a['code']);
    }

    public static function complete(array $a, string $note, int $userId): void
    {
        if (trim($note) === '') {
            throw new \DomainException('Ne yapıldığını anlatan bir tamamlama notu yazın.');
        }
        Db::exec(
            "UPDATE actions SET status = 'done', completion_note = ?, completed_by = ?, completed_at = NOW() WHERE id = ?",
            [$note, $userId, $a['id']]
        );
        Audit::log('action.complete', 'action', $a['code']);
    }

    public static function verify(array $a, string $note, int $userId): void
    {
        if (trim($note) === '') {
            throw new \DomainException('Etkinliğin nasıl doğrulandığını yazın.');
        }
        Db::exec(
            "UPDATE actions SET status = 'verified', verification_note = ?, verified_by = ?, verified_at = NOW() WHERE id = ?",
            [$note, $userId, $a['id']]
        );
        Audit::log('action.verify', 'action', $a['code']);
    }

    public static function reopen(array $a, string $note): void
    {
        if (trim($note) === '') {
            throw new \DomainException('Yeniden açma gerekçesi yazın.');
        }
        Db::exec(
            "UPDATE actions SET status = 'in_progress',
                    completion_note = CONCAT(COALESCE(completion_note, ''), '\n\n[Yeniden açıldı] ', ?)
              WHERE id = ?",
            [$note, $a['id']]
        );
        Audit::log('action.reopen', 'action', $a['code'], ['note' => $note]);
    }

    public static function cancel(array $a, string $note): void
    {
        if (trim($note) === '') {
            throw new \DomainException('İptal gerekçesi yazın.');
        }
        Db::exec("UPDATE actions SET status = 'cancelled', completion_note = ? WHERE id = ?", [$note, $a['id']]);
        Audit::log('action.cancel', 'action', $a['code'], ['note' => $note]);
    }

    public static function counts(): array
    {
        return Db::one(
            "SELECT SUM(status IN ('open','in_progress')) AS open_n,
                    SUM(status IN ('open','in_progress') AND due_date < CURDATE()) AS overdue_n,
                    SUM(status = 'done') AS to_verify_n,
                    SUM(status = 'verified') AS verified_n
               FROM actions"
        ) ?? [];
    }

    private static function nn(mixed $v): ?string
    {
        $v = trim((string) ($v ?? ''));
        return $v === '' ? null : $v;
    }

    private static function isDate(string $d): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
    }
}
