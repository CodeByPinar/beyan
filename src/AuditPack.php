<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Denetçi paketi: belgelendirme denetçisine tek dosyada verilecek her şey.
 *
 * İçerik (ZIP):
 *   README.txt                kapsam, kim/ne zaman, dosya listesi
 *   manifest.json             paket meta verisi + her dosyanın SHA-256'sı
 *   SHA256SUMS                sha256sum -c ile doğrulanabilir liste
 *   01-soa/                   onaylı (yoksa çalışma) SoA: json (kanonik), csv, tek başına html
 *   02-kayitlar/*.csv         riskler, varlıklar, tedarikçiler, olaylar, aksiyonlar, belgeler,
 *                             iç denetimler, bulgular, YGG'ler, kontrol testleri, madde durumu
 *   03-egitim/                eğitim matrisi, kayıtlar, belge onayları
 *   04-mevzuat/*.csv          her çerçeve için gereksinim kapsama tablosu
 *   05-kanit/                 uygulanabilir kontrollerin geçerli kanıt dosyaları + index.csv
 *   06-denetim-izi.csv        son N ayın denetim izi
 *
 * Paket diskte tutulmaz; özet (sha256, boyut) audit_packs tablosuna yazılır.
 */
final class AuditPack
{
    public const SECTIONS = [
        'soa'        => 'Uygulanabilirlik Bildirgesi (json, csv, html)',
        'registers'  => 'Kayıtlar: risk, varlık, tedarikçi, olay, aksiyon, belge, denetim, YGG',
        'training'   => 'Eğitim matrisi, kayıtlar ve politika onayları',
        'frameworks' => 'Mevzuat eşleme kapsama tabloları',
        'evidence'   => 'Kanıt dosyaları (uygulanabilir kontroller)',
        'auditlog'   => 'Denetim izi',
    ];

    public const MAX_EVIDENCE_BYTES = 500 * 1024 * 1024;

    public static function available(): bool
    {
        return class_exists(\ZipArchive::class);
    }

    /**
     * Paketi oluşturur. Dönüş: ['path','name','sha256','size','files'].
     * Çağıran dosyayı gönderdikten sonra silmeli.
     */
    public static function build(array $opts, int $userId): array
    {
        if (!self::available()) {
            throw new \DomainException('PHP zip eklentisi kurulu değil (php8.3-zip).');
        }
        $sections = array_values(array_intersect(array_keys(self::SECTIONS), (array) ($opts['sections'] ?? array_keys(self::SECTIONS))));
        if (!$sections) {
            throw new \DomainException('En az bir bölüm seçin.');
        }
        $months = max(1, min(36, (int) ($opts['log_months'] ?? 12)));
        $inclExpired = !empty($opts['include_expired']);

        $tmp = tempnam(sys_get_temp_dir(), 'beyan-pack-');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('ZIP oluşturulamadı.');
        }
        $files = [];
        $add = static function (string $name, string $data) use ($zip, &$files): void {
            $zip->addFromString($name, $data);
            $files[$name] = ['sha256' => hash('sha256', $data), 'size' => strlen($data)];
        };
        $warnings = [];

        $soa = Soa::currentApproved() ?? Soa::workingVersion();
        if (in_array('soa', $sections, true)) {
            if ($soa === null) {
                $warnings[] = 'SoA sürümü yok.';
            } else {
                $vid = (int) $soa['id'];
                $tag = 'v' . $soa['version_no'] . ($soa['status'] === 'approved' ? '' : '-' . $soa['status']);
                $add("01-soa/soa-$tag.json", Soa::canonicalContent($vid));
                $add("01-soa/soa-$tag.csv", self::csv(
                    ['Kontrol', 'Başlık', 'Uygulanabilir', 'Risk', 'Yasal', 'Sözleşme', 'İş', 'Gerekçe', 'Uygulama', 'Sorumlu', 'Hedef tarih'],
                    array_map(static fn ($e) => [
                        $e['code'], $e['title'], $e['applicable'] === null ? '' : ((int) $e['applicable'] ? 'Evet' : 'Hayır'),
                        $e['reason_risk'], $e['reason_legal'], $e['reason_contract'], $e['reason_business'],
                        $e['justification'], $e['impl_status'], $e['owner_name'] ?? '', $e['target_date'],
                    ], Soa::entries($vid))
                ));
                $add("01-soa/soa-$tag.html", self::standaloneSoa($soa));
                if ($soa['status'] !== 'approved') {
                    $warnings[] = 'Onaylı SoA yok; çalışma sürümü eklendi.';
                }
            }
        }

