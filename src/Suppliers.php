<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Tedarikçi ilişkilerinde bilgi güvenliği (Ek A 5.19–5.23).
 *
 * Aday → (değerlendirme) → etkin → askıda / sonlandırıldı.
 * Veritabanı kuralları: değerlendirilmeden etkinleştirilemez; kişisel veri
 * işleyen tedarikçi veri işleme sözleşmesi olmadan etkinleşemez; ret sonucu
 * çalışan tedarikçiyi askıya alır; değerlendirmeler değiştirilemez.
 */
final class Suppliers
{
    public const CATEGORIES = [
        'cloud'      => 'Bulut hizmeti',
        'software'   => 'Yazılım / SaaS',
        'it_service' => 'BT hizmeti / destek',
        'telecom'    => 'Telekomünikasyon',
        'logistics'  => 'Lojistik / taşıma',
        'facility'   => 'Tesis / güvenlik / temizlik',
        'consulting' => 'Danışmanlık',
        'other'      => 'Diğer',
    ];
    public const CRITICALITY = ['low' => 'Düşük', 'medium' => 'Orta', 'high' => 'Yüksek', 'critical' => 'Kritik'];
    public const DATA_ACCESS = [
        'none'         => 'Veriye erişmez',
        'internal'     => 'Kuruma özel veri',
        'confidential' => 'Gizli veri',
        'personal'     => 'Kişisel veri işler',
    ];
    public const STATUSES = [
        'candidate'  => 'Aday',
        'active'     => 'Etkin',
        'suspended'  => 'Askıda',
        'terminated' => 'Sonlandırıldı',
    ];
    public const CLAUSES = [
        'cl_nda'             => 'Gizlilik / ifşa etmeme',
        'cl_security'        => 'Bilgi güvenliği gereksinimleri',
        'cl_audit_right'     => 'Denetim hakkı',
        'cl_incident_notice' => 'Olay bildirimi (süreli)',
        'cl_subprocessor'    => 'Alt yüklenici bildirimi/onayı',
        'cl_data_return'     => 'Sözleşme sonunda veri iadesi/imhası',
        'cl_dpa'             => 'Veri işleme sözleşmesi (KVKK)',
        'cl_sla'             => 'Hizmet seviyesi (SLA)',
        'cl_bcp'             => 'İş sürekliliği taahhüdü',
    ];
    /** Değerlendirme anketi: anahtar => [soru, ağırlık] */
    public const QUESTIONS = [
        'policy'     => ['Yazılı bilgi güvenliği politikası ve atanmış bir sorumlusu var mı?', 1.0],
        'assurance'  => ['Bağımsız güvence var mı (ISO 27001 sertifikası, SOC 2 raporu vb.)?', 2.0],
        'access'     => ['Erişim yönetiminde çok aşamalı doğrulama ve en az yetki uygulanıyor mu?', 2.0],
        'crypto'     => ['Verilerimiz aktarımda ve depolamada şifreleniyor mu?', 2.0],
        'continuity' => ['Yedekleme ve iş sürekliliği planı düzenli olarak test ediliyor mu?', 1.5],
        'vuln'       => ['Zafiyet taraması ve yama yönetimi süreci işletiliyor mu?', 1.5],
        'incident'   => ['Olay müdahale süreci ve bize bildirim süresi tanımlı mı?', 2.0],
        'subproc'    => ['Alt yükleniciler bildiriliyor ve aynı gereksinimlere bağlanıyor mu?', 1.0],
        'people'     => ['Personel gizlilik taahhüdü veriyor ve farkındalık eğitimi alıyor mu?', 1.0],
        'location'   => ['Veri yerleşimi ve yurt dışı aktarım koşulları belli mi?', 1.5],
        'exit'       => ['Sözleşme bitiminde veri iadesi/imhası taahhüt ediliyor mu?', 1.0],
        'physical'   => ['Veri merkezi ve ofislerde fiziksel güvenlik yeterli mi?', 1.0],
    ];
    public const ANSWERS = ['yes' => 'Evet', 'partial' => 'Kısmen', 'no' => 'Hayır', 'na' => 'Uygulanmaz'];
    public const RESULTS = ['approved' => 'Onaylandı', 'conditional' => 'Koşullu onay', 'rejected' => 'Reddedildi'];

