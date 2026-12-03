<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Bildirimler: olay anında (atama, onay bekleyen iş, kişisel veri ihlali),
 * günlük hatırlatma (gecikmiş/yaklaşan işler) ve haftalık özet.
 *
 * İstekler e-postayı doğrudan göndermez; mail_queue'ya yazar. Kuyruğu
 * bin/notify.php --flush boşaltır (systemd: beyan-mail.timer, 2 dakikada bir).
 * dedupe_key aynı hatırlatmanın aynı gün ikinci kez gitmesini engeller.
 */
final class Notify
{
    public const KINDS = [
        'immediate' => 'Olay anında (atama, onay bekleyen iş, ihlal)',
        'daily'     => 'Günlük hatırlatma (gecikmiş ve yaklaşan işler)',
        'digest'    => 'Haftalık özet (pazartesi)',
    ];

    public static function prefs(int $userId): array
    {
        return Db::one('SELECT * FROM notification_prefs WHERE user_id = ?', [$userId])
            ?? ['user_id' => $userId, 'immediate' => 1, 'daily' => 1, 'digest' => 'weekly'];
    }

    public static function savePrefs(int $userId, array $in): void
    {
        Db::exec('REPLACE INTO notification_prefs (user_id, immediate, daily, digest) VALUES (?, ?, ?, ?)',
            [$userId, ($in['immediate'] ?? '') === '1' ? 1 : 0, ($in['daily'] ?? '') === '1' ? 1 : 0, ($in['digest'] ?? '') === 'weekly' ? 'weekly' : 'off']);
        Audit::log('notify.prefs', 'user', (string) $userId);
    }

    /** Kuyruğa ekler. Tercih kapalıysa, kullanıcı pasifse ya da aynı anahtar varsa sessizce atlar. */
    public static function enqueue(array $user, string $pref, string $kind, string $subject, string $body, ?string $dedupe = null): bool
    {
        if (empty($user['email']) || (isset($user['is_active']) && (int) $user['is_active'] !== 1)) {
            return false;
        }
        $p = self::prefs((int) $user['id']);
        if (($pref === 'immediate' && !(int) $p['immediate']) || ($pref === 'daily' && !(int) $p['daily'])
            || ($pref === 'digest' && $p['digest'] !== 'weekly')) {
            return false;
        }
        $body .= "\n\n—\nBu ileti Beyan BGYS platformundan otomatik gönderildi. Bildirim tercihlerinizi "
            . self::url('/me/security') . ' sayfasından değiştirebilirsiniz.';
        return Db::exec(
            'INSERT IGNORE INTO mail_queue (to_email, to_user_id, subject, body_text, kind, dedupe_key) VALUES (?, ?, ?, ?, ?, ?)',
            [$user['email'], $user['id'], '[Beyan] ' . $subject, $body, $kind, $dedupe]
        ) > 0;
    }

