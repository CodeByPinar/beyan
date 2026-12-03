<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Bilgi güvenliği risk değerlendirmesi ve işlemesi (ISO 27001 6.1.2, 6.1.3, 8.2, 8.3).
 *
 * Yaşam döngüsü:
 *   değerlendirildi (open) → işleniyor (treating) → kalan risk kabul edildi (accepted)
 *                                                  ↘ kapatıldı (closed)
 * Kurallar 007_registers_triggers.sql'de: azaltma kararı en az bir Ek A kontrolüne
 * dayanır, kalan riski yalnızca risk sahibi kabul eder, iştahı aşan kabul üst
 * yönetim rolü ister, kabul edilmiş riskin dayanağı değişmez, geçmiş silinemez.
 *
 * İşleme planında seçilen kontroller SoA'daki "Risk" gerekçesini besler.
 */
final class Risks
{
    public const LIKELIHOOD = [
        1 => ['Çok düşük', '5 yılda bir kezden az'],
        2 => ['Düşük', '2–5 yılda bir'],
        3 => ['Orta', 'Yılda bir'],
        4 => ['Yüksek', 'Yılda birkaç kez'],
        5 => ['Çok yüksek', 'Ayda bir ya da daha sık'],
    ];
    public const IMPACT = [
        1 => ['Önemsiz', 'Fark edilmez; iş etkisi yok'],
        2 => ['Küçük', 'Kısa süreli aksama, iç düzeyde kalır'],
        3 => ['Orta', 'Müşteriye yansıyan aksama ya da sınırlı veri kaybı'],
        4 => ['Büyük', 'Ciddi mali kayıp, yasal bildirim ya da sözleşme ihlali'],
        5 => ['Çok büyük', 'İşin sürekliliğini ya da lisansı tehdit eder'],
    ];
    public const TREATMENTS = [
        'reduce'   => 'Azalt (kontrol uygula)',
        'transfer' => 'Aktar (sigorta, sözleşme)',
        'avoid'    => 'Kaçın (faaliyeti bırak)',
        'accept'   => 'Kabul et (işlem yapma)',
    ];
    public const STATUSES = [
        'open'     => 'Değerlendirildi',
        'treating' => 'İşleniyor',
        'accepted' => 'Kabul edildi',
        'closed'   => 'Kapatıldı',
    ];
    public const CONSEQUENCES = [
        'confidentiality' => 'Gizlilik',
        'integrity'       => 'Bütünlük',
        'availability'    => 'Erişilebilirlik',
        'compliance'      => 'Uyum',
    ];
    public const LEVELS = ['low' => 'Düşük', 'medium' => 'Orta', 'high' => 'Yüksek', 'critical' => 'Kritik'];

