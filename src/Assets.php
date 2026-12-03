<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Bilgi ve ilişkili varlıkların envanteri (Ek A 5.9–5.13, 7.14).
 * Her varlığın bir sahibi, sınıflandırması ve GBE (gizlilik, bütünlük,
 * erişilebilirlik) değeri vardır; kritiklik bunların en yükseğidir.
 * Varlık silinmez: emekliye ayrılır ve imha/iade kaydı zorunludur.
 */
final class Assets
{
    public const TYPES = [
        'information' => 'Bilgi / veri',
        'software'    => 'Yazılım / uygulama',
        'hardware'    => 'Donanım',
        'service'     => 'Hizmet (bulut, iletişim)',
        'people'      => 'İnsan / rol',
        'site'        => 'Tesis / mekân',
    ];
    public const CLASSES = [
        'public'       => 'Kamuya açık',
        'internal'     => 'Kuruma özel',
        'confidential' => 'Gizli',
        'restricted'   => 'Çok gizli',
    ];
    public const CIA = [1 => 'Düşük', 2 => 'Orta', 3 => 'Yüksek'];
    public const STATUSES = ['active' => 'Kullanımda', 'retired' => 'Emekliye ayrıldı'];

    public static function create(array $in, int $userId): string
    {
        $f = self::fields($in);
        return Db::tx(static function () use ($f, $userId): string {
            $code = Seq::next('VRL');
            Db::insert(
                'INSERT INTO assets (code, name, asset_type, description, owner_user_id, custodian, location, classification,
                        conf, integ, avail, personal_data, special_category, supplier_id, next_review, created_by, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURDATE() + INTERVAL 12 MONTH, ?, ?)',
                [$code, $f['name'], $f['type'], $f['description'], $f['owner'], $f['custodian'], $f['location'], $f['class'],
                 $f['conf'], $f['integ'], $f['avail'], $f['personal'], $f['special'], $f['supplier'], $userId, $userId]
            );
            Audit::log('asset.create', 'asset', $code);
            return $code;
        });
    }

    public static function update(array $a, array $in, int $userId): void
    {
        $f = self::fields($in);
        Db::exec(
            'UPDATE assets SET name = ?, asset_type = ?, description = ?, owner_user_id = ?, custodian = ?, location = ?,
                    classification = ?, conf = ?, integ = ?, avail = ?, personal_data = ?, special_category = ?, supplier_id = ?,
                    updated_by = ? WHERE id = ?',
            [$f['name'], $f['type'], $f['description'], $f['owner'], $f['custodian'], $f['location'], $f['class'],
             $f['conf'], $f['integ'], $f['avail'], $f['personal'], $f['special'], $f['supplier'], $userId, $a['id']]
        );
        Audit::log('asset.update', 'asset', $a['code']);
    }

    public static function confirmReview(array $a, int $userId): void
    {
        Db::exec('UPDATE assets SET next_review = CURDATE() + INTERVAL 12 MONTH, updated_by = ? WHERE id = ?', [$userId, $a['id']]);
        Audit::log('asset.review', 'asset', $a['code']);
    }

    /** Emekliye ayırma: güvenli imha ya da iade yöntemi kaydedilir (7.14). */
    public static function retire(array $a, string $date, string $note, int $userId): void
    {
        if (!is_date($date) || trim($note) === '') {
            throw new \DomainException('Emeklilik tarihi ve imha/iade açıklaması zorunlu.');
        }
        Db::exec("UPDATE assets SET status = 'retired', retired_on = ?, disposal_note = ?, updated_by = ? WHERE id = ?",
            [$date, $note, $userId, $a['id']]);
        Audit::log('asset.retire', 'asset', $a['code']);
    }

    public static function get(string $code): ?array
    {
        return Db::one(
            'SELECT a.*, o.name AS owner_name, s.code AS supplier_code, s.name AS supplier_name
               FROM assets a JOIN users o ON o.id = a.owner_user_id LEFT JOIN suppliers s ON s.id = a.supplier_id
              WHERE a.code = ?',
            [$code]
        );
    }

    public static function list(array $f = []): array
    {
        $where = ['1=1'];
        $p = [];
        if (($f['status'] ?? 'active') !== 'all') {
            $where[] = 'a.status = ?';
            $p[] = isset(self::STATUSES[$f['status'] ?? '']) ? $f['status'] : 'active';
        }
        if (isset(self::TYPES[$f['type'] ?? ''])) {
            $where[] = 'a.asset_type = ?';
            $p[] = $f['type'];
        }
        if (isset(self::CLASSES[$f['class'] ?? ''])) {
            $where[] = 'a.classification = ?';
            $p[] = $f['class'];
        }
        if (ctype_digit((string) ($f['owner'] ?? ''))) {
            $where[] = 'a.owner_user_id = ?';
            $p[] = (int) $f['owner'];
        }
        if (($f['pd'] ?? '') === '1') {
            $where[] = 'a.personal_data = 1';
        }
        if (($f['q'] ?? '') !== '') {
            $where[] = '(a.code LIKE ? OR a.name LIKE ? OR a.location LIKE ?)';
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            array_push($p, $like, $like, $like);
        }
        return Db::all(
            "SELECT a.*, o.name AS owner_name, s.name AS supplier_name,
                    (SELECT COUNT(*) FROM risk_assets ra JOIN risks r ON r.id = ra.risk_id
                      WHERE ra.asset_id = a.id AND r.status <> 'closed') AS risk_n,
                    (SELECT MAX(COALESCE(r.residual_score, r.inherent_score)) FROM risk_assets ra JOIN risks r ON r.id = ra.risk_id
                      WHERE ra.asset_id = a.id AND r.status <> 'closed') AS max_risk,
                    (a.status = 'active' AND a.next_review < CURDATE()) AS review_due
               FROM assets a JOIN users o ON o.id = a.owner_user_id LEFT JOIN suppliers s ON s.id = a.supplier_id
              WHERE " . implode(' AND ', $where) . '
           ORDER BY a.status, a.criticality DESC, a.code',
            $p
        );
    }

    public static function risks(int $assetId): array
    {
        return Db::all(
            'SELECT r.code, r.title, r.status, r.inherent_score, r.residual_score FROM risk_assets ra
               JOIN risks r ON r.id = ra.risk_id WHERE ra.asset_id = ? ORDER BY r.status = \'closed\', r.code',
            [$assetId]
        );
    }

    public static function incidents(int $assetId): array
    {
        return Db::all(
            'SELECT i.code, i.title, i.severity, i.status, i.detected_at FROM incident_assets ia
               JOIN incidents i ON i.id = ia.incident_id WHERE ia.asset_id = ? ORDER BY i.detected_at DESC',
            [$assetId]
        );
    }

    public static function options(array $selected = []): array
    {
        return Db::all("SELECT id, code, name FROM assets WHERE status = 'active' OR id IN (" .
            (implode(',', array_map('intval', $selected)) ?: '0') . ') ORDER BY code');
    }

    public static function stats(): array
    {
        return Db::one(
            "SELECT COUNT(*) AS total, SUM(criticality = 3) AS critical_n, SUM(personal_data = 1) AS pd_n,
                    SUM(next_review < CURDATE()) AS review_due_n,
                    SUM(NOT EXISTS (SELECT 1 FROM risk_assets ra WHERE ra.asset_id = assets.id)) AS unassessed_n
               FROM assets WHERE status = 'active'"
        ) ?? [];
    }

    private static function fields(array $in): array
    {
        $cia = static fn (string $k): int => in_array((int) ($in[$k] ?? 0), [1, 2, 3], true) ? (int) $in[$k] : 0;
        $f = [
            'name'        => str_or_null($in['name'] ?? null, 200),
            'type'        => (string) ($in['asset_type'] ?? ''),
            'description' => str_or_null($in['description'] ?? null),
            'owner'       => (int) ($in['owner_user_id'] ?? 0),
            'custodian'   => str_or_null($in['custodian'] ?? null, 200),
            'location'    => str_or_null($in['location'] ?? null, 200),
            'class'       => (string) ($in['classification'] ?? ''),
            'conf'        => $cia('conf'),
            'integ'       => $cia('integ'),
            'avail'       => $cia('avail'),
            'personal'    => ($in['personal_data'] ?? '') === '1' ? 1 : 0,
            'special'     => ($in['special_category'] ?? '') === '1' ? 1 : 0,
            'supplier'    => id_or_null($in['supplier_id'] ?? null),
        ];
        if ($f['name'] === null || !isset(self::TYPES[$f['type']]) || $f['owner'] <= 0 || !isset(self::CLASSES[$f['class']])) {
            throw new \DomainException('Ad, tür, sahip ve sınıflandırma zorunlu.');
        }
        if (!$f['conf'] || !$f['integ'] || !$f['avail']) {
            throw new \DomainException('Gizlilik, bütünlük ve erişilebilirlik değerlerini seçin.');
        }
        if ($f['special'] && !$f['personal']) {
            $f['personal'] = 1;
        }
        return $f;
    }
}