    /** İstek içinden güvenli çağrı: bildirim hatası asıl işlemi bozmaz. */
    public static function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            error_log('[beyan-notify] ' . $e->getMessage());
        }
    }

    public static function url(string $path): string
    {
        $base = rtrim((string) Config::get('app_url', ''), '/');
        return $base . $path;
    }

    // ------------------------------------------------------------ Olay anında
    public static function actionAssigned(string $code): void
    {
        self::safely(static function () use ($code): void {
            $a = Actions::get($code);
            if (!$a || (int) $a['owner_user_id'] === (int) $a['created_by']) {
                return;
            }
            self::enqueue(self::user((int) $a['owner_user_id']), 'immediate', 'action.assigned',
                "Size atanan aksiyon: {$a['code']}",
                "{$a['created_name']} size bir aksiyon atadı.\n\n{$a['code']} — {$a['title']}\nTermin: " . fmt_date($a['due_date'])
                . "\n\n" . self::url("/actions/{$a['code']}"),
                "action.assigned:{$a['code']}");
        });
    }

    public static function actionAwaitingVerification(string $code): void
    {
        self::safely(static function () use ($code): void {
            $a = Actions::get($code);
            if (!$a) {
                return;
            }
            foreach (Db::all("SELECT * FROM users WHERE is_active = 1 AND role IN ('admin','approver') AND id <> ?", [(int) $a['completed_by']]) as $u) {
                self::enqueue($u, 'immediate', 'action.verify', "Etkinlik doğrulaması bekliyor: {$a['code']}",
                    "{$a['completed_name']} aksiyonu tamamladı; etkinliğinin doğrulanması gerekiyor (10.2).\n\n"
                    . "{$a['code']} — {$a['title']}\n\n" . self::url("/actions/{$a['code']}"),
                    "action.verify:{$a['code']}:{$u['id']}:" . date('Ymd'));
            }
        });
    }

    public static function soaSubmitted(int $versionNo, int $submitterId): void
    {
        self::safely(static function () use ($versionNo, $submitterId): void {
            foreach (Db::all("SELECT * FROM users WHERE is_active = 1 AND role IN ('admin','approver') AND id <> ?", [$submitterId]) as $u) {
                self::enqueue($u, 'immediate', 'soa.submitted', "SoA v$versionNo onayınızı bekliyor",
                    "Uygulanabilirlik Bildirgesi v$versionNo onaya sunuldu.\n\n" . self::url("/soa/$versionNo"),
                    "soa.submitted:$versionNo:{$u['id']}");
            }
        });
    }

    public static function riskAwaitingAcceptance(string $code): void
    {
        self::safely(static function () use ($code): void {
            $r = Risks::get($code);
            if (!$r || $r['status'] !== 'treating') {
                return;
            }
            self::enqueue(self::user((int) $r['owner_user_id']), 'immediate', 'risk.decided',
                "Risk sahibi olarak karar bekleniyor: {$r['code']}",
                "{$r['code']} — {$r['title']}\nİşleme seçeneği: " . Risks::TREATMENTS[$r['treatment']]
                . "\nBeklenen kalan risk: {$r['residual_score']} (iştah: " . Risks::appetite() . ")\n\n"
                . "İşleme tamamlandığında kalan riski kabul etmeniz gerekir (6.1.3 f).\n\n" . self::url("/risks/{$r['code']}"),
                "risk.decided:{$r['code']}:" . date('Ymd'));
        });
    }

    public static function incidentReported(string $code): void
    {
        self::safely(static function () use ($code): void {
            $i = Incidents::get($code);
            if (!$i) {
                return;
            }
            $pdb = (int) $i['personal_data_breach'] === 1;
            if (!$pdb && !in_array($i['severity'], ['high', 'critical'], true)) {
                return;
            }
            $subject = ($pdb ? 'KİŞİSEL VERİ İHLALİ' : 'Önemli olay') . ": {$i['code']} {$i['title']}";
            $body = "Önem: " . Incidents::SEVERITIES[$i['severity']] . "\nTespit: " . fmt_date($i['detected_at'], true)
                . ($pdb ? "\n\nKVKK m.12/5: Kurul'a bildirim için son an " . fmt_date($i['notify_deadline'], true) . '.' : '')
                . "\n\n" . self::url("/incidents/{$i['code']}");
            $ids = Db::all("SELECT * FROM users WHERE is_active = 1 AND (role = 'admin' OR id = ?)", [(int) ($i['handler_user_id'] ?? 0)]);
            foreach ($ids as $u) {
                self::enqueue($u, 'immediate', 'incident.reported', $subject, $body, "incident:{$i['code']}:{$u['id']}");
            }
        });
    }

    // ------------------------------------------------------------ Günlük hatırlatma
    /** Kullanıcı başına tek bir günlük ileti; hatırlatılacak bir şey yoksa ileti yok. */
    public static function daily(): int
    {
        $n = 0;
        foreach (Db::all('SELECT * FROM users WHERE is_active = 1') as $u) {
            $items = self::dueItems((int) $u['id']);
            if (!$items) {
                continue;
            }
            $body = "Merhaba {$u['name']},\n\nBugün ilgilenmeniz gereken " . count($items) . " iş var:\n\n"
                . implode("\n", array_map(static fn ($i) => "• {$i[0]}\n  " . self::url($i[1]), $items));
            $n += (int) self::enqueue($u, 'daily', 'daily', count($items) . ' iş ilginizi bekliyor', $body, "daily:{$u['id']}:" . date('Y-m-d'));
        }
        return $n;
    }

    /** @return list<array{0:string,1:string}> [açıklama, yol] */
    public static function dueItems(int $uid): array
    {
        $out = [];
        foreach (Db::all("SELECT code, title, due_date FROM actions WHERE owner_user_id = ? AND status IN ('open','in_progress')
                          AND due_date <= CURDATE() + INTERVAL 3 DAY ORDER BY due_date", [$uid]) as $a) {
            $out[] = [($a['due_date'] < date('Y-m-d') ? 'GECİKMİŞ aksiyon' : 'Termini yaklaşan aksiyon')
                . " {$a['code']} {$a['title']} (termin " . fmt_date($a['due_date']) . ')', "/actions/{$a['code']}"];
        }
        foreach (Db::all("SELECT code, title FROM risks WHERE owner_user_id = ? AND status = 'treating'
                            AND (target_date IS NULL OR target_date <= CURDATE())", [$uid]) as $r) {
            $out[] = ["Kalan risk kabulünüzü bekleyen risk {$r['code']} {$r['title']}", "/risks/{$r['code']}"];
        }
        foreach (Db::all("SELECT code, title FROM risks WHERE owner_user_id = ? AND status = 'accepted' AND next_review < CURDATE()", [$uid]) as $r) {
            $out[] = ["Gözden geçirme zamanı gelen risk {$r['code']} {$r['title']}", "/risks/{$r['code']}"];
        }
        foreach (Db::all("SELECT code, title, next_review FROM documents WHERE owner_user_id = ? AND status = 'active'
                            AND next_review <= CURDATE() + INTERVAL 14 DAY", [$uid]) as $d) {
            $out[] = ["Gözden geçirmesi gelen doküman {$d['code']} {$d['title']} (" . fmt_date($d['next_review']) . ')', "/documents/{$d['code']}"];
        }
        foreach (Db::all("SELECT code, name FROM suppliers WHERE owner_user_id = ? AND status IN ('active','suspended')
                            AND (next_review IS NULL OR next_review <= CURDATE() + INTERVAL 14 DAY)", [$uid]) as $s) {
            $out[] = ["Yeniden değerlendirmesi gelen tedarikçi {$s['code']} {$s['name']}", "/suppliers/{$s['code']}"];
        }
        foreach (Db::all("SELECT code, title, notify_deadline FROM incidents WHERE handler_user_id = ? AND personal_data_breach = 1
                            AND authority_notified_at IS NULL AND not_notifiable_reason IS NULL", [$uid]) as $i) {
            $out[] = ["KVKK bildirimi bekleyen ihlal {$i['code']} (son an " . fmt_date($i['notify_deadline'], true) . ')', "/incidents/{$i['code']}"];
        }
        $v = Soa::workingVersion();
        if ($v) {
            $days = (int) setting('evidence_warn_days', '30');
            foreach (Db::all(
                "SELECT DISTINCT ev.title, ev.valid_until, c.code FROM evidence ev
                   JOIN evidence_control ec ON ec.evidence_id = ev.id JOIN controls c ON c.id = ec.control_id
                   JOIN soa_entries e ON e.control_id = c.id AND e.soa_version_id = ? AND e.applicable = 1 AND e.owner_user_id = ?
                  WHERE ev.deleted_at IS NULL AND ev.valid_until IS NOT NULL AND ev.valid_until <= CURDATE() + INTERVAL ? DAY",
                [$v['id'], $uid, $days]
            ) as $e) {
                $out[] = ["A.{$e['code']} kanıtının süresi doluyor: {$e['title']} (" . fmt_date($e['valid_until']) . ')', "/controls/{$e['code']}"];
            }
        }
        $person = Training::personForUser($uid);
        if ($person) {
            foreach (Training::pendingAcks((int) $person['id']) as $d) {
                $out[] = ["Okuyup onaylamanız gereken politika {$d['code']} {$d['title']} (sürüm {$d['version']})", '/me'];
            }
        }
        return $out;
    }

    // ------------------------------------------------------------ Haftalık özet
    public static function weekly(bool $force = false): int
    {
        if (!$force && date('N') !== '1') {
            return 0;
        }
        $r = Readiness::compute();
        $ac = Actions::counts();
        $rs = Risks::stats();
        $is = Incidents::stats();
        $summary = "Denetime hazırlık: {$r['score']}/100 ({$r['grade']})\n"
            . 'Açık aksiyon: ' . (int) ($ac['open_n'] ?? 0) . ', gecikmiş: ' . (int) ($ac['overdue_n'] ?? 0) . "\n"
            . 'İştahı aşan risk: ' . (int) ($rs['over_n'] ?? 0) . ', kabul bekleyen: ' . (int) ($rs['treating_n'] ?? 0) . "\n"
            . 'Açık olay: ' . (int) ($is['open_n'] ?? 0) . ', KVKK bildirimi bekleyen: ' . (int) ($is['kvkk_pending_n'] ?? 0) . "\n"
            . ($r['blockers'] ? "\nBelgelendirmeyi durduracak eksikler:\n" . implode("\n", array_map(static fn ($b) => "• $b", $r['blockers'])) . "\n" : '');
        $n = 0;
        foreach (Db::all('SELECT * FROM users WHERE is_active = 1') as $u) {
            $mine = self::dueItems((int) $u['id']);
            $body = "Merhaba {$u['name']},\n\nBGYS haftalık özeti — " . setting('org_name') . "\n\n$summary"
                . ($mine ? "\nSizdeki işler:\n" . implode("\n", array_map(static fn ($i) => "• {$i[0]}", $mine)) . "\n" : '')
                . "\n" . self::url('/');
            $n += (int) self::enqueue($u, 'digest', 'weekly', 'Haftalık BGYS özeti', $body, "weekly:{$u['id']}:" . date('o-\WW'));
        }
        return $n;
    }

    // ------------------------------------------------------------ Kuyruk
    public static function flush(int $limit = 50): array
    {
        $sent = 0;
        $failed = 0;
        if (Mailer::transport() === 'off') {
            return ['sent' => 0, 'failed' => 0, 'skipped' => true];
        }
        foreach (Db::all("SELECT * FROM mail_queue WHERE status = 'queued' ORDER BY id LIMIT " . max(1, $limit)) as $m) {
            try {
                Mailer::send($m['to_email'], $m['subject'], $m['body_text']);
                Db::exec("UPDATE mail_queue SET status = 'sent', sent_at = NOW(), attempts = attempts + 1, last_error = NULL WHERE id = ?", [$m['id']]);
                $sent++;
            } catch (\Throwable $e) {
                Db::exec("UPDATE mail_queue SET attempts = attempts + 1, last_error = ?, status = IF(attempts >= 5, 'failed', 'queued') WHERE id = ?",
                    [mb_substr($e->getMessage(), 0, 500), $m['id']]);
                $failed++;
            }
        }
        return ['sent' => $sent, 'failed' => $failed, 'skipped' => false];
    }

    public static function retry(int $id): void
    {
        Db::exec("UPDATE mail_queue SET status = 'queued', attempts = 0 WHERE id = ? AND status = 'failed'", [$id]);
    }

    public static function queue(int $limit = 100): array
    {
        return Db::all('SELECT q.*, u.name AS user_name FROM mail_queue q LEFT JOIN users u ON u.id = q.to_user_id ORDER BY q.id DESC LIMIT ' . $limit);
    }

    public static function queueStats(): array
    {
        return Db::one("SELECT SUM(status = 'queued') AS queued, SUM(status = 'sent') AS sent, SUM(status = 'failed') AS failed,
                               MAX(sent_at) AS last_sent FROM mail_queue") ?? [];
    }

    private static function user(int $id): array
    {
        return Db::one('SELECT * FROM users WHERE id = ?', [$id]) ?? [];
    }
}
