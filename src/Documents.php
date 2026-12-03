<?php
declare(strict_types=1);

namespace Beyan;

/** Belgelenmiş bilgi kaydı (ISO 27001 7.5): politika, prosedür, plan... */
final class Documents
{
    public const TYPES = [
        'policy'    => 'Politika',
        'procedure' => 'Prosedür',
        'standard'  => 'Standart',
        'plan'      => 'Plan',
        'guideline' => 'Kılavuz',
        'record'    => 'Kayıt',
    ];
    public const STATUSES = ['draft' => 'Taslak', 'active' => 'Yürürlükte', 'retired' => 'Yürürlükten kalktı'];
    public const CLASSES = ['public' => 'Genel', 'internal' => 'Kuruma özel', 'confidential' => 'Gizli', 'restricted' => 'Çok gizli'];

    public static function list(array $f = []): array
    {
        $where = ['1=1'];
        $p = [];
        if (isset(self::TYPES[$f['type'] ?? ''])) {
            $where[] = 'd.doc_type = ?';
            $p[] = $f['type'];
        }
        if (isset(self::STATUSES[$f['status'] ?? ''])) {
            $where[] = 'd.status = ?';
            $p[] = $f['status'];
        }
        if (($f['due'] ?? '') === '1') {
            $where[] = "d.status = 'active' AND d.next_review < CURDATE()";
        }
        return Db::all(
            "SELECT d.*, o.name AS owner_name,
                    (d.status = 'active' AND d.next_review < CURDATE()) AS review_overdue,
                    (SELECT GROUP_CONCAT(c.code ORDER BY c.sort_key SEPARATOR ', ') FROM document_control dc
                       JOIN controls c ON c.id = dc.control_id WHERE dc.document_id = d.id) AS controls,
                    (SELECT GROUP_CONCAT(cl.code ORDER BY cl.sort_key SEPARATOR ', ') FROM document_clause dl
                       JOIN clauses cl ON cl.id = dl.clause_id WHERE dl.document_id = d.id) AS clauses
               FROM documents d JOIN users o ON o.id = d.owner_user_id
              WHERE " . implode(' AND ', $where) . "
           ORDER BY FIELD(d.status, 'active','draft','retired'), d.code",
            $p
        );
    }

    public static function get(string $code): ?array
    {
        return Db::one(
            'SELECT d.*, o.name AS owner_name, a.name AS approver_name, e.title AS evidence_title
               FROM documents d JOIN users o ON o.id = d.owner_user_id
          LEFT JOIN users a ON a.id = d.approved_by
          LEFT JOIN evidence e ON e.id = d.evidence_id AND e.deleted_at IS NULL
              WHERE d.code = ?',
            [$code]
        );
    }

