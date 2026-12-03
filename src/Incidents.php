<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Bilgi güvenliği olay yönetimi (Ek A 5.24–5.28, 6.8).
 *
 * yeni → ön değerlendirme → kontrol altında → çözüldü → kapandı
 * Kişisel veri ihlallerinde KVKK m.12/5 gereği 72 saatlik Kurul bildirimi
 * sayacı tutulur; ihlal ya bildirilmeden ya da bildirim gerekmediği
 * gerekçelendirilmeden kapanmaz. Kapanışta kök neden ve çıkarılan dersler
 * zorunludur; zaman çizelgesi değiştirilemez (007_registers_triggers.sql).
 */
final class Incidents
{
    public const CATEGORIES = [
        'malware'             => 'Zararlı yazılım / fidye',
        'phishing'            => 'Oltalama / sosyal mühendislik',
        'unauthorized_access' => 'Yetkisiz erişim',
        'data_leak'           => 'Veri sızıntısı',
        'loss_theft'          => 'Cihaz / belge kaybı, hırsızlık',
        'dos'                 => 'Hizmet kesintisi / DoS',
        'misconfiguration'    => 'Hatalı yapılandırma',
        'physical'            => 'Fiziksel güvenlik',
        'supplier'            => 'Tedarikçi kaynaklı',
        'other'               => 'Diğer',
    ];
    public const SEVERITIES = ['low' => 'Düşük', 'medium' => 'Orta', 'high' => 'Yüksek', 'critical' => 'Kritik'];
    public const STATUSES = [
        'new'       => 'Yeni',
        'triage'    => 'Ön değerlendirme',
        'contained' => 'Kontrol altında',
        'resolved'  => 'Çözüldü',
        'closed'    => 'Kapandı',
    ];
    public const NEXT = [
        'new'       => ['triage', 'contained'],
        'triage'    => ['contained', 'resolved'],
        'contained' => ['resolved'],
        'resolved'  => ['closed', 'triage'],
        'closed'    => [],
    ];

