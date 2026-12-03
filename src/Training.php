<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Personel, farkındalık eğitimi ve politika onayları (Ek A 6.3, madde 7.2–7.3).
 *
 * Eğitim matrisi: zorunlu eğitimler × kapsamdaki etkin personel. Bir hücre
 * "geçerli" sayılır ancak son geçen kaydın süresi dolmamışsa. Eğitim ve onay
 * kayıtları yalnızca eklenebilir; geçti/kaldı eşik puana göre veritabanında
 * hesaplanır.
 */
final class Training
{
    public const TOPICS = [
        'awareness'  => 'Genel farkındalık',
        'phishing'   => 'Oltalama tatbikatı',
        'kvkk'       => 'KVKK / kişisel veri',
        'secure_dev' => 'Güvenli yazılım',
        'incident'   => 'Olay bildirimi',
        'role'       => 'Role özel',
        'onboarding' => 'İşe başlangıç',
    ];
    public const METHODS = ['online' => 'Çevrim içi', 'classroom' => 'Sınıf içi', 'document' => 'Doküman okuma'];
    public const CELL = [
        'valid'    => ['Geçerli', 'ok'],
        'expiring' => ['Süresi doluyor', 'part'],
        'expired'  => ['Süresi doldu', 'crit'],
        'failed'   => ['Başarısız', 'crit'],
        'missing'  => ['Almadı', 'muted'],
    ];

    // ------------------------------------------------------------ Personel
    public static function savePerson(?array $p, array $in): string
    {
        $sicil = str_or_null($in['sicil'] ?? null, 32);
        $name = str_or_null($in['name'] ?? null, 120);
        $dept = str_or_null($in['department'] ?? null, 100);
        $email = str_or_null($in['email'] ?? null, 190);
        if ($sicil === null || $name === null || $dept === null) {
            throw new \DomainException('Sicil, ad ve departman zorunlu.');
        }
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \DomainException("Geçersiz e-posta: $email");
        }
        $email = $email !== null ? mb_strtolower($email) : null;
        $start = is_date($in['start_date'] ?? null) ? $in['start_date'] : null;
        $uid = $email !== null ? Db::value('SELECT id FROM users WHERE email = ?', [$email]) : null;
        if ($p === null) {
            Db::insert('INSERT INTO personnel (sicil, name, email, department, job_title, start_date, user_id) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$sicil, $name, $email, $dept, str_or_null($in['job_title'] ?? null, 100), $start, $uid]);
            Audit::log('personnel.create', 'personnel', $sicil);
        } else {
            Db::exec('UPDATE personnel SET sicil = ?, name = ?, email = ?, department = ?, job_title = ?, start_date = ?,
                             user_id = COALESCE(?, user_id) WHERE id = ?',
                [$sicil, $name, $email, $dept, str_or_null($in['job_title'] ?? null, 100), $start, $uid, $p['id']]);
            Audit::log('personnel.update', 'personnel', $sicil);
        }
        return $sicil;
    }

    /** Yeni kullanıcı (ör. dizinden) oluşunca aynı e-postalı personel kaydına bağla. */
    public static function linkUser(int $userId, string $email): void
    {
        Db::exec('UPDATE personnel SET user_id = ? WHERE email = ? AND user_id IS NULL', [$userId, mb_strtolower($email)]);
    }

    public static function leave(array $p, string $date): void
    {
        if (!is_date($date)) {
            throw new \DomainException('Ayrılış tarihi girin.');
        }
        Db::exec("UPDATE personnel SET status = 'left', end_date = ? WHERE id = ?", [$date, $p['id']]);
        Audit::log('personnel.leave', 'personnel', $p['sicil']);
    }