    public static function save(?array $doc, array $in, int $userId): string
    {
        // Kod değiştirilemez: güncellemede kayıttaki kod kullanılır.
        $code = $doc !== null ? (string) $doc['code'] : strtoupper(trim((string) ($in['code'] ?? '')));
        $title = trim((string) ($in['title'] ?? ''));
        $type = (string) ($in['doc_type'] ?? '');
        $version = trim((string) ($in['version'] ?? ''));
        $owner = (int) ($in['owner_user_id'] ?? 0);
        if (!preg_match('/^[A-Z]{2,5}-\d{2,4}$/', $code) || $title === '' || !isset(self::TYPES[$type]) || $version === '' || $owner <= 0) {
            throw new \DomainException('Kod (ör. POL-001), başlık, tür, sürüm ve sorumlu zorunlu.');
        }
        $class = isset(self::CLASSES[$in['classification'] ?? '']) ? $in['classification'] : 'internal';
        $months = (int) ($in['review_months'] ?? ($doc['review_months'] ?? 12));
        $months = in_array($months, [6, 12, 24, 36], true) ? $months : 12;
        $evidence = ctype_digit((string) ($in['evidence_id'] ?? '')) && (int) $in['evidence_id'] > 0 ? (int) $in['evidence_id'] : null;
        $summary = trim((string) ($in['summary'] ?? '')) ?: null;
        $ack = !empty($in['requires_ack']) ? 1 : 0;
        $controls = array_filter(array_map('intval', (array) ($in['controls'] ?? [])));
        $clauses = array_filter(array_map('intval', (array) ($in['clauses'] ?? [])));

        return Db::tx(static function () use ($doc, $code, $title, $type, $version, $owner, $class, $months, $evidence, $summary, $ack, $controls, $clauses, $userId): string {
            if ($doc === null) {
                if (Db::value('SELECT 1 FROM documents WHERE code = ?', [$code])) {
                    throw new \DomainException("$code kodu zaten kullanılıyor.");
                }
                $id = Db::insert(
                    'INSERT INTO documents (code, title, doc_type, version, classification, owner_user_id, review_months,
                            evidence_id, summary, requires_ack, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$code, mb_substr($title, 0, 200), $type, mb_substr($version, 0, 20), $class, $owner, $months, $evidence, $summary, $ack, $userId]
                );
                Audit::log('document.create', 'document', $code);
            } else {
                $id = (int) $doc['id'];
                $versionChanged = $version !== $doc['version'];
                Db::exec(
                    'UPDATE documents SET title = ?, doc_type = ?, version = ?, classification = ?, owner_user_id = ?,
                            review_months = ?, evidence_id = ?, summary = ?, requires_ack = ?, updated_by = ?' .
                    // Yeni sürüm onay gerektirir: yürürlükteyse taslağa düşer.
                    ($versionChanged ? ", status = IF(status = 'active', 'draft', status), approved_by = NULL, approved_on = NULL" : '') .
                    ' WHERE id = ?',
                    [mb_substr($title, 0, 200), $type, mb_substr($version, 0, 20), $class, $owner, $months, $evidence, $summary, $ack, $userId, $id]
                );
                Audit::log('document.update', 'document', $doc['code'], ['version' => $version]);
                $code = $doc['code'];
            }
            Db::exec('DELETE FROM document_control WHERE document_id = ?', [$id]);
            foreach (array_unique($controls) as $c) {
                Db::exec('INSERT INTO document_control (document_id, control_id) VALUES (?, ?)', [$id, $c]);
            }
            Db::exec('DELETE FROM document_clause WHERE document_id = ?', [$id]);
            foreach (array_unique($clauses) as $c) {
                Db::exec('INSERT INTO document_clause (document_id, clause_id) VALUES (?, ?)', [$id, $c]);
            }
            return $code;
        });
    }

    /** Onay: onaylayan, dokümanın sahibinden farklı olmalı. */
    public static function approve(array $doc, int $userId): void
    {
        if ((int) $doc['owner_user_id'] === $userId) {
            throw new \DomainException('Görevler ayrılığı: doküman sahibi kendi dokümanını onaylayamaz.');
        }
        Db::exec(
            "UPDATE documents SET status = 'active', approved_by = ?, approved_on = CURDATE(),
                    next_review = DATE_ADD(CURDATE(), INTERVAL review_months MONTH) WHERE id = ?",
            [$userId, $doc['id']]
        );
        Audit::log('document.approve', 'document', $doc['code'], ['version' => $doc['version']]);
    }

    /** Gözden geçirildi, değişiklik gerekmedi: bir sonraki gözden geçirme tarihi ileri alınır. */
    public static function markReviewed(array $doc): void
    {
        if ($doc['status'] !== 'active') {
            throw new \DomainException('Yalnızca yürürlükteki doküman gözden geçirilebilir.');
        }
        Db::exec('UPDATE documents SET next_review = DATE_ADD(CURDATE(), INTERVAL review_months MONTH) WHERE id = ?', [$doc['id']]);
        Audit::log('document.reviewed', 'document', $doc['code']);
    }

    public static function retire(array $doc): void
    {
        Db::exec("UPDATE documents SET status = 'retired' WHERE id = ?", [$doc['id']]);
        Audit::log('document.retire', 'document', $doc['code']);
    }

    public static function linkedIds(int $docId): array
    {
        return [
            'controls' => array_map('intval', array_column(Db::all('SELECT control_id FROM document_control WHERE document_id = ?', [$docId]), 'control_id')),
            'clauses'  => array_map('intval', array_column(Db::all('SELECT clause_id FROM document_clause WHERE document_id = ?', [$docId]), 'clause_id')),
        ];
    }

    public static function forControl(int $controlId): array
    {
        return Db::all(
            "SELECT d.* FROM documents d JOIN document_control dc ON dc.document_id = d.id
              WHERE dc.control_id = ? AND d.status <> 'retired' ORDER BY d.code",
            [$controlId]
        );
    }

    public static function forClause(int $clauseId): array
    {
        return Db::all(
            "SELECT d.* FROM documents d JOIN document_clause dc ON dc.document_id = d.id
              WHERE dc.clause_id = ? AND d.status <> 'retired' ORDER BY d.code",
            [$clauseId]
        );
    }
}