    public static function create(array $in, int $userId): string
    {
        $f = self::fields($in);
        return Db::tx(static function () use ($f, $in, $userId): string {
            $code = Seq::next('OLY');
            $id = Db::insert(
                'INSERT INTO incidents (code, title, description, category, severity, occurred_at, detected_at, reporter_user_id,
                        handler_user_id, supplier_id, personal_data_breach, affected_records, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$code, $f['title'], $f['description'], $f['category'], $f['severity'], $f['occurred'], $f['detected'], $userId,
                 $f['handler'], $f['supplier'], $f['pdb'], $f['records'], $userId]
            );
            Db::exec("INSERT INTO incident_events (incident_id, user_id, kind, body) VALUES (?, ?, 'note', ?)",
                [$id, $userId, 'Olay kaydedildi.']);
            self::setLinks($id, id_list($in['asset_ids'] ?? []), id_list($in['control_ids'] ?? []));
            Audit::log('incident.create', 'incident', $code, ['severity' => $f['severity'], 'pdb' => $f['pdb']]);
            return $code;
        });
    }

    public static function update(array $i, array $in, int $userId): void
    {
        $f = self::fields($in);
        Db::tx(static function () use ($i, $f, $in, $userId): void {
            Db::exec(
                'UPDATE incidents SET title = ?, description = ?, category = ?, severity = ?, occurred_at = ?, detected_at = ?,
                        handler_user_id = ?, supplier_id = ?, personal_data_breach = ?, affected_records = ?,
                        root_cause = ?, lessons_learned = ?, updated_by = ? WHERE id = ?',
                [$f['title'], $f['description'], $f['category'], $f['severity'], $f['occurred'], $f['detected'],
                 $f['handler'], $f['supplier'], $f['pdb'], $f['records'],
                 str_or_null($in['root_cause'] ?? null), str_or_null($in['lessons_learned'] ?? null), $userId, $i['id']]
            );
            self::setLinks((int) $i['id'], id_list($in['asset_ids'] ?? []), id_list($in['control_ids'] ?? []));
            if ($f['severity'] !== $i['severity']) {
                self::note($i, "Önem derecesi: {$i['severity']} → {$f['severity']}", $userId);
            }
            Audit::log('incident.update', 'incident', $i['code']);
        });
    }

    public static function transition(array $i, string $to, int $userId, array $in = []): void
    {
        if (!in_array($to, self::NEXT[$i['status']] ?? [], true)) {
            throw new \DomainException('Bu durumdan bu duruma geçilemez.');
        }
        $handler = id_or_null($in['handler_user_id'] ?? null) ?? ($i['handler_user_id'] !== null ? (int) $i['handler_user_id'] : null);
        if ($to !== 'new' && $handler === null) {
            throw new \DomainException('Ön değerlendirmeye almak için olay sorumlusu atayın.');
        }
        $root = str_or_null($in['root_cause'] ?? null) ?? $i['root_cause'];
        $lessons = str_or_null($in['lessons_learned'] ?? null) ?? $i['lessons_learned'];
        if ($to === 'closed' && ($root === null || $lessons === null)) {
            throw new \DomainException('Kapatmak için kök neden ve çıkarılan dersler (5.27) yazılmalı.');
        }
        Db::tx(static function () use ($i, $to, $userId, $handler, $root, $lessons, $in): void {
            Db::exec('UPDATE incidents SET status = ?, handler_user_id = ?, root_cause = ?, lessons_learned = ?, updated_by = ? WHERE id = ?',
                [$to, $handler, $root, $lessons, $userId, $i['id']]);
            if (($note = str_or_null($in['note'] ?? null)) !== null) {
                self::note(self::get($i['code']), $note, $userId);
            }
            Audit::log('incident.' . $to, 'incident', $i['code']);
        });
    }

    public static function note(array $i, string $body, int $userId, string $kind = 'note'): void
    {
        if (trim($body) === '') {
            throw new \DomainException('Not boş olamaz.');
        }
        Db::exec('INSERT INTO incident_events (incident_id, user_id, kind, body) VALUES (?, ?, ?, ?)', [$i['id'], $userId, $kind, $body]);
    }

    /** KVKK bildirimi: Kurul'a bildirim, ilgili kişilere bildirim ya da bildirim gerekmediği gerekçesi. */
    public static function kvkk(array $i, array $in, int $userId): void
    {
        if ((int) $i['personal_data_breach'] !== 1) {
            throw new \DomainException('Olay kişisel veri ihlali olarak işaretli değil.');
        }
        $auth = datetime_or_null($in['authority_notified_at'] ?? null);
        $subj = datetime_or_null($in['subjects_notified_at'] ?? null);
        $reason = str_or_null($in['not_notifiable_reason'] ?? null);
        if ($auth === null && $subj === null && $reason === null) {
            throw new \DomainException('Bildirim zamanı ya da bildirim gerekmeme gerekçesi girin.');
        }
        Db::tx(static function () use ($i, $auth, $subj, $reason, $in, $userId): void {
            Db::exec(
                'UPDATE incidents SET authority_notified_at = COALESCE(?, authority_notified_at), authority_ref = COALESCE(?, authority_ref),
                        subjects_notified_at = COALESCE(?, subjects_notified_at), not_notifiable_reason = COALESCE(?, not_notifiable_reason),
                        updated_by = ? WHERE id = ?',
                [$auth, str_or_null($in['authority_ref'] ?? null, 100), $subj, $reason, $userId, $i['id']]
            );
            if ($subj !== null && $i['subjects_notified_at'] === null) {
                self::note($i, 'İlgili kişilere bildirim yapıldı.', $userId, 'notification');
            }
            if ($reason !== null && $i['not_notifiable_reason'] === null) {
                self::note($i, 'Bildirim gerekmediği değerlendirildi: ' . $reason, $userId, 'notification');
            }
            Audit::log('incident.kvkk', 'incident', $i['code']);
        });
    }

    /** Kurul bildirimine kalan süre (saat). Negatifse süre geçmiş. Bildirilmişse null. */
    public static function hoursLeft(array $i): ?float
    {
        if ((int) $i['personal_data_breach'] !== 1 || $i['authority_notified_at'] !== null || $i['not_notifiable_reason'] !== null) {
            return null;
        }
        return round((strtotime($i['notify_deadline']) - time()) / 3600, 1);
    }

    public static function get(string $code): ?array
    {
        return Db::one(
            'SELECT i.*, r.name AS reporter_name, h.name AS handler_name, s.code AS supplier_code, s.name AS supplier_name
               FROM incidents i JOIN users r ON r.id = i.reporter_user_id
          LEFT JOIN users h ON h.id = i.handler_user_id LEFT JOIN suppliers s ON s.id = i.supplier_id
              WHERE i.code = ?',
            [$code]
        );
    }

    public static function list(array $f = []): array
    {
        $where = ['1=1'];
        $p = [];
        $st = $f['status'] ?? '';
        if ($st === '' || $st === 'open') {
            $where[] = "i.status <> 'closed'";
        } elseif (isset(self::STATUSES[$st])) {
            $where[] = 'i.status = ?';
            $p[] = $st;
        }
        if (isset(self::SEVERITIES[$f['severity'] ?? ''])) {
            $where[] = 'i.severity = ?';
            $p[] = $f['severity'];
        }
        if (isset(self::CATEGORIES[$f['category'] ?? ''])) {
            $where[] = 'i.category = ?';
            $p[] = $f['category'];
        }
        if (($f['pdb'] ?? '') === '1') {
            $where[] = 'i.personal_data_breach = 1';
        }
        if (($f['q'] ?? '') !== '') {
            $where[] = '(i.code LIKE ? OR i.title LIKE ? OR i.description LIKE ?)';
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            array_push($p, $like, $like, $like);
        }
        return Db::all(
            "SELECT i.*, h.name AS handler_name,
                    (SELECT COUNT(*) FROM actions a WHERE a.incident_id = i.id AND a.status IN ('open','in_progress','done')) AS open_actions
               FROM incidents i LEFT JOIN users h ON h.id = i.handler_user_id
              WHERE " . implode(' AND ', $where) . "
           ORDER BY i.status = 'closed', FIELD(i.severity, 'critical','high','medium','low'), i.detected_at DESC",
            $p
        );
    }

    public static function events(int $id): array
    {
        return Db::all('SELECT e.*, u.name AS user_name FROM incident_events e LEFT JOIN users u ON u.id = e.user_id
                         WHERE e.incident_id = ? ORDER BY e.at, e.id', [$id]);
    }

    public static function assetIds(int $id): array
    {
        return array_map('intval', array_column(Db::all('SELECT asset_id FROM incident_assets WHERE incident_id = ?', [$id]), 'asset_id'));
    }

    public static function controlIds(int $id): array
    {
        return array_map('intval', array_column(Db::all('SELECT control_id FROM incident_controls WHERE incident_id = ?', [$id]), 'control_id'));
    }

    public static function stats(): array
    {
        return Db::one(
            "SELECT SUM(status <> 'closed') AS open_n,
                    SUM(status <> 'closed' AND severity IN ('high','critical')) AS severe_n,
                    SUM(personal_data_breach = 1 AND authority_notified_at IS NULL AND not_notifiable_reason IS NULL) AS kvkk_pending_n,
                    SUM(personal_data_breach = 1 AND authority_notified_at IS NULL AND not_notifiable_reason IS NULL AND notify_deadline < NOW()) AS kvkk_late_n,
                    SUM(detected_at >= NOW() - INTERVAL 12 MONTH) AS last12_n,
                    ROUND(AVG(CASE WHEN contained_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, detected_at, contained_at) END) / 60, 1) AS mttc_hours
               FROM incidents"
        ) ?? [];
    }

    private static function setLinks(int $id, array $assets, array $controls): void
    {
        Db::exec('DELETE FROM incident_assets WHERE incident_id = ?', [$id]);
        foreach ($assets as $a) {
            Db::exec('INSERT INTO incident_assets (incident_id, asset_id) VALUES (?, ?)', [$id, $a]);
        }
        Db::exec('DELETE FROM incident_controls WHERE incident_id = ?', [$id]);
        foreach ($controls as $c) {
            Db::exec('INSERT INTO incident_controls (incident_id, control_id) VALUES (?, ?)', [$id, $c]);
        }
    }

    private static function fields(array $in): array
    {
        $f = [
            'title'       => str_or_null($in['title'] ?? null, 255),
            'description' => str_or_null($in['description'] ?? null),
            'category'    => (string) ($in['category'] ?? ''),
            'severity'    => (string) ($in['severity'] ?? ''),
            'occurred'    => datetime_or_null($in['occurred_at'] ?? null),
            'detected'    => datetime_or_null($in['detected_at'] ?? null),
            'handler'     => id_or_null($in['handler_user_id'] ?? null),
            'supplier'    => id_or_null($in['supplier_id'] ?? null),
            'pdb'         => ($in['personal_data_breach'] ?? '') === '1' ? 1 : 0,
            'records'     => ctype_digit((string) ($in['affected_records'] ?? '')) ? (int) $in['affected_records'] : null,
        ];
        if ($f['title'] === null || $f['description'] === null || !isset(self::CATEGORIES[$f['category']], self::SEVERITIES[$f['severity']])) {
            throw new \DomainException('Başlık, açıklama, kategori ve önem derecesi zorunlu.');
        }
        if ($f['detected'] === null) {
            throw new \DomainException('Tespit zamanı zorunlu (KVKK bildirim süresi buradan başlar).');
        }
        if (strtotime($f['detected']) > time() + 300) {
            throw new \DomainException('Tespit zamanı ileri bir zaman olamaz.');
        }
        if ($f['occurred'] !== null && $f['occurred'] > $f['detected']) {
            throw new \DomainException('Olayın gerçekleşme zamanı tespit zamanından sonra olamaz.');
        }
        return $f;
    }
}