        if (in_array('registers', $sections, true)) {
            $add('02-kayitlar/riskler.csv', self::rows(Risks::list(), [
                'code' => 'Kod', 'title' => 'Başlık', 'owner_name' => 'Sahip', 'likelihood' => 'Olasılık', 'impact' => 'Etki',
                'inherent_score' => 'Doğal', 'treatment' => 'Karar', 'status' => 'Durum', 'res_likelihood' => 'Artık O',
                'res_impact' => 'Artık E', 'residual_score' => 'Artık', 'target_date' => 'Hedef', 'accepted_at' => 'Kabul',
                'next_review' => 'Sonraki gözden geçirme',
            ]));
            $add('02-kayitlar/varliklar.csv', self::rows(Assets::list(), [
                'code' => 'Kod', 'name' => 'Ad', 'asset_type' => 'Tür', 'owner_name' => 'Sahip', 'classification' => 'Sınıf',
                'conf' => 'G', 'integ' => 'B', 'avail' => 'E', 'criticality' => 'Kritiklik', 'personal_data' => 'Kişisel veri',
                'special_category' => 'Özel nitelikli', 'location' => 'Konum', 'status' => 'Durum', 'risk_n' => 'Risk sayısı',
                'next_review' => 'Sonraki gözden geçirme',
            ]));
            $add('02-kayitlar/tedarikciler.csv', self::rows(Suppliers::list(), [
                'code' => 'Kod', 'name' => 'Ad', 'category' => 'Kategori', 'criticality' => 'Kritiklik', 'data_access' => 'Veri erişimi',
                'status' => 'Durum', 'last_score' => 'Son puan', 'last_result' => 'Son sonuç', 'last_assessed' => 'Son değerlendirme',
                'next_review' => 'Sonraki değerlendirme', 'contract_end' => 'Sözleşme bitişi',
            ]));
            $add('02-kayitlar/olaylar.csv', self::rows(Incidents::list(), [
                'code' => 'Kod', 'title' => 'Başlık', 'category' => 'Kategori', 'severity' => 'Önem', 'status' => 'Durum',
                'detected_at' => 'Tespit', 'contained_at' => 'Sınırlandırma', 'resolved_at' => 'Çözüm', 'closed_at' => 'Kapanış',
                'personal_data_breach' => 'Kişisel veri ihlali', 'authority_notified_at' => 'Kurula bildirim',
                'handler_name' => 'Sorumlu',
            ]));
            $add('02-kayitlar/aksiyonlar.csv', self::rows(Actions::list(), [
                'code' => 'Kod', 'title' => 'Başlık', 'type' => 'Tür', 'source' => 'Kaynak', 'status' => 'Durum',
                'owner_name' => 'Sorumlu', 'due_date' => 'Termin', 'completed_at' => 'Tamamlandı', 'verified_at' => 'Doğrulandı',
            ]));
            $add('02-kayitlar/belgeler.csv', self::rows(Documents::list(), [
                'code' => 'Kod', 'title' => 'Başlık', 'doc_type' => 'Tür', 'version' => 'Sürüm', 'status' => 'Durum',
                'owner_name' => 'Sahip', 'approved_at' => 'Onay', 'next_review' => 'Sonraki gözden geçirme',
            ]));
            $add('02-kayitlar/ic-denetimler.csv', self::rows(Audits::list(), [
                'code' => 'Kod', 'title' => 'Başlık', 'status' => 'Durum', 'lead_name' => 'Baş denetçi',
                'planned_start' => 'Plan başlangıç', 'planned_end' => 'Plan bitiş', 'completed_at' => 'Tamamlandı',
            ]));
            $add('02-kayitlar/bulgular.csv', self::rows(Audits::findings(), [
                'code' => 'Kod', 'audit_code' => 'Denetim', 'type' => 'Tür', 'title' => 'Başlık', 'status' => 'Durum',
                'control_code' => 'Kontrol', 'clause_code' => 'Madde', 'closed_at' => 'Kapanış',
            ]));
            $add('02-kayitlar/ygg.csv', self::rows(Reviews::list(), [
                'code' => 'Kod', 'title' => 'Başlık', 'meeting_date' => 'Tarih', 'status' => 'Durum', 'chair_name' => 'Başkan',
                'actions_n' => 'Aksiyon',
            ]));
            $add('02-kayitlar/kontrol-testleri.csv', self::rows(Db::all(
                'SELECT c.code, t.tested_on, t.result, t.sample, u.name AS tester, t.notes
                   FROM control_tests t JOIN controls c ON c.id = t.control_id JOIN users u ON u.id = t.tester_id
                  ORDER BY t.tested_on DESC, c.sort_key'
            ), ['code' => 'Kontrol', 'tested_on' => 'Tarih', 'result' => 'Sonuç', 'sample' => 'Örneklem', 'tester' => 'Test eden', 'notes' => 'Not']));
            $add('02-kayitlar/maddeler.csv', self::rows(Clauses::all(), [
                'code' => 'Madde', 'title' => 'Başlık', 'status' => 'Durum', 'owner_name' => 'Sorumlu', 'note' => 'Not',
            ]));
        }