    /**
     * Açık risk → kontrol bağlantıları: RiskOps bağlantıları ile iç risk kaydı birlikte.
     * Türetilmiş tablo olarak kullanılır: JOIN (Risks::OPEN_LINKS) l ON l.control_id = ...
     */
    public const OPEN_LINKS = "(SELECT control_id, risk_code, risk_title FROM control_risk_links WHERE risk_open = 1
        UNION ALL
        SELECT rc.control_id, r.code, r.title FROM risk_controls rc JOIN risks r ON r.id = rc.risk_id WHERE r.status <> 'closed')";

    public static function level(?int $score): string
    {
        return match (true) {
            $score === null => 'low',
            $score >= 15    => 'critical',
            $score >= 10    => 'high',
            $score >= 5     => 'medium',
            default         => 'low',
        };
    }

    public static function appetite(): int
    {
        return max(1, min(25, (int) setting('risk_appetite', '8')));
    }

    public static function create(array $in, int $userId): string
    {
        $f = self::fields($in);
        return Db::tx(static function () use ($f, $in, $userId): string {
            $code = Seq::next('RSK');
            $id = Db::insert(
                'INSERT INTO risks (code, title, description, threat, vulnerability, consequence, owner_user_id,
                        likelihood, impact, review_months, created_by, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$code, $f['title'], $f['description'], $f['threat'], $f['vulnerability'], $f['consequence'], $f['owner'],
                 $f['likelihood'], $f['impact'], $f['review_months'], $userId, $userId]
            );
            self::setAssets($id, id_list($in['asset_ids'] ?? []));
            Audit::log('risk.create', 'risk', $code, ['score' => $f['likelihood'] * $f['impact']]);
            return $code;
        });
    }

    public static function update(array $r, array $in, int $userId): void
    {
        if (!in_array($r['status'], ['open', 'treating'], true)) {
            throw new \DomainException('Yalnızca değerlendirilen ya da işlenen risk düzenlenebilir.');
        }
        $f = self::fields($in);
        Db::tx(static function () use ($r, $f, $in, $userId): void {
            Db::exec(
                'UPDATE risks SET title = ?, description = ?, threat = ?, vulnerability = ?, consequence = ?, owner_user_id = ?,
                        likelihood = ?, impact = ?, review_months = ?, updated_by = ? WHERE id = ?',
                [$f['title'], $f['description'], $f['threat'], $f['vulnerability'], $f['consequence'], $f['owner'],
                 $f['likelihood'], $f['impact'], $f['review_months'], $userId, $r['id']]
            );
            self::setAssets((int) $r['id'], id_list($in['asset_ids'] ?? []));
            Audit::log('risk.update', 'risk', $r['code']);
        });
    }

    /** İşleme kararı (6.1.3 a–e): seçenek, plan, hedef tarih, beklenen kalan risk. */
    public static function decide(array $r, array $in, int $userId): void
    {
        if (!in_array($r['status'], ['open', 'treating'], true)) {
            throw new \DomainException('Kabul edilmiş riskte karar değiştirmek için önce yeniden değerlendirmeye alın.');
        }
        $t = (string) ($in['treatment'] ?? '');
        if (!isset(self::TREATMENTS[$t])) {
            throw new \DomainException('İşleme seçeneği seçin.');
        }
        $rl = (int) ($in['res_likelihood'] ?? 0);
        $ri = (int) ($in['res_impact'] ?? 0);
        if ($t === 'accept') {
            // İşlem yapılmıyorsa kalan risk, doğal riskin kendisidir.
            [$rl, $ri] = [(int) $r['likelihood'], (int) $r['impact']];
        }
        if (!isset(self::LIKELIHOOD[$rl], self::IMPACT[$ri])) {
            throw new \DomainException('Beklenen kalan olasılık ve etkiyi seçin.');
        }
        if ($rl * $ri > (int) $r['likelihood'] * (int) $r['impact']) {
            throw new \DomainException('Kalan risk, işleme öncesi riskten büyük olamaz.');
        }
        $plan = str_or_null($in['treatment_plan'] ?? null);
        $target = (string) ($in['target_date'] ?? '');
        if ($t !== 'accept' && ($plan === null || !is_date($target))) {
            throw new \DomainException('İşleme planı ve hedef tarih zorunlu.');
        }
        Db::exec(
            "UPDATE risks SET treatment = ?, treatment_plan = ?, target_date = ?, res_likelihood = ?, res_impact = ?,
                    status = 'treating', next_review = COALESCE(next_review, CURDATE() + INTERVAL review_months MONTH),
                    updated_by = ? WHERE id = ?",
            [$t, $plan, is_date($target) ? $target : null, $rl, $ri, $userId, $r['id']]
        );
        Audit::log('risk.decide', 'risk', $r['code'], ['treatment' => $t, 'residual' => $rl * $ri]);
    }

    /** Risk sahibinin kalan riski kabulü (6.1.3 f). Rol ve iştah kuralı veritabanında. */
    public static function accept(array $r, string $note, int $userId): void
    {
        if ($r['status'] !== 'treating') {
            throw new \DomainException('Önce işleme kararı verilmeli.');
        }
        if (trim($note) === '') {
            throw new \DomainException('Kabul gerekçesini yazın.');
        }
        Db::exec(
            "UPDATE risks SET status = 'accepted', acceptance_note = ?, accepted_by = ?, accepted_at = NOW(),
                    next_review = CURDATE() + INTERVAL review_months MONTH, updated_by = ? WHERE id = ?",
            [$note, $userId, $userId, $r['id']]
        );
        Audit::log('risk.accept', 'risk', $r['code'], ['residual' => (int) $r['residual_score']]);
    }

    /** Kabul edilmiş riski yeniden değerlendirmeye alır (periyodik gözden geçirme ya da değişiklik). */
    public static function reassess(array $r, string $note, int $userId): void
    {
        if ($r['status'] !== 'accepted') {
            throw new \DomainException('Yalnızca kabul edilmiş risk yeniden değerlendirmeye alınır.');
        }
        if (trim($note) === '') {
            throw new \DomainException('Yeniden değerlendirme nedenini yazın.');
        }
        Db::exec("UPDATE risks SET status = 'treating', updated_by = ? WHERE id = ?", [$userId, $r['id']]);
        Audit::log('risk.reassess', 'risk', $r['code'], ['note' => $note]);
    }

    /** Gözden geçirildi, değişiklik yok: kabul geçerli kalır, sonraki tarih ileri alınır. */
    public static function confirmReview(array $r, int $userId): void
    {
        if ($r['status'] !== 'accepted' || (int) $r['owner_user_id'] !== $userId) {
            throw new \DomainException('Gözden geçirmeyi kabul edilmiş riskin sahibi onaylar.');
        }
        Db::exec('UPDATE risks SET next_review = CURDATE() + INTERVAL review_months MONTH, updated_by = ? WHERE id = ?', [$userId, $r['id']]);
        Audit::log('risk.review', 'risk', $r['code']);
    }

    public static function close(array $r, string $note, int $userId): void
    {
        if (trim($note) === '') {
            throw new \DomainException('Kapatma gerekçesini yazın (örn. faaliyet sona erdi, varlık emekliye ayrıldı).');
        }
        Db::tx(static function () use ($r, $note, $userId): void {
            Db::exec("UPDATE risks SET status = 'closed', closed_note = ?, updated_by = ? WHERE id = ?", [$note, $userId, $r['id']]);
            self::afterControlChange();
            Audit::log('risk.close', 'risk', $r['code']);
        });
    }

    public static function setControls(array $r, array $controlIds): void
    {
        Db::tx(static function () use ($r, $controlIds): void {
            $current = array_map('intval', array_column(Db::all('SELECT control_id FROM risk_controls WHERE risk_id = ?', [$r['id']]), 'control_id'));
            $add = array_diff($controlIds, $current);
            $remove = array_diff($current, $controlIds);
            // Önce ekle, sonra çıkar: "son kontrol kaldırılamaz" kuralı ara durumda tetiklenmesin.
            foreach ($add as $cid) {
                Db::exec('INSERT INTO risk_controls (risk_id, control_id) VALUES (?, ?)', [$r['id'], $cid]);
            }
            foreach ($remove as $cid) {
                Db::exec('DELETE FROM risk_controls WHERE risk_id = ? AND control_id = ?', [$r['id'], $cid]);
            }
            self::afterControlChange();
            if ($add || $remove) {
                Audit::log('risk.controls', 'risk', $r['code'], ['add' => array_values($add), 'remove' => array_values($remove)]);
            }
        });
    }

    public static function get(string $code): ?array
    {
        return Db::one(
            'SELECT r.*, o.name AS owner_name, o.role AS owner_role, a.name AS accepted_name, cb.name AS created_name
               FROM risks r
               JOIN users o ON o.id = r.owner_user_id
               JOIN users cb ON cb.id = r.created_by
          LEFT JOIN users a ON a.id = r.accepted_by
              WHERE r.code = ?',
            [$code]
        );
    }

    public static function list(array $f = []): array
    {
        $where = ['1=1'];
        $p = [];
        if (($f['status'] ?? '') === 'active' || ($f['status'] ?? '') === '') {
            $where[] = "r.status <> 'closed'";
        } elseif (isset(self::STATUSES[$f['status']])) {
            $where[] = 'r.status = ?';
            $p[] = $f['status'];
        }
        if (ctype_digit((string) ($f['owner'] ?? ''))) {
            $where[] = 'r.owner_user_id = ?';
            $p[] = (int) $f['owner'];
        }
        if (isset(self::LEVELS[$f['level'] ?? ''])) {
            [$lo, $hi] = ['low' => [1, 4], 'medium' => [5, 9], 'high' => [10, 14], 'critical' => [15, 25]][$f['level']];
            $where[] = 'COALESCE(r.residual_score, r.inherent_score) BETWEEN ? AND ?';
            array_push($p, $lo, $hi);
        }
        if (ctype_digit((string) ($f['l'] ?? '')) && ctype_digit((string) ($f['i'] ?? ''))) {
            $col = ($f['view'] ?? '') === 'residual' ? ['r.res_likelihood', 'r.res_impact'] : ['r.likelihood', 'r.impact'];
            $where[] = "{$col[0]} = ? AND {$col[1]} = ?";
            array_push($p, (int) $f['l'], (int) $f['i']);
        }
        if (($f['over'] ?? '') === '1') {
            $where[] = 'COALESCE(r.residual_score, r.inherent_score) > ?';
            $p[] = self::appetite();
        }
        if (ctype_digit((string) ($f['asset'] ?? ''))) {
            $where[] = 'EXISTS (SELECT 1 FROM risk_assets ra WHERE ra.risk_id = r.id AND ra.asset_id = ?)';
            $p[] = (int) $f['asset'];
        }
        if (($f['q'] ?? '') !== '') {
            $where[] = '(r.code LIKE ? OR r.title LIKE ? OR r.threat LIKE ? OR r.vulnerability LIKE ?)';
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            array_push($p, $like, $like, $like, $like);
        }
        return Db::all(
            "SELECT r.*, o.name AS owner_name,
                    (SELECT COUNT(*) FROM risk_controls rc WHERE rc.risk_id = r.id) AS control_n,
                    (SELECT GROUP_CONCAT(a.code ORDER BY a.code SEPARATOR ', ') FROM risk_assets ra JOIN assets a ON a.id = ra.asset_id
                      WHERE ra.risk_id = r.id) AS asset_codes,
                    (r.next_review IS NOT NULL AND r.next_review < CURDATE() AND r.status <> 'closed') AS review_due
               FROM risks r JOIN users o ON o.id = r.owner_user_id
              WHERE " . implode(' AND ', $where) . "
           ORDER BY FIELD(r.status, 'open','treating','accepted','closed'), COALESCE(r.residual_score, r.inherent_score) DESC, r.code",
            $p
        );
    }

    /** 5×5 ısı haritası: [olasılık][etki] => adet. $kind: inherent | residual */
    public static function heatmap(string $kind = 'inherent'): array
    {
        [$l, $i] = $kind === 'residual' ? ['res_likelihood', 'res_impact'] : ['likelihood', 'impact'];
        $grid = [];
        foreach (range(1, 5) as $a) {
            foreach (range(1, 5) as $b) {
                $grid[$a][$b] = 0;
            }
        }
        foreach (Db::all("SELECT $l AS l, $i AS i, COUNT(*) AS n FROM risks WHERE status <> 'closed' AND $l IS NOT NULL GROUP BY $l, $i") as $row) {
            $grid[(int) $row['l']][(int) $row['i']] = (int) $row['n'];
        }
        return $grid;
    }

    public static function stats(): array
    {
        $ap = self::appetite();
        return Db::one(
            "SELECT COUNT(*) AS total,
                    SUM(status = 'open') AS open_n,
                    SUM(status = 'treating') AS treating_n,
                    SUM(status = 'accepted') AS accepted_n,
                    SUM(COALESCE(residual_score, inherent_score) > ?) AS over_n,
                    SUM(status = 'open' AND inherent_score > ?) AS undecided_over_n,
                    SUM(next_review < CURDATE()) AS review_due_n,
                    SUM(status = 'treating' AND target_date < CURDATE()) AS late_n
               FROM risks WHERE status <> 'closed'",
            [$ap, $ap]
        ) ?? [];
    }

    public static function controls(int $riskId): array
    {
        $v = Soa::workingVersion();
        return Db::all(
            'SELECT c.id, c.code, c.title, e.applicable, e.impl_status, e.target_date
               FROM risk_controls rc JOIN controls c ON c.id = rc.control_id
          LEFT JOIN soa_entries e ON e.control_id = c.id AND e.soa_version_id = ?
              WHERE rc.risk_id = ? ORDER BY c.sort_key',
            [$v['id'] ?? 0, $riskId]
        );
    }

    public static function assets(int $riskId): array
    {
        return Db::all('SELECT a.* FROM risk_assets ra JOIN assets a ON a.id = ra.asset_id WHERE ra.risk_id = ? ORDER BY a.code', [$riskId]);
    }

    public static function history(int $riskId): array
    {
        return Db::all('SELECT h.*, u.name AS user_name FROM risk_history h LEFT JOIN users u ON u.id = h.changed_by
                         WHERE h.risk_id = ? ORDER BY h.changed_at DESC, h.id DESC', [$riskId]);
    }

    /** İç risk kaydında bu kontrole dayanan riskler. */
    public static function forControl(int $controlId): array
    {
        return Db::all(
            "SELECT r.code, r.title, r.status, r.inherent_score, r.residual_score FROM risk_controls rc
               JOIN risks r ON r.id = rc.risk_id WHERE rc.control_id = ? AND r.status <> 'closed' ORDER BY r.code",
            [$controlId]
        );
    }

    /** Azaltılan bir riskin kontrollerinin SoA'daki uygulanma oranı. */
    public static function progress(array $controls): int
    {
        if (!$controls) {
            return 0;
        }
        $s = 0.0;
        foreach ($controls as $c) {
            $s += match ($c['impl_status']) { 'implemented' => 1.0, 'partial' => 0.5, default => 0.0 };
        }
        return (int) round($s * 100 / count($controls));
    }

    private static function setAssets(int $riskId, array $assetIds): void
    {
        Db::exec('DELETE FROM risk_assets WHERE risk_id = ?', [$riskId]);
        foreach ($assetIds as $aid) {
            Db::exec('INSERT INTO risk_assets (risk_id, asset_id) VALUES (?, ?)', [$riskId, $aid]);
        }
    }

    private static function afterControlChange(): void
    {
        $draft = Db::one("SELECT id FROM soa_versions WHERE status = 'draft'");
        if ($draft) {
            Soa::syncRiskReasons((int) $draft['id']);
        }
    }

    private static function fields(array $in): array
    {
        $f = [
            'title'         => str_or_null($in['title'] ?? null, 255),
            'description'   => str_or_null($in['description'] ?? null),
            'threat'        => str_or_null($in['threat'] ?? null, 255),
            'vulnerability' => str_or_null($in['vulnerability'] ?? null, 255),
            'consequence'   => (string) ($in['consequence'] ?? ''),
            'owner'         => (int) ($in['owner_user_id'] ?? 0),
            'likelihood'    => (int) ($in['likelihood'] ?? 0),
            'impact'        => (int) ($in['impact'] ?? 0),
            'review_months' => in_array((int) ($in['review_months'] ?? 12), [3, 6, 12, 24], true) ? (int) ($in['review_months'] ?? 12) : 12,
        ];
        if ($f['title'] === null || $f['threat'] === null || $f['vulnerability'] === null || $f['owner'] <= 0) {
            throw new \DomainException('Başlık, tehdit, zafiyet ve risk sahibi zorunlu.');
        }
        if (!isset(self::CONSEQUENCES[$f['consequence']])) {
            throw new \DomainException('Etkilenen özelliği (gizlilik, bütünlük, erişilebilirlik, uyum) seçin.');
        }
        if (!isset(self::LIKELIHOOD[$f['likelihood']], self::IMPACT[$f['impact']])) {
            throw new \DomainException('Olasılık ve etki 1–5 arasında seçilmeli.');
        }
        return $f;
    }
}
