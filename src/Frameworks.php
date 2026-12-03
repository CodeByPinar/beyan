<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Mevzuat ve çerçeve eşlemesi: Bilgi ve İletişim Güvenliği Rehberi, KVKK
 * teknik/idari tedbirleri, NIST CSF 2.0 ve kurumun yüklediği diğerleri.
 *
 * Her gereksinim Ek A kontrollerine ve/veya 4–10. maddelere eşlenir. Kapsama,
 * üzerinde çalışılan SoA sürümünden ve madde durumlarından hesaplanır; böylece
 * tek SoA ile "Rehber uyumumuz yüzde kaç?" sorusu yanıtlanır.
 */
final class Frameworks
{
    public const STATES = [
        'met'      => ['Karşılanıyor', 'ok'],
        'partial'  => ['Kısmen', 'part'],
        'gap'      => ['Boşluk', 'crit'],
        'unmapped' => ['Eşlenmemiş', 'low'],
        'na'       => ['Kapsam dışı', 'muted'],
    ];

    public static function all(): array
    {
        $out = [];
        foreach (Db::all('SELECT * FROM frameworks ORDER BY is_active DESC, id') as $fw) {
            $fw['summary'] = self::summary(self::requirements((int) $fw['id']));
            $out[] = $fw;
        }
        return $out;
    }

    public static function get(string $code): ?array
    {
        return Db::one('SELECT * FROM frameworks WHERE code = ?', [$code]);
    }