        if (in_array('training', $sections, true)) {
            $m = Training::matrix();
            $hdr = array_merge(['Sicil', 'Ad', 'Departman'], array_map(static fn ($t) => $t['code'] . ' ' . $t['title'], $m['trainings']));
            $rows = [];
            foreach ($m['people'] as $pe) {
                $r = [$pe['sicil'], $pe['name'], $pe['department']];
                foreach ($m['trainings'] as $t) {
                    $c = $m['cells'][$pe['id']][$t['id']] ?? null;
                    $r[] = $c === null ? '—' : $c['state'] . ($c['date'] ? ' (' . $c['date'] . ')' : '');
                }
                $rows[] = $r;
            }
            $rows[] = ['', 'Uyum', '%' . $m['pct'] . ' (' . $m['compliant'] . '/' . $m['required'] . ')'];
            $add('03-egitim/egitim-matrisi.csv', self::csv($hdr, $rows));
            $add('03-egitim/egitim-kayitlari.csv', self::rows(Training::records([]), [
                'training_code' => 'Eğitim', 'training_title' => 'Başlık', 'sicil' => 'Sicil', 'person_name' => 'Ad',
                'department' => 'Departman', 'completed_on' => 'Tarih', 'method' => 'Yöntem', 'score' => 'Puan', 'passed' => 'Geçti',
            ]));
            $add('03-egitim/politika-onaylari.csv', self::rows(Db::all(
                'SELECT d.code, a.doc_version, pe.sicil, pe.name, pe.department, a.acked_at, a.method
                   FROM document_acks a JOIN documents d ON d.id = a.document_id JOIN personnel pe ON pe.id = a.personnel_id
                  ORDER BY d.code, a.acked_at'
            ), ['code' => 'Belge', 'doc_version' => 'Sürüm', 'sicil' => 'Sicil', 'name' => 'Ad', 'department' => 'Departman',
                'acked_at' => 'Onay', 'method' => 'Yöntem']));
        }

        if (in_array('frameworks', $sections, true)) {
            foreach (Db::all('SELECT * FROM frameworks WHERE is_active = 1 ORDER BY id') as $fw) {
                $rows = [];
                foreach (Frameworks::requirements((int) $fw['id']) as $r) {
                    $rows[] = [
                        $r['ref'], $r['grp'] ?? '', $r['title'], Frameworks::STATES[$r['state']][0] ?? $r['state'], $r['pct'],
                        implode(', ', array_map(static fn ($c) => $c['code'], $r['controls'])),
                        implode(', ', array_map(static fn ($c) => $c['code'], $r['clauses'])),
                        implode(', ', $r['conflicts']), $r['na_reason'] ?? '', $r['note'] ?? '',
                    ];
                }
                $add('04-mevzuat/' . self::slug($fw['code']) . '.csv', self::csv(
                    ['Ref', 'Grup', 'Gereksinim', 'Durum', '%', 'Kontroller', 'Maddeler', 'Çelişki (hariç kontrol)', 'Kapsam dışı gerekçesi', 'Not'],
                    $rows
                ));
            }
        }

