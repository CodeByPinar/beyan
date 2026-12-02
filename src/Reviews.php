<?php
declare(strict_types=1);

namespace Beyan;

/** Yönetimin gözden geçirmesi (ISO 27001 9.3). */
final class Reviews
{
    /** 9.3.2'nin zorunlu girdileri, standardın sırasıyla (a–g). */
    public const INPUTS = [
        'in_prev_actions'    => ['a', 'Önceki gözden geçirmelerden kalan aksiyonların durumu'],
        'in_context_changes' => ['b', 'BGYS ile ilgili iç ve dış konulardaki değişiklikler'],
        'in_party_needs'     => ['c', 'İlgili tarafların ihtiyaç ve beklentilerindeki değişiklikler'],
        'in_performance'     => ['d', 'Bilgi güvenliği performansı: uygunsuzluklar, izleme sonuçları, denetim sonuçları, hedefler'],
        'in_party_feedback'  => ['e', 'İlgili taraflardan geri bildirimler'],
        'in_risk_treatment'  => ['f', 'Risk değerlendirme sonuçları ve risk işleme planının durumu'],
        'in_improvement'     => ['g', 'Sürekli iyileştirme fırsatları'],
    ];

    public static function list(): array
    {
        return Db::all(
            'SELECT r.*, u.name AS chair_name, (SELECT COUNT(*) FROM actions a WHERE a.review_id = r.id) AS actions_n
               FROM reviews r JOIN users u ON u.id = r.chair_user_id ORDER BY r.held_on DESC'
        );
    }

    public static function get(string $code): ?array
    {
        return Db::one('SELECT r.*, u.name AS chair_name FROM reviews r JOIN users u ON u.id = r.chair_user_id WHERE r.code = ?', [$code]);
    }

    public static function create(array $in, int $userId): string
    {
        $title = trim((string) ($in['title'] ?? ''));
        $date = (string) ($in['held_on'] ?? '');
        $chair = (int) ($in['chair_user_id'] ?? 0);
        $attendees = trim((string) ($in['attendees'] ?? ''));
        if ($title === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $chair <= 0 || $attendees === '') {
            throw new \DomainException('Başlık, tarih, başkan ve katılımcılar zorunlu.');
        }
        return Db::tx(static function () use ($title, $date, $chair, $attendees, $userId): string {
            $code = Seq::next('YGG', 2, (int) substr($date, 0, 4));
            Db::insert(
                'INSERT INTO reviews (code, title, held_on, chair_user_id, attendees, in_prev_actions, in_performance, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$code, mb_substr($title, 0, 200), $date, $chair, $attendees, self::prevActionsDigest(), self::performanceDigest(), $userId]
            );
            Audit::log('review.create', 'review', $code);
            return $code;
        });
    }

    public static function save(array $r, array $in): void
    {
        $sets = [];
        $p = [];
        foreach (array_merge(array_keys(self::INPUTS), ['decisions', 'attendees']) as $k) {
            $sets[] = "$k = ?";
            $v = trim((string) ($in[$k] ?? ''));
            $p[] = $v === '' ? null : $v;
        }
        $p[] = $r['id'];
        Db::exec('UPDATE reviews SET ' . implode(', ', $sets) . ' WHERE id = ?', $p);
        Audit::log('review.update', 'review', $r['code']);
    }

    public static function close(array $r): void
    {
        $missing = [];
        foreach (self::INPUTS as $k => [$letter]) {
            if (trim((string) $r[$k]) === '') {
                $missing[] = $letter;
            }
        }
        if (trim((string) $r['decisions']) === '') {
            $missing[] = 'kararlar';
        }
        if ($missing) {
            throw new \DomainException('Kapatmadan önce şu girdiler doldurulmalı: ' . implode(', ', $missing) . '.');
        }
        Db::exec("UPDATE reviews SET status = 'closed', closed_at = NOW() WHERE id = ?", [$r['id']]);
        Audit::log('review.close', 'review', $r['code']);
    }

    /** a) girdisi için öneri: önceki gözden geçirmelerden açık kalan aksiyonlar. */
    public static function prevActionsDigest(): string
    {
        $rows = Db::all(
            "SELECT a.code, a.title, a.status, r.code AS review_code FROM actions a JOIN reviews r ON r.id = a.review_id
              WHERE a.status NOT IN ('verified','cancelled') ORDER BY a.due_date"
        );
        if (!$rows) {
            return 'Önceki gözden geçirmelerden açık aksiyon yok.';
        }
        return implode("\n", array_map(static fn ($a) => "- {$a['code']} ({$a['review_code']}): {$a['title']} — " . Actions::STATUSES[$a['status']], $rows));
    }

    /** d) girdisi için öneri: sistemden derlenen performans özeti. Kullanıcı düzenler. */
    public static function performanceDigest(): string
    {
        $r = Readiness::compute();
        $f = Db::one("SELECT SUM(type = 'major_nc' AND status = 'open') AS maj, SUM(type = 'minor_nc' AND status = 'open') AS min FROM audit_findings");
        $a = Actions::counts();
        return implode("\n", [
            "- Denetime hazırlık skoru: {$r['score']}/100",
            "- Ek A uygulanma oranı: {$r['parts']['annex']['pct']}%  ·  4–10. maddeler: {$r['parts']['clauses']['pct']}%",
            '- Açık uygunsuzluk: ' . (int) ($f['maj'] ?? 0) . ' büyük, ' . (int) ($f['min'] ?? 0) . ' küçük',
            '- Açık aksiyon: ' . (int) ($a['open_n'] ?? 0) . ' (gecikmiş ' . (int) ($a['overdue_n'] ?? 0) . ')',
            "- Kontrol testleri: {$r['parts']['tests']['detail']}",
        ]);
    }
}