    /**
     * İK listesinden içe aktarım. Başlıklar: sicil;ad;departman;unvan;eposta;baslangic
     * Tüm satırlar doğrulanır; hata varsa hiçbiri yazılmaz.
     */
    public static function importPeople(string $path, bool $dryRun): array
    {
        $rows = Csv::parse($path);
        $errors = [];
        $ok = [];
        foreach ($rows as $n => $r) {
            $line = $n + 2;
            $in = ['sicil' => $r['sicil'] ?? '', 'name' => $r['ad'] ?? ($r['ad soyad'] ?? ''), 'department' => $r['departman'] ?? '',
                   'job_title' => $r['unvan'] ?? '', 'email' => $r['eposta'] ?? ($r['e-posta'] ?? ''), 'start_date' => $r['baslangic'] ?? ''];
            if (trim($in['sicil']) === '' || trim($in['name']) === '' || trim($in['department']) === '') {
                $errors[] = "Satır $line: sicil, ad ve departman zorunlu.";
                continue;
            }
            if (trim($in['email']) !== '' && !filter_var(trim($in['email']), FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Satır $line: geçersiz e-posta.";
                continue;
            }
            $ok[] = $in;
        }
        if (!$rows) {
            $errors[] = 'Dosyada satır yok. Başlıklar: sicil;ad;departman;unvan;eposta;baslangic';
        }
        $created = 0;
        $updated = 0;
        if (!$errors && !$dryRun) {
            Db::tx(static function () use ($ok, &$created, &$updated): void {
                foreach ($ok as $in) {
                    $p = Db::one('SELECT * FROM personnel WHERE sicil = ?', [trim($in['sicil'])]);
                    self::savePerson($p, $in);
                    $p ? $updated++ : $created++;
                }
            });
        }
        return ['rows' => count($rows), 'valid' => count($ok), 'errors' => $errors, 'created' => $created, 'updated' => $updated,
                'applied' => !$errors && !$dryRun];
    }

    public static function people(array $f = []): array
    {
        $where = ['1=1'];
        $p = [];
        if (($f['status'] ?? 'active') !== 'all') {
            $where[] = "pe.status = 'active'";
        }
        if (($f['dept'] ?? '') !== '') {
            $where[] = 'pe.department = ?';
            $p[] = $f['dept'];
        }
        if (($f['q'] ?? '') !== '') {
            $where[] = '(pe.sicil LIKE ? OR pe.name LIKE ? OR pe.email LIKE ?)';
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            array_push($p, $like, $like, $like);
        }
        return Db::all('SELECT pe.*, u.name AS user_name FROM personnel pe LEFT JOIN users u ON u.id = pe.user_id
                         WHERE ' . implode(' AND ', $where) . ' ORDER BY pe.status, pe.department, pe.name', $p);
    }

    public static function departments(): array
    {
        return array_column(Db::all("SELECT DISTINCT department FROM personnel WHERE status = 'active' ORDER BY department"), 'department');
    }

    public static function personForUser(int $userId): ?array
    {
        return Db::one("SELECT * FROM personnel WHERE user_id = ? AND status = 'active'", [$userId]);
    }

    // ------------------------------------------------------------ Eğitimler
    public static function saveTraining(?array $t, array $in, int $userId): string
    {
        $title = str_or_null($in['title'] ?? null, 200);
        $topic = (string) ($in['topic'] ?? '');
        $aud = ($in['audience'] ?? 'all') === 'department' ? 'department' : 'all';
        $audVal = $aud === 'department' ? str_or_null($in['audience_value'] ?? null, 100) : null;
        $valid = in_array((int) ($in['validity_months'] ?? 0), [6, 12, 24, 36], true) ? (int) $in['validity_months'] : null;
        $pass = ctype_digit((string) ($in['pass_score'] ?? '')) && (int) $in['pass_score'] >= 1 && (int) $in['pass_score'] <= 100
            ? (int) $in['pass_score'] : null;
        $owner = (int) ($in['owner_user_id'] ?? 0);
        if ($title === null || !isset(self::TOPICS[$topic]) || $owner <= 0) {
            throw new \DomainException('Başlık, konu ve sorumlu zorunlu.');
        }
        if ($aud === 'department' && $audVal === null) {
            throw new \DomainException('Hedef departmanı yazın.');
        }
        $vals = [$title, $topic, str_or_null($in['description'] ?? null), ($in['mandatory'] ?? '') === '1' ? 1 : 0, $aud, $audVal, $valid, $pass, $owner];
        if ($t === null) {
            $code = Seq::next('EGT');
            Db::insert('INSERT INTO trainings (code, title, topic, description, mandatory, audience, audience_value, validity_months,
                               pass_score, owner_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', array_merge([$code], $vals));
            Audit::log('training.create', 'training', $code);
            return $code;
        }
        Db::exec('UPDATE trainings SET title = ?, topic = ?, description = ?, mandatory = ?, audience = ?, audience_value = ?,
                         validity_months = ?, pass_score = ?, owner_user_id = ? WHERE id = ?', array_merge($vals, [$t['id']]));
        Audit::log('training.update', 'training', $t['code']);
        return $t['code'];
    }

    public static function retire(array $t): void
    {
        Db::exec("UPDATE trainings SET status = 'retired' WHERE id = ?", [$t['id']]);
        Audit::log('training.retire', 'training', $t['code']);
    }

    public static function training(string $code): ?array
    {
        return Db::one('SELECT t.*, u.name AS owner_name FROM trainings t JOIN users u ON u.id = t.owner_user_id WHERE t.code = ?', [$code]);
    }

    public static function trainings(bool $activeOnly = true): array
    {
        return Db::all('SELECT t.*, u.name AS owner_name FROM trainings t JOIN users u ON u.id = t.owner_user_id'
            . ($activeOnly ? " WHERE t.status = 'active'" : '') . ' ORDER BY t.status, t.mandatory DESC, t.code');
    }

    /** Toplu tamamlama kaydı: aynı tarih ve yöntemle birden çok kişi. Puanlar kişi başına. */
    public static function record(array $t, array $personnelIds, string $date, string $method, array $scores, ?int $evidenceId, int $userId): int
    {
        if (!$personnelIds) {
            throw new \DomainException('En az bir kişi seçin.');
        }
        if (!is_date($date) || !isset(self::METHODS[$method])) {
            throw new \DomainException('Tarih ve yöntem zorunlu.');
        }
        return Db::tx(static function () use ($t, $personnelIds, $date, $method, $scores, $evidenceId, $userId): int {
            foreach ($personnelIds as $pid) {
                $s = $scores[$pid] ?? '';
                Db::insert('INSERT INTO training_records (training_id, personnel_id, completed_on, score, method, evidence_id, recorded_by)
                            VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$t['id'], $pid, $date, ctype_digit((string) $s) ? min(100, (int) $s) : null, $method, $evidenceId, $userId]);
            }
            Audit::log('training.record', 'training', $t['code'], ['n' => count($personnelIds), 'date' => $date]);
            return count($personnelIds);
        });
    }

    public static function records(array $f): array
    {
        $where = ['1=1'];
        $p = [];
        if (isset($f['training_id'])) {
            $where[] = 'r.training_id = ?';
            $p[] = (int) $f['training_id'];
        }
        if (isset($f['personnel_id'])) {
            $where[] = 'r.personnel_id = ?';
            $p[] = (int) $f['personnel_id'];
        }
        return Db::all(
            'SELECT r.*, t.code AS training_code, t.title AS training_title, t.validity_months, pe.sicil, pe.name AS person_name,
                    pe.department, u.name AS recorder, ev.title AS evidence_title,
                    IF(t.validity_months IS NULL, NULL, r.completed_on + INTERVAL t.validity_months MONTH) AS expires_on
               FROM training_records r JOIN trainings t ON t.id = r.training_id JOIN personnel pe ON pe.id = r.personnel_id
               JOIN users u ON u.id = r.recorded_by LEFT JOIN evidence ev ON ev.id = r.evidence_id
              WHERE ' . implode(' AND ', $where) . ' ORDER BY r.completed_on DESC, r.id DESC LIMIT 500',
            $p
        );
    }

    /**
     * Eğitim matrisi. Dönüş: ['trainings' => [...], 'people' => [...], 'cells' => [pid][tid] => [state, date, expires], 'summary' => ...]
     */
    public static function matrix(?string $dept = null): array
    {
        $trainings = Db::all("SELECT * FROM trainings WHERE status = 'active' AND mandatory = 1 ORDER BY code");
        $people = Db::all("SELECT * FROM personnel WHERE status = 'active'" . ($dept ? ' AND department = ?' : '') . ' ORDER BY department, name',
            $dept ? [$dept] : []);
        $latest = [];
        $latestPass = [];
        foreach (Db::all('SELECT training_id, personnel_id, completed_on, passed FROM training_records ORDER BY completed_on, id') as $r) {
            $k = $r['personnel_id'] . ':' . $r['training_id'];
            $latest[$k] = $r;
            if ((int) $r['passed'] === 1) {
                $latestPass[$k] = $r;
            }
        }
        $today = date('Y-m-d');
        $soon = date('Y-m-d', strtotime('+30 days'));
        $cells = [];
        $req = 0;
        $okN = 0;
        $byTraining = [];
        $byDept = [];
        foreach ($people as $pe) {
            foreach ($trainings as $t) {
                if ($t['audience'] === 'department' && mb_strtolower($t['audience_value']) !== mb_strtolower($pe['department'])) {
                    continue;
                }
                $k = $pe['id'] . ':' . $t['id'];
                $pass = $latestPass[$k] ?? null;
                $last = $latest[$k] ?? null;
                $exp = $pass && $t['validity_months'] ? date('Y-m-d', strtotime($pass['completed_on'] . ' +' . (int) $t['validity_months'] . ' months')) : null;
                $state = match (true) {
                    $pass !== null && ($exp === null || $exp >= $soon) => 'valid',
                    $pass !== null && $exp >= $today                    => 'expiring',
                    $pass !== null                                      => 'expired',
                    $last !== null                                      => 'failed',
                    default                                             => 'missing',
                };
                $cells[$pe['id']][$t['id']] = ['state' => $state, 'date' => $pass['completed_on'] ?? ($last['completed_on'] ?? null), 'expires' => $exp];
                $good = in_array($state, ['valid', 'expiring'], true);
                $req++;
                $okN += (int) $good;
                $byTraining[$t['id']] = [($byTraining[$t['id']][0] ?? 0) + (int) $good, ($byTraining[$t['id']][1] ?? 0) + 1];
                $byDept[$pe['department']] = [($byDept[$pe['department']][0] ?? 0) + (int) $good, ($byDept[$pe['department']][1] ?? 0) + 1];
            }
        }
        return [
            'trainings'  => $trainings,
            'people'     => $people,
            'cells'      => $cells,
            'required'   => $req,
            'compliant'  => $okN,
            'pct'        => $req ? (int) round($okN * 100 / $req) : 100,
            'byTraining' => $byTraining,
            'byDept'     => $byDept,
        ];
    }

    // ------------------------------------------------------------ Politika onayları
    public static function ackDocuments(): array
    {
        return Db::all(
            "SELECT d.id, d.code, d.title, d.version,
                    (SELECT COUNT(*) FROM document_acks a JOIN personnel pe ON pe.id = a.personnel_id AND pe.status = 'active'
                      WHERE a.document_id = d.id AND a.doc_version = d.version) AS acked
               FROM documents d WHERE d.status = 'active' AND d.requires_ack = 1 ORDER BY d.code"
        );
    }

    public static function pendingAcks(int $personnelId): array
    {
        return Db::all(
            "SELECT d.id, d.code, d.title, d.version, d.evidence_id FROM documents d
              WHERE d.status = 'active' AND d.requires_ack = 1
                AND NOT EXISTS (SELECT 1 FROM document_acks a WHERE a.document_id = d.id AND a.doc_version = d.version AND a.personnel_id = ?)
           ORDER BY d.code",
            [$personnelId]
        );
    }

    public static function ackSelf(array $doc, array $person): void
    {
        Db::exec("INSERT INTO document_acks (document_id, doc_version, personnel_id, method) VALUES (?, ?, ?, 'self')",
            [$doc['id'], $doc['version'], $person['id']]);
        Audit::log('document.ack', 'document', $doc['code'], ['version' => $doc['version'], 'personnel' => $person['sicil']]);
    }

    /** İmzalı formdan toplu onay kaydı (İK). Zaten onaylamış olanlar atlanır. */
    public static function ackRecord(array $doc, array $personnelIds, int $userId): int
    {
        $n = 0;
        Db::tx(static function () use ($doc, $personnelIds, $userId, &$n): void {
            foreach ($personnelIds as $pid) {
                // INSERT IGNORE tetikleyici hatalarını da yutabileceği için varlık önce sorgulanır.
                if (Db::value('SELECT 1 FROM document_acks WHERE document_id = ? AND doc_version = ? AND personnel_id = ?',
                        [$doc['id'], $doc['version'], $pid])) {
                    continue;
                }
                Db::exec("INSERT INTO document_acks (document_id, doc_version, personnel_id, method, recorded_by)
                          VALUES (?, ?, ?, 'recorded', ?)", [$doc['id'], $doc['version'], $pid, $userId]);
                $n++;
            }
            Audit::log('document.ack_record', 'document', $doc['code'], ['n' => $n]);
        });
        return $n;
    }

    public static function ackStatus(array $doc): array
    {
        return Db::all(
            'SELECT pe.id, pe.sicil, pe.name, pe.department, a.acked_at, a.method
               FROM personnel pe
          LEFT JOIN document_acks a ON a.personnel_id = pe.id AND a.document_id = ? AND a.doc_version = ?
              WHERE pe.status = \'active\' ORDER BY a.acked_at IS NOT NULL, pe.department, pe.name',
            [$doc['id'], $doc['version']]
        );
    }

    public static function ackCompliance(): int
    {
        $docs = self::ackDocuments();
        $people = (int) Db::value("SELECT COUNT(*) FROM personnel WHERE status = 'active'");
        if (!$docs || $people === 0) {
            return 100;
        }
        return (int) round(array_sum(array_column($docs, 'acked')) * 100 / (count($docs) * $people));
    }
}