        if (in_array('evidence', $sections, true)) {
            $where = $inclExpired ? '' : ' AND (ev.valid_until IS NULL OR ev.valid_until >= CURDATE())';
            $evs = Db::all(
                "SELECT ev.*, GROUP_CONCAT(DISTINCT c.code ORDER BY c.sort_key SEPARATOR ' ') AS controls
                   FROM evidence ev
                   JOIN evidence_control ec ON ec.evidence_id = ev.id
                   JOIN controls c ON c.id = ec.control_id
                   JOIN soa_entries e ON e.control_id = c.id AND e.soa_version_id = ? AND e.applicable = 1
                  WHERE ev.deleted_at IS NULL$where
               GROUP BY ev.id ORDER BY MIN(c.sort_key), ev.id",
                [$soa['id'] ?? 0]
            );
            $total = 0;
            $index = [];
            foreach ($evs as $ev) {
                $src = Evidence::dir() . '/' . $ev['stored_name'];
                $status = 'eklendi';
                $inZip = '';
                if (!is_file($src)) {
                    $status = 'diskte yok';
                } elseif (hash_file('sha256', $src) !== $ev['sha256']) {
                    $status = 'ÖZET UYUŞMUYOR — eklenmedi';
                    $warnings[] = "Kanıt #{$ev['id']} özeti kayıtla uyuşmuyor.";
                } elseif ($total + (int) $ev['size_bytes'] > self::MAX_EVIDENCE_BYTES) {
                    $status = 'boyut sınırı — eklenmedi';
                } else {
                    $first = explode(' ', (string) $ev['controls'])[0];
                    $inZip = '05-kanit/' . self::slug($first) . '/' . $ev['id'] . '-' . self::slug($ev['original_name']);
                    $zip->addFile($src, $inZip);
                    $files[$inZip] = ['sha256' => $ev['sha256'], 'size' => (int) $ev['size_bytes']];
                    $total += (int) $ev['size_bytes'];
                }
                $index[] = [$ev['id'], $ev['title'], $ev['controls'], $ev['original_name'], $ev['sha256'], $ev['valid_until'], $ev['uploaded_at'], $status, $inZip];
            }
            $add('05-kanit/index.csv', self::csv(['No', 'Başlık', 'Kontroller', 'Dosya', 'SHA-256', 'Geçerlilik', 'Yükleme', 'Durum', 'Paketteki yol'], $index));
        }

        if (in_array('auditlog', $sections, true)) {
            $add('06-denetim-izi.csv', self::rows(Db::all(
                "SELECT l.created_at, u.email, l.action, l.entity, l.entity_id, l.detail, l.ip
                   FROM audit_log l LEFT JOIN users u ON u.id = l.user_id
                  WHERE l.created_at >= NOW() - INTERVAL $months MONTH ORDER BY l.id"
            ), ['created_at' => 'Zaman', 'email' => 'Kullanıcı', 'action' => 'İşlem', 'entity' => 'Varlık', 'entity_id' => 'No',
                'detail' => 'Ayrıntı', 'ip' => 'IP']));
        }