    /** Yanıtlardan 0–100 puan. "Uygulanmaz" yanıtları paydadan düşülür. */
    public static function score(array $answers): int
    {
        $num = 0.0;
        $den = 0.0;
        foreach (self::QUESTIONS as $k => [, $w]) {
            $a = $answers[$k] ?? 'no';
            if ($a === 'na') {
                continue;
            }
            $den += $w;
            $num += $w * match ($a) { 'yes' => 1.0, 'partial' => 0.5, default => 0.0 };
        }
        return $den > 0 ? (int) round($num * 100 / $den) : 0;
    }

    /** Tedarikçinin profiline göre sözleşmede bulunması gereken maddeler. */
    public static function requiredClauses(array $s): array
    {
        $req = [];
        if ($s['data_access'] !== 'none') {
            array_push($req, 'cl_nda', 'cl_data_return');
        }
        if ($s['data_access'] === 'personal') {
            $req[] = 'cl_dpa';
        }
        if (in_array($s['criticality'], ['high', 'critical'], true)) {
            array_push($req, 'cl_security', 'cl_incident_notice', 'cl_subprocessor');
        }
        if ($s['criticality'] === 'critical') {
            array_push($req, 'cl_audit_right', 'cl_bcp');
        }
        if (in_array($s['category'], ['cloud', 'it_service', 'telecom', 'software'], true)) {
            $req[] = 'cl_sla';
        }
        return array_values(array_unique($req));
    }

    public static function missingClauses(array $s): array
    {
        return array_values(array_filter(self::requiredClauses($s), static fn ($c) => (int) $s[$c] === 0));
    }

    public static function create(array $in, int $userId): string
    {
        $f = self::fields($in);
        return Db::tx(static function () use ($f, $userId): string {
            $code = Seq::next('TED');
            $cols = array_keys($f);
            Db::insert(
                'INSERT INTO suppliers (code, ' . implode(', ', $cols) . ', created_by, updated_by) VALUES (?, '
                . implode(', ', array_fill(0, count($cols), '?')) . ', ?, ?)',
                array_merge([$code], array_values($f), [$userId, $userId])
            );
            Audit::log('supplier.create', 'supplier', $code);
            return $code;
        });
    }

    public static function update(array $s, array $in, int $userId): void
    {
        $f = self::fields($in);
        Db::exec(
            'UPDATE suppliers SET ' . implode(', ', array_map(static fn ($c) => "$c = ?", array_keys($f))) . ', updated_by = ? WHERE id = ?',
            array_merge(array_values($f), [$userId, $s['id']])
        );
        Audit::log('supplier.update', 'supplier', $s['code']);
    }

