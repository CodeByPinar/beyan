<?php
declare(strict_types=1);

namespace Beyan;

/**
 * SoA sürüm yaşam döngüsü:
 *   taslak → incelemede → onaylı → (yeni sürüm onaylanınca) eski sürüm
 *   incelemede → taslak (reddedilirse)
 *
 * Geçişlerin kuralları 002_triggers.sql'de; bu sınıf yalnızca doğru
 * sırada doğru alanları yazar. Kuralı atlamaya çalışan bir kod yolu
 * olsa bile veritabanı reddeder.
 */
final class Soa
{
    public static function version(int $versionNo): ?array
    {
        return Db::one('SELECT * FROM soa_versions WHERE version_no = ?', [$versionNo]);
    }

    public static function openVersion(): ?array
    {
        return Db::one("SELECT * FROM soa_versions WHERE status IN ('draft','in_review')");
    }

    public static function currentApproved(): ?array
    {
        return Db::one("SELECT * FROM soa_versions WHERE status = 'approved'");
    }

    /** Panelde ve kontrol listesinde gösterilecek sürüm: açık sürüm varsa o, yoksa onaylı. */
    public static function workingVersion(): ?array
    {
        return self::openVersion() ?? self::currentApproved();
    }

    public static function versions(): array
    {
        return Db::all(
            'SELECT v.*, c.name AS created_name, s.name AS submitted_name, a.name AS approved_name
               FROM soa_versions v
               JOIN users c ON c.id = v.created_by
          LEFT JOIN users s ON s.id = v.submitted_by
          LEFT JOIN users a ON a.id = v.approved_by
           ORDER BY v.version_no DESC'
        );
    }