        $org = setting('org_name');
        $now = date('Y-m-d H:i:s');
        $who = Db::value('SELECT name FROM users WHERE id = ?', [$userId]);
        $manifest = [
            'format'       => 'beyan-auditpack/1',
            'generator'    => 'Beyan ' . BEYAN_VERSION,
            'organization' => $org,
            'created_at'   => $now,
            'created_by'   => $who,
            'soa'          => $soa ? ['version' => (int) $soa['version_no'], 'status' => $soa['status'], 'content_sha256' => Soa::contentHash((int) $soa['id'])] : null,
            'sections'     => $sections,
            'log_months'   => $months,
            'warnings'     => $warnings,
            'files'        => $files,
        ];
        $add('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $sums = '';
        foreach ($files as $n => $f) {
            if ($n !== 'manifest.json') {
                $sums .= $f['sha256'] . '  ' . $n . "\n";
            }
        }
        $sums .= $files['manifest.json']['sha256'] . "  manifest.json\n";
        $zip->addFromString('SHA256SUMS', $sums);

        $readme = "BEYAN DENETÇİ PAKETİ\n====================\n\n"
            . "Kuruluş     : $org\nOluşturulma : $now\nOluşturan   : $who\n"
            . 'SoA         : ' . ($soa ? 'v' . $soa['version_no'] . ' (' . $soa['status'] . ')' : '—') . "\n\n"
            . "Bütünlük: paketi açtıktan sonra klasörde\n    sha256sum -c SHA256SUMS\nkomutunu çalıştırın. SoA json dosyasının özeti manifest.json\n"
            . "içindeki soa.content_sha256 ile ve uygulamadaki /soa/{no}/verify sayfası ile karşılaştırılabilir.\n\n"
            . "Bölümler:\n" . implode('', array_map(static fn ($s) => '  - ' . self::SECTIONS[$s] . "\n", $sections))
            . ($warnings ? "\nUyarılar:\n" . implode('', array_map(static fn ($w) => "  ! $w\n", $warnings)) : '')
            . "\nCSV dosyaları noktalı virgül ayraçlı, UTF-8 (BOM) kodludur; Excel'de doğrudan açılır.\n";
        $zip->addFromString('README.txt', $readme);

        $count = $zip->numFiles;
        if (!$zip->close()) {
            throw new \RuntimeException('ZIP yazılamadı.');
        }
        $name = 'beyan-denetci-paketi-' . date('Ymd-His') . '.zip';
        $sha = hash_file('sha256', $tmp);
        $size = filesize($tmp);
        $packId = Db::insert('INSERT INTO audit_packs (created_by, file_name, sha256, size_bytes, file_count, options) VALUES (?, ?, ?, ?, ?, ?)',
            [$userId, $name, $sha, $size, $count, json_encode(['sections' => $sections, 'log_months' => $months, 'include_expired' => $inclExpired, 'warnings' => $warnings], JSON_UNESCAPED_UNICODE)]);
        Audit::log('auditpack.create', 'audit_pack', (string) $packId, "$count dosya, $size bayt, SHA-256 $sha");
        return ['path' => $tmp, 'name' => $name, 'sha256' => $sha, 'size' => $size, 'files' => $count, 'warnings' => $warnings];
    }

    public static function history(int $limit = 20): array
    {
        return Db::all('SELECT p.*, u.name AS creator FROM audit_packs p JOIN users u ON u.id = p.created_by ORDER BY p.id DESC LIMIT ' . (int) $limit);
    }

    public static function send(array $pack): never
    {
        header('Content-Type: application/zip');
        header('Content-Length: ' . $pack['size']);
        header('Content-Disposition: attachment; filename="' . $pack['name'] . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($pack['path']);
        @unlink($pack['path']);
        exit;
    }

    /** Seçili sütunlarla, başlıkları Türkçe CSV. */
    private static function rows(array $rows, array $cols): string
    {
        return self::csv(array_values($cols), array_map(
            static fn (array $r) => array_map(static fn ($k) => $r[$k] ?? '', array_keys($cols)),
            $rows
        ));
    }

    private static function csv(array $header, array $rows): string
    {
        $h = fopen('php://temp', 'w+');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, $header, ';', '"', '');
        foreach ($rows as $r) {
            fputcsv($h, array_map([Csv::class, 'cell'], $r), ';', '"', '');
        }
        rewind($h);
        $out = (string) stream_get_contents($h);
        fclose($h);
        return $out;
    }

    private static function slug(string $s): string
    {
        $s = strtr($s, ['ç' => 'c', 'Ç' => 'C', 'ğ' => 'g', 'Ğ' => 'G', 'ı' => 'i', 'İ' => 'I', 'ö' => 'o', 'Ö' => 'O', 'ş' => 's', 'Ş' => 'S', 'ü' => 'u', 'Ü' => 'U']);
        return trim(preg_replace('/[^A-Za-z0-9._-]+/', '_', $s), '_') ?: 'dosya';
    }

    /** Yazdırma görünümünü dış dosyaya bağımlı olmadan (CSS gömülü) üretir. */
    private static function standaloneSoa(array $v): string
    {
        $approver = $v['approved_by'] ? Db::value('SELECT name FROM users WHERE id = ?', [$v['approved_by']]) : null;
        $body = View::partial('soa_print', [
            'title' => "Uygulanabilirlik Bildirgesi v{$v['version_no']}", 'v' => $v,
            'entries' => Soa::entries((int) $v['id']), 'approver' => $approver,
        ]);
        $css = (string) @file_get_contents(BEYAN_ROOT . '/public/assets/print.css');
        return "<!doctype html>\n<html lang=\"tr\"><head><meta charset=\"utf-8\"><title>"
            . e("Uygulanabilirlik Bildirgesi v{$v['version_no']} · " . setting('org_name'))
            . "</title><style>$css</style></head><body>$body</body></html>\n";
    }
}