    public static function requirement(int $id): ?array
    {
        return Db::one('SELECT r.*, f.code AS fw_code, f.name AS fw_name FROM fw_requirements r JOIN frameworks f ON f.id = r.framework_id
                         WHERE r.id = ?', [$id]);
    }

    /** Gereksinimler, eşlenen kontroller/maddeler ve hesaplanan kapsama durumu. */
    public static function requirements(int $fwId, ?int $onlyId = null): array
    {
        $v = Soa::workingVersion();
        $reqs = Db::all('SELECT * FROM fw_requirements WHERE framework_id = ?' . ($onlyId ? ' AND id = ?' : '') . ' ORDER BY sort_key, ref',
            $onlyId ? [$fwId, $onlyId] : [$fwId]);
        if (!$reqs) {
            return [];
        }
        $ids = implode(',', array_map(static fn ($r) => (int) $r['id'], $reqs));
        $ctl = [];
        foreach (Db::all(
            "SELECT m.requirement_id, c.id, c.code, c.title, e.applicable, e.impl_status
               FROM fw_mappings m JOIN controls c ON c.id = m.control_id
          LEFT JOIN soa_entries e ON e.control_id = c.id AND e.soa_version_id = ?
              WHERE m.requirement_id IN ($ids) ORDER BY c.sort_key",
            [$v['id'] ?? 0]
        ) as $row) {
            $ctl[(int) $row['requirement_id']][] = $row;
        }
        $cls = [];
        foreach (Db::all(
            "SELECT m.requirement_id, cl.id, cl.code, cl.title, s.status FROM fw_clause_map m
               JOIN clauses cl ON cl.id = m.clause_id JOIN clause_status s ON s.clause_id = cl.id
              WHERE m.requirement_id IN ($ids) ORDER BY cl.sort_key"
        ) as $row) {
            $cls[(int) $row['requirement_id']][] = $row;
        }
        foreach ($reqs as &$r) {
            $r['controls'] = $ctl[(int) $r['id']] ?? [];
            $r['clauses'] = $cls[(int) $r['id']] ?? [];
            [$r['state'], $r['pct'], $r['conflicts']] = self::evaluate($r);
        }
        return $reqs;
    }

    /** @return array{0:string,1:int,2:list<string>} durum, yüzde, çelişen (hariç tutulmuş) kontroller */
    public static function evaluate(array $r): array
    {
        if ((int) $r['applicable'] === 0) {
            return ['na', 0, []];
        }
        $parts = [];
        $conflicts = [];
        foreach ($r['controls'] as $c) {
            if ($c['applicable'] !== null && (int) $c['applicable'] === 0) {
                $conflicts[] = $c['code'];
                $parts[] = 0.0;
                continue;
            }
            $parts[] = (int) ($c['applicable'] ?? 0) === 1
                ? match ($c['impl_status']) { 'implemented' => 1.0, 'partial' => 0.5, default => 0.0 }
                : 0.0;
        }
        foreach ($r['clauses'] as $c) {
            $parts[] = match ($c['status']) { 'implemented' => 1.0, 'partial' => 0.5, default => 0.0 };
        }
        if (!$parts) {
            return ['unmapped', 0, []];
        }
        $avg = array_sum($parts) / count($parts);
        $state = $avg >= 0.999 ? 'met' : ($avg > 0 ? 'partial' : 'gap');
        return [$state, (int) round($avg * 100), $conflicts];
    }

    public static function summary(array $reqs): array
    {
        $s = array_fill_keys(array_keys(self::STATES), 0);
        $num = 0.0;
        $den = 0;
        $conf = 0;
        foreach ($reqs as $r) {
            $s[$r['state']]++;
            $conf += $r['conflicts'] ? 1 : 0;
            if (in_array($r['state'], ['met', 'partial', 'gap', 'unmapped'], true)) {
                $den++;
                $num += $r['pct'] / 100;
            }
        }
        return $s + ['total' => count($reqs), 'pct' => $den ? (int) round($num * 100 / $den) : 0, 'conflicts' => $conf];
    }

    public static function saveRequirement(array $r, array $in, int $userId): void
    {
        $applicable = ($in['applicable'] ?? '1') === '1' ? 1 : 0;
        $reason = str_or_null($in['na_reason'] ?? null);
        if (!$applicable && $reason === null) {
            throw new \DomainException('Kapsam dışı bırakılan gereksinim için gerekçe yazın.');
        }
        Db::tx(static function () use ($r, $in, $applicable, $reason, $userId): void {
            Db::exec('UPDATE fw_requirements SET applicable = ?, na_reason = ?, note = ?, updated_by = ? WHERE id = ?',
                [$applicable, $applicable ? null : $reason, str_or_null($in['note'] ?? null), $userId, $r['id']]);
            Db::exec('DELETE FROM fw_mappings WHERE requirement_id = ?', [$r['id']]);
            foreach (id_list($in['control_ids'] ?? []) as $cid) {
                Db::exec('INSERT INTO fw_mappings (requirement_id, control_id) VALUES (?, ?)', [$r['id'], $cid]);
            }
            Db::exec('DELETE FROM fw_clause_map WHERE requirement_id = ?', [$r['id']]);
            foreach (id_list($in['clause_ids'] ?? []) as $clid) {
                Db::exec('INSERT INTO fw_clause_map (requirement_id, clause_id) VALUES (?, ?)', [$r['id'], $clid]);
            }
            Audit::log('framework.requirement', 'fw_requirement', $r['fw_code'] . ':' . $r['ref'], ['applicable' => $applicable]);
        });
    }

    public static function createFramework(array $in): string
    {
        $code = strtoupper(trim((string) ($in['code'] ?? '')));
        if (!preg_match('/^[A-Z0-9][A-Z0-9-]{1,19}$/', $code)) {
            throw new \DomainException('Kod 2–20 karakter; büyük harf, rakam ve tire.');
        }
        $name = str_or_null($in['name'] ?? null, 200);
        $issuer = str_or_null($in['issuer'] ?? null, 200);
        if ($name === null || $issuer === null) {
            throw new \DomainException('Ad ve yayımlayan kurum zorunlu.');
        }
        Db::insert('INSERT INTO frameworks (code, name, issuer, version_label, description) VALUES (?, ?, ?, ?, ?)',
            [$code, $name, $issuer, str_or_null($in['version_label'] ?? null, 60) ?? '—', str_or_null($in['description'] ?? null)]);
        Audit::log('framework.create', 'framework', $code);
        return $code;
    }

    /**
     * Gereksinim listesini CSV'den yükler/günceller.
     * Başlıklar: ref;grup;baslik;kontroller;maddeler  (kontroller: "5.15,8.5", maddeler: "6.1.2")
     */
    public static function import(array $fw, string $path, bool $dryRun): array
    {
        $rows = Csv::parse($path);
        $ctl = array_column(Db::all('SELECT id, code FROM controls'), 'id', 'code');
        $cl = array_column(Db::all('SELECT id, code FROM clauses'), 'id', 'code');
        $errors = [];
        $ok = [];
        foreach ($rows as $n => $r) {
            $line = $n + 2;
            $ref = trim((string) ($r['ref'] ?? ''));
            $title = trim((string) ($r['baslik'] ?? ($r['başlık'] ?? '')));
            if ($ref === '' || $title === '') {
                $errors[] = "Satır $line: ref ve baslik zorunlu.";
                continue;
            }
            $cids = [];
            foreach (array_filter(array_map('trim', explode(',', str_replace(['A.', ' '], '', (string) ($r['kontroller'] ?? ''))))) as $c) {
                if (!isset($ctl[$c])) {
                    $errors[] = "Satır $line: bilinmeyen kontrol $c.";
                    continue 2;
                }
                $cids[] = (int) $ctl[$c];
            }
            $clids = [];
            foreach (array_filter(array_map('trim', explode(',', (string) ($r['maddeler'] ?? '')))) as $c) {
                if (!isset($cl[$c])) {
                    $errors[] = "Satır $line: bilinmeyen madde $c.";
                    continue 2;
                }
                $clids[] = (int) $cl[$c];
            }
            $ok[] = ['ref' => mb_substr($ref, 0, 40), 'grp' => mb_substr(trim((string) ($r['grup'] ?? '')) ?: 'Genel', 0, 120),
                     'title' => mb_substr($title, 0, 300), 'controls' => $cids, 'clauses' => $clids, 'sort' => ($n + 1) * 10];
        }
        if (!$rows) {
            $errors[] = 'Dosyada satır yok. Başlıklar: ref;grup;baslik;kontroller;maddeler';
        }
        $created = 0;
        $updated = 0;
        if (!$errors && !$dryRun) {
            Db::tx(static function () use ($fw, $ok, &$created, &$updated): void {
                foreach ($ok as $o) {
                    $id = Db::value('SELECT id FROM fw_requirements WHERE framework_id = ? AND ref = ?', [$fw['id'], $o['ref']]);
                    if ($id) {
                        Db::exec('UPDATE fw_requirements SET grp = ?, title = ?, sort_key = ? WHERE id = ?', [$o['grp'], $o['title'], $o['sort'], $id]);
                        $updated++;
                    } else {
                        $id = Db::insert('INSERT INTO fw_requirements (framework_id, ref, grp, title, sort_key) VALUES (?, ?, ?, ?, ?)',
                            [$fw['id'], $o['ref'], $o['grp'], $o['title'], $o['sort']]);
                        $created++;
                    }
                    if ($o['controls'] || $o['clauses']) {
                        Db::exec('DELETE FROM fw_mappings WHERE requirement_id = ?', [$id]);
                        Db::exec('DELETE FROM fw_clause_map WHERE requirement_id = ?', [$id]);
                        foreach ($o['controls'] as $c) {
                            Db::exec('INSERT INTO fw_mappings (requirement_id, control_id) VALUES (?, ?)', [$id, $c]);
                        }
                        foreach ($o['clauses'] as $c) {
                            Db::exec('INSERT INTO fw_clause_map (requirement_id, clause_id) VALUES (?, ?)', [$id, $c]);
                        }
                    }
                }
                Audit::log('framework.import', 'framework', $fw['code'], ['created' => $created, 'updated' => $updated]);
            });
        }
        return ['rows' => count($rows), 'valid' => count($ok), 'errors' => $errors, 'created' => $created, 'updated' => $updated,
                'applied' => !$errors && !$dryRun];
    }

    /** Bir Ek A kontrolünün karşıladığı mevzuat gereksinimleri. */
    public static function forControl(int $controlId): array
    {
        return Db::all(
            'SELECT f.code AS fw_code, f.name AS fw_name, r.id, r.ref, r.title FROM fw_mappings m
               JOIN fw_requirements r ON r.id = m.requirement_id JOIN frameworks f ON f.id = r.framework_id
              WHERE m.control_id = ? AND f.is_active = 1 ORDER BY f.id, r.sort_key',
            [$controlId]
        );
    }

    /** Uygulanabilir gereksinimin dayandığı bir kontrol SoA'da hariç tutulmuş (tutarlılık denetimi). */
    public static function conflicts(): array
    {
        $out = [];
        foreach (Db::all('SELECT * FROM frameworks WHERE is_active = 1') as $fw) {
            foreach (self::requirements((int) $fw['id']) as $r) {
                if ($r['conflicts']) {
                    $out[] = ['fw' => $fw, 'req' => $r];
                }
            }
        }
        return $out;
    }
}