    public static function assess(array $s, array $in, int $userId): void
    {
        $answers = [];
        foreach (self::QUESTIONS as $k => $_) {
            $a = (string) ($in['q'][$k] ?? '');
            if (!isset(self::ANSWERS[$a])) {
                throw new \DomainException('Anketteki tüm soruları yanıtlayın.');
            }
            $answers[$k] = $a;
        }
        $result = (string) ($in['result'] ?? '');
        if (!isset(self::RESULTS[$result])) {
            throw new \DomainException('Değerlendirme sonucunu seçin.');
        }
        $date = (string) ($in['assessed_on'] ?? date('Y-m-d'));
        if (!is_date($date)) {
            throw new \DomainException('Geçerli bir değerlendirme tarihi girin.');
        }
        $score = self::score($answers);
        if ($result === 'approved' && $score < 70) {
            throw new \DomainException("Puan $score: 70'in altındaki puanla doğrudan onay verilemez; koşullu onay ya da ret seçin.");
        }
        if ($result === 'conditional' && ($score < 40 || str_or_null($in['conditions'] ?? null) === null)) {
            throw new \DomainException('Koşullu onay en az 40 puan ve yazılı koşullar gerektirir.');
        }
        Db::tx(static function () use ($s, $date, $userId, $answers, $score, $result, $in): void {
            Db::insert(
                'INSERT INTO supplier_assessments (supplier_id, assessed_on, assessor_id, answers, score, result, conditions, notes, evidence_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$s['id'], $date, $userId, json_encode($answers), $score, $result, str_or_null($in['conditions'] ?? null),
                 str_or_null($in['notes'] ?? null), id_or_null($in['evidence_id'] ?? null)]
            );
            Audit::log('supplier.assess', 'supplier', $s['code'], ['score' => $score, 'result' => $result]);
        });
    }

    public static function setStatus(array $s, string $status, int $userId, ?string $date = null, ?string $note = null): void
    {
        if (!in_array($status, ['active', 'suspended', 'terminated'], true)) {
            throw new \DomainException('Geçersiz durum.');
        }
        if ($status === 'terminated') {
            if (!is_date((string) $date) || trim((string) $note) === '') {
                throw new \DomainException('Sonlandırma tarihi ve veri iadesi/imhası açıklaması zorunlu (5.22).');
            }
            Db::exec("UPDATE suppliers SET status = 'terminated', terminated_on = ?, exit_note = ?, updated_by = ? WHERE id = ?",
                [$date, $note, $userId, $s['id']]);
        } else {
            Db::exec('UPDATE suppliers SET status = ?, updated_by = ? WHERE id = ?', [$status, $userId, $s['id']]);
        }
        Audit::log('supplier.' . $status, 'supplier', $s['code'], $note ? ['note' => $note] : null);
    }

    public static function get(string $code): ?array
    {
        return Db::one(
            'SELECT s.*, o.name AS owner_name,
                    (s.status IN (\'active\',\'suspended\') AND s.next_review < CURDATE()) AS review_due
               FROM suppliers s JOIN users o ON o.id = s.owner_user_id WHERE s.code = ?',
            [$code]
        );
    }

    public static function list(array $f = []): array
    {
        $where = ['1=1'];
        $p = [];
        $st = $f['status'] ?? '';
        if ($st === '' || $st === 'current') {
            $where[] = "s.status <> 'terminated'";
        } elseif (isset(self::STATUSES[$st])) {
            $where[] = 's.status = ?';
            $p[] = $st;
        }
        if (isset(self::CRITICALITY[$f['crit'] ?? ''])) {
            $where[] = 's.criticality = ?';
            $p[] = $f['crit'];
        }
        if (isset(self::CATEGORIES[$f['category'] ?? ''])) {
            $where[] = 's.category = ?';
            $p[] = $f['category'];
        }
        if (($f['due'] ?? '') === '1') {
            $where[] = "s.status IN ('active','suspended') AND (s.next_review IS NULL OR s.next_review < CURDATE())";
        }
        if (($f['q'] ?? '') !== '') {
            $where[] = '(s.code LIKE ? OR s.name LIKE ? OR s.service LIKE ?)';
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            array_push($p, $like, $like, $like);
        }
        return Db::all(
            "SELECT s.*, o.name AS owner_name,
                    la.score AS last_score, la.result AS last_result, la.assessed_on AS last_assessed,
                    (s.status IN ('active','suspended') AND (s.next_review IS NULL OR s.next_review < CURDATE())) AS review_due,
                    (SELECT COUNT(*) FROM assets a WHERE a.supplier_id = s.id AND a.status = 'active') AS asset_n
               FROM suppliers s
               JOIN users o ON o.id = s.owner_user_id
          LEFT JOIN supplier_assessments la ON la.id = (SELECT x.id FROM supplier_assessments x WHERE x.supplier_id = s.id
                                                         ORDER BY x.assessed_on DESC, x.id DESC LIMIT 1)
              WHERE " . implode(' AND ', $where) . "
           ORDER BY FIELD(s.status, 'active','suspended','candidate','terminated'),
                    FIELD(s.criticality, 'critical','high','medium','low'), s.name",
            $p
        );
    }

    public static function assessments(int $supplierId): array
    {
        return Db::all(
            'SELECT a.*, u.name AS assessor_name, ev.title AS evidence_title FROM supplier_assessments a
               JOIN users u ON u.id = a.assessor_id LEFT JOIN evidence ev ON ev.id = a.evidence_id
              WHERE a.supplier_id = ? ORDER BY a.assessed_on DESC, a.id DESC',
            [$supplierId]
        );
    }

    public static function stats(): array
    {
        return Db::one(
            "SELECT SUM(status = 'active') AS active_n, SUM(status = 'candidate') AS candidate_n, SUM(status = 'suspended') AS suspended_n,
                    SUM(status IN ('active','suspended') AND (next_review IS NULL OR next_review < CURDATE())) AS due_n,
                    SUM(status = 'active' AND criticality IN ('high','critical')) AS critical_n
               FROM suppliers"
        ) ?? [];
    }

    public static function options(?int $selected = null): string
    {
        $html = '<option value="">—</option>';
        foreach (Db::all("SELECT id, code, name FROM suppliers WHERE status <> 'terminated' OR id = ? ORDER BY name", [$selected ?? 0]) as $s) {
            $html .= '<option value="' . (int) $s['id'] . '"' . ((int) $s['id'] === $selected ? ' selected' : '') . '>'
                . e($s['name'] . ' (' . $s['code'] . ')') . '</option>';
        }
        return $html;
    }

    private static function fields(array $in): array
    {
        $f = [
            'name'           => str_or_null($in['name'] ?? null, 200),
            'service'        => str_or_null($in['service'] ?? null),
            'category'       => (string) ($in['category'] ?? ''),
            'criticality'    => (string) ($in['criticality'] ?? ''),
            'data_access'    => (string) ($in['data_access'] ?? ''),
            'owner_user_id'  => (int) ($in['owner_user_id'] ?? 0),
            'contact_name'   => str_or_null($in['contact_name'] ?? null, 120),
            'contact_email'  => str_or_null($in['contact_email'] ?? null, 190),
            'country'        => str_or_null($in['country'] ?? null, 80),
            'cross_border'   => ($in['cross_border'] ?? '') === '1' ? 1 : 0,
            'certifications' => str_or_null($in['certifications'] ?? null, 255),
            'contract_start' => is_date($in['contract_start'] ?? null) ? $in['contract_start'] : null,
            'contract_end'   => is_date($in['contract_end'] ?? null) ? $in['contract_end'] : null,
            'review_months'  => in_array((int) ($in['review_months'] ?? 12), [6, 12, 24], true) ? (int) ($in['review_months'] ?? 12) : 12,
            'notes'          => str_or_null($in['notes'] ?? null),
        ];
        foreach (array_keys(self::CLAUSES) as $c) {
            $f[$c] = ($in[$c] ?? '') === '1' ? 1 : 0;
        }
        if ($f['name'] === null || $f['service'] === null || $f['owner_user_id'] <= 0
            || !isset(self::CATEGORIES[$f['category']], self::CRITICALITY[$f['criticality']], self::DATA_ACCESS[$f['data_access']])) {
            throw new \DomainException('Ad, hizmet, kategori, kritiklik, veri erişimi ve ilişki sahibi zorunlu.');
        }
        if ($f['contact_email'] !== null && !filter_var($f['contact_email'], FILTER_VALIDATE_EMAIL)) {
            throw new \DomainException('İrtibat e-postası geçersiz.');
        }
        return $f;
    }
}