    /** Yeni taslak: onaylı sürüm varsa onun kopyası, yoksa 93 boş kayıt. */
    public static function createDraft(int $userId): int
    {
        return Db::tx(static function () use ($userId): int {
            $base = self::currentApproved();
            $next = (int) Db::value('SELECT COALESCE(MAX(version_no), 0) + 1 FROM soa_versions');
            $scope = $base['scope_text'] ?? 'Bu bildirgenin kapsadığı birimler, lokasyonlar ve sistemler.';

            $id = Db::insert(
                'INSERT INTO soa_versions (version_no, scope_text, based_on_id, created_by) VALUES (?, ?, ?, ?)',
                [$next, $scope, $base['id'] ?? null, $userId]
            );

            if ($base) {
                Db::exec(
                    'INSERT INTO soa_entries (soa_version_id, control_id, applicable, reason_risk, reason_legal,
                            reason_contract, reason_business, justification, impl_status, owner_user_id,
                            target_date, updated_by)
                     SELECT ?, control_id, applicable, reason_risk, reason_legal, reason_contract,
                            reason_business, justification, impl_status, owner_user_id, target_date, ?
                       FROM soa_entries WHERE soa_version_id = ?',
                    [$id, $userId, $base['id']]
                );
            } else {
                Db::exec(
                    'INSERT INTO soa_entries (soa_version_id, control_id, updated_by)
                     SELECT ?, id, ? FROM controls',
                    [$id, $userId]
                );
            }
            self::syncRiskReasons($id);
            Audit::log('soa.create_draft', 'soa_version', (string) $next, ['based_on' => $base['version_no'] ?? null]);
            return $next;
        });
    }

    public static function updateScope(int $versionId, string $scope): void
    {
        Db::exec("UPDATE soa_versions SET scope_text = ? WHERE id = ? AND status = 'draft'", [$scope, $versionId]);
        Audit::log('soa.update_scope', 'soa_version', (string) $versionId);
    }

    public static function deleteDraft(array $version): void
    {
        Db::tx(static function () use ($version): void {
            Db::exec('DELETE FROM soa_entries WHERE soa_version_id = ?', [$version['id']]);
            Db::exec('DELETE FROM soa_versions WHERE id = ?', [$version['id']]);
            Audit::log('soa.delete_draft', 'soa_version', (string) $version['version_no']);
        });
    }

    public static function submit(array $version, int $userId): void
    {
        Db::tx(static function () use ($version, $userId): void {
            self::syncRiskReasons((int) $version['id']);
            $missing = self::incompleteCount((int) $version['id']);
            if ($missing > 0) {
                throw new \DomainException("$missing kontrolde eksik bilgi var; onaya sunulamaz.");
            }
            Db::exec(
                "UPDATE soa_versions SET status = 'in_review', submitted_by = ?, submitted_at = NOW(), review_note = NULL
                  WHERE id = ?",
                [$userId, $version['id']]
            );
            Audit::log('soa.submit', 'soa_version', (string) $version['version_no']);
        });
    }

    public static function reject(array $version, string $note): void
    {
        Db::exec(
            "UPDATE soa_versions SET status = 'draft', submitted_by = NULL, submitted_at = NULL, review_note = ?
              WHERE id = ?",
            [$note, $version['id']]
        );
        Audit::log('soa.reject', 'soa_version', (string) $version['version_no'], ['note' => $note]);
    }

    public static function approve(array $version, int $userId): string
    {
        return Db::tx(static function () use ($version, $userId): string {
            $hash = self::contentHash((int) $version['id']);
            // Önce eskiyi emekliye ayır: UNIQUE(open_flag) açık sürümleri,
            // tetikleyici de onaylı sürümün yalnızca 'superseded' olmasını denetler.
            Db::exec("UPDATE soa_versions SET status = 'superseded' WHERE status = 'approved'");
            Db::exec(
                "UPDATE soa_versions SET status = 'approved', approved_by = ?, approved_at = NOW(), content_sha256 = ?
                  WHERE id = ?",
                [$userId, $hash, $version['id']]
            );
            Audit::log('soa.approve', 'soa_version', (string) $version['version_no'], ['sha256' => $hash]);
            return $hash;
        });
    }

    public static function incompleteCount(int $versionId): int
    {
        return (int) Db::value(
            'SELECT COUNT(*) FROM soa_entries
              WHERE soa_version_id = ?
                AND (applicable IS NULL
                     OR justification IS NULL OR TRIM(justification) = \'\'
                     OR (applicable = 1 AND (impl_status IS NULL
                         OR reason_risk + reason_legal + reason_contract + reason_business = 0)))',
            [$versionId]
        );
    }

    public static function entries(int $versionId): array
    {
        return Db::all(
            'SELECT e.*, c.code, c.title, c.theme, c.sort_key, u.name AS owner_name
               FROM soa_entries e
               JOIN controls c ON c.id = e.control_id
          LEFT JOIN users u ON u.id = e.owner_user_id
              WHERE e.soa_version_id = ?
           ORDER BY c.sort_key',
            [$versionId]
        );
    }

    public static function entry(int $versionId, int $controlId): ?array
    {
        return Db::one(
            'SELECT e.*, u.name AS owner_name FROM soa_entries e
          LEFT JOIN users u ON u.id = e.owner_user_id
              WHERE e.soa_version_id = ? AND e.control_id = ?',
            [$versionId, $controlId]
        );
    }

    /**
     * Taslak kaydını günceller. "Risk" gerekçesi elle seçilmez: kontrol
     * açık bir riske bağlıysa ve uygulanabilirse otomatik işaretlenir.
     */
    public static function saveEntry(int $versionId, int $controlId, array $in, int $userId): void
    {
        $applicable = match ($in['applicable'] ?? '') {
            '1' => 1,
            '0' => 0,
            default => null,
        };
        $impl = array_key_exists($in['impl_status'] ?? '', IMPL_STATUSES) ? $in['impl_status'] : null;
        $owner = ctype_digit((string) ($in['owner_user_id'] ?? '')) ? (int) $in['owner_user_id'] : null;
        $target = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($in['target_date'] ?? '')) ? $in['target_date'] : null;
        $justification = trim((string) ($in['justification'] ?? ''));
        if (mb_strlen($justification) > 4000) {
            throw new \DomainException('Gerekçe en fazla 4000 karakter olabilir.');
        }

        $reasons = [
            'reason_legal'    => !empty($in['reason_legal']) ? 1 : 0,
            'reason_contract' => !empty($in['reason_contract']) ? 1 : 0,
            'reason_business' => !empty($in['reason_business']) ? 1 : 0,
        ];
        $reasons['reason_risk'] = self::hasOpenRisk($controlId) ? 1 : 0;

        if ($applicable !== 1) {
            // Hariç tutulan ya da kararsız kontrolde uygulama bilgisi tutulmaz.
            $impl = null;
            $target = null;
            $reasons = array_map(static fn () => 0, $reasons);
        }

        Db::exec(
            'UPDATE soa_entries SET applicable = ?, reason_risk = ?, reason_legal = ?, reason_contract = ?,
                    reason_business = ?, justification = ?, impl_status = ?, owner_user_id = ?, target_date = ?,
                    updated_by = ?
              WHERE soa_version_id = ? AND control_id = ?',
            [$applicable, $reasons['reason_risk'], $reasons['reason_legal'], $reasons['reason_contract'],
             $reasons['reason_business'], $justification === '' ? null : $justification, $impl, $owner, $target,
             $userId, $versionId, $controlId]
        );
    }

    public static function hasOpenRisk(int $controlId): bool
    {
        return (bool) Db::value('SELECT 1 FROM control_risk_links WHERE control_id = ? AND risk_open = 1 LIMIT 1',
            [$controlId]);
    }

    /** Taslaktaki "risk" gerekçelerini güncel risk bağlantılarına göre yeniden hesaplar. */
    public static function syncRiskReasons(int $versionId): void
    {
        Db::exec(
            "UPDATE soa_entries e
                JOIN soa_versions v ON v.id = e.soa_version_id AND v.status = 'draft'
                SET e.reason_risk = IF(e.applicable = 1 AND EXISTS (
                        SELECT 1 FROM control_risk_links l WHERE l.control_id = e.control_id AND l.risk_open = 1), 1, 0)
              WHERE e.soa_version_id = ?",
            [$versionId]
        );
    }

    /**
     * Onay anındaki içeriğin kanonik JSON'u. Sıralama ve alan seti sabittir;
     * aynı içerik her zaman aynı özeti üretir. Yazdırılan SoA'nın altında bu
     * özet görünür, /soa/{n}/verify yeniden hesaplayıp karşılaştırır.
     */
    public static function canonicalContent(int $versionId): string
    {
        $v = Db::one('SELECT version_no, scope_text FROM soa_versions WHERE id = ?', [$versionId]);
        $rows = Db::all(
            'SELECT c.code, e.applicable, e.reason_risk, e.reason_legal, e.reason_contract, e.reason_business,
                    e.justification, e.impl_status, e.owner_user_id, e.target_date
               FROM soa_entries e JOIN controls c ON c.id = e.control_id
              WHERE e.soa_version_id = ?
           ORDER BY c.sort_key',
            [$versionId]
        );
        $entries = array_map(static fn (array $r): array => [
            'control'       => $r['code'],
            'applicable'    => $r['applicable'] === null ? null : (int) $r['applicable'],
            'reasons'       => [
                'risk'     => (int) $r['reason_risk'],
                'legal'    => (int) $r['reason_legal'],
                'contract' => (int) $r['reason_contract'],
                'business' => (int) $r['reason_business'],
            ],
            'justification' => $r['justification'],
            'impl_status'   => $r['impl_status'],
            'owner'         => $r['owner_user_id'] === null ? null : (int) $r['owner_user_id'],
            'target_date'   => $r['target_date'],
        ], $rows);

        return json_encode([
            'format'     => 'beyan-soa/1',
            'version_no' => (int) $v['version_no'],
            'scope'      => $v['scope_text'],
            'entries'    => $entries,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function contentHash(int $versionId): string
    {
        return hash('sha256', self::canonicalContent($versionId));
    }

    /** İki sürüm arasındaki kontrol bazlı farklar. */
    public static function diff(int $versionIdA, int $versionIdB): array
    {
        $index = static function (array $rows): array {
            $out = [];
            foreach ($rows as $r) {
                $out[$r['code']] = $r;
            }
            return $out;
        };
        $a = $index(self::entries($versionIdA));
        $b = $index(self::entries($versionIdB));
        $fields = [
            'applicable'      => 'Uygulanabilirlik',
            'impl_status'     => 'Uygulama durumu',
            'justification'   => 'Gerekçe',
            'owner_name'      => 'Sorumlu',
            'target_date'     => 'Hedef tarih',
            'reason_risk'     => 'Gerekçe: risk',
            'reason_legal'    => 'Gerekçe: yasal',
            'reason_contract' => 'Gerekçe: sözleşme',
            'reason_business' => 'Gerekçe: iş',
        ];
        $changes = [];
        foreach ($b as $code => $rowB) {
            $rowA = $a[$code] ?? null;
            foreach ($fields as $f => $label) {
                $old = $rowA[$f] ?? null;
                $new = $rowB[$f] ?? null;
                if ((string) $old !== (string) $new) {
                    $changes[] = [
                        'code' => $code, 'title' => $rowB['title'], 'field' => $f, 'label' => $label,
                        'old' => $old, 'new' => $new,
                    ];
                }
            }
        }
        return $changes;
    }
}
