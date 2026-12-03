<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Denetime hazırlık skoru (0–100). Ağırlıklı beş bileşen, açık büyük
 * uygunsuzluk ve kritik tutarsızlık için ceza, ve sertifikasyon denetimini
 * doğrudan durduracak "engelleyiciler" listesi.
 *
 * Skor bir yönetim göstergesidir, belgelendirme kararı değildir.
 */
final class Readiness
{
    public const WEIGHTS = [
        'annex' => 30, 'clauses' => 20, 'risks' => 15, 'tests' => 10, 'actions' => 10,
        'documents' => 5, 'people' => 5, 'suppliers' => 5,
    ];

    public static function compute(): array
    {
        $parts = [];
        $v = Soa::workingVersion();

        // Ek A: uygulanabilir kontrollerde uygulandı = 1, kısmen = 0,5
        $a = $v ? Db::one(
            "SELECT SUM(applicable = 1) AS n, SUM(applicable = 1 AND impl_status = 'implemented') AS ok,
                    SUM(applicable = 1 AND impl_status = 'partial') AS part
               FROM soa_entries WHERE soa_version_id = ?", [$v['id']]) : null;
        $parts['annex'] = self::part('Ek A kontrolleri', (int) ($a['ok'] ?? 0) + 0.5 * (int) ($a['part'] ?? 0), (int) ($a['n'] ?? 0),
            ((int) ($a['ok'] ?? 0)) . ' uygulandı, ' . ((int) ($a['part'] ?? 0)) . ' kısmen / ' . ((int) ($a['n'] ?? 0)) . ' uygulanabilir');

        $c = Db::one("SELECT COUNT(*) AS n, SUM(status = 'implemented') AS ok, SUM(status = 'partial') AS part FROM clause_status");
        $parts['clauses'] = self::part('4–10. maddeler', (int) $c['ok'] + 0.5 * (int) $c['part'], (int) $c['n'],
            "{$c['ok']} karşılandı, {$c['part']} kısmen / {$c['n']}");

        // Testler: planı olan kontrollerde zamanında ve etkin = 1, kısmen etkin = 0,5
        $sched = ControlTests::schedule();
        $tScore = 0.0;
        $late = 0;
        foreach ($sched as $s) {
            $onTime = $s['last_tested'] !== null && $s['next_due'] >= date('Y-m-d');
            if (!$onTime) {
                $late++;
                continue;
            }
            $tScore += match ($s['last_result']) { 'effective' => 1.0, 'partially' => 0.5, default => 0.0 };
        }
        $parts['tests'] = self::part('Kontrol testleri', $tScore, count($sched),
            count($sched) ? count($sched) . " test planı, $late gecikmiş ya da hiç test edilmemiş" : 'test planı yok');

        $ac = Actions::counts();
        $open = (int) ($ac['open_n'] ?? 0);
        $overdue = (int) ($ac['overdue_n'] ?? 0);
        $parts['actions'] = $open === 0
            ? ['label' => 'Aksiyon takibi', 'pct' => 100, 'detail' => 'açık aksiyon yok']
            : self::part('Aksiyon takibi', $open - $overdue, $open, "$open açık aksiyonun $overdue tanesi gecikmiş");

        $d = Db::one(
            "SELECT SUM(status IN ('active','draft')) AS n,
                    SUM(status = 'active' AND next_review >= CURDATE()) AS ok FROM documents"
        );
        $parts['documents'] = self::part('Dokümanlar', (int) ($d['ok'] ?? 0), (int) ($d['n'] ?? 0),
            ((int) ($d['ok'] ?? 0)) . ' güncel / ' . ((int) ($d['n'] ?? 0)) . ' doküman');

        // Risk işleme (6.1.2/6.1.3, 8.2/8.3): kabul edilmiş ve gözden geçirmesi güncel = 1,
        // planı zamanında işleniyor = 0,75, planı gecikmiş = 0,25, karar bekliyor = 0.
        $rk = Db::one(
            "SELECT COUNT(*) AS n,
                    SUM(status = 'accepted' AND (next_review IS NULL OR next_review >= CURDATE())) AS ok,
                    SUM(status = 'accepted' AND next_review < CURDATE()) AS review_late,
                    SUM(status = 'treating' AND (target_date IS NULL OR target_date >= CURDATE())) AS on_track,
                    SUM(status = 'treating' AND target_date < CURDATE()) AS late,
                    SUM(status = 'open') AS undecided
               FROM risks WHERE status <> 'closed'"
        );
        $rn = (int) $rk['n'];
        $parts['risks'] = $rn === 0
            ? ['label' => 'Risk işleme', 'pct' => 0, 'detail' => 'risk değerlendirmesi yok']
            : self::part('Risk işleme', (int) $rk['ok'] + 0.5 * (int) $rk['review_late'] + 0.75 * (int) $rk['on_track'] + 0.25 * (int) $rk['late'], $rn,
                "$rn risk: {$rk['ok']} kabul edildi, {$rk['on_track']} planında, {$rk['late']} gecikmiş, {$rk['undecided']} karar bekliyor");

        // İnsan kaynağı güvenliği (7.2, 7.3, 6.3): eğitim matrisi ve politika onaylarının ortalaması.
        $tm = Training::matrix();
        $ack = Training::ackCompliance();
        $parts['people'] = $tm['required'] === 0 && !Training::ackDocuments()
            ? ['label' => 'Eğitim ve farkındalık', 'pct' => 0, 'detail' => 'zorunlu eğitim ya da onay gerektiren belge tanımlı değil']
            : ['label' => 'Eğitim ve farkındalık', 'pct' => (int) round(($tm['pct'] + $ack) / 2),
               'detail' => "eğitim uyumu %{$tm['pct']}, politika onayı %$ack"];

        // Tedarikçiler (5.19–5.22): etkin tedarikçide güncel değerlendirme ve eksiksiz sözleşme maddeleri.
        $sup = Suppliers::list(['status' => 'active']);
        $sScore = 0.0;
        $sIssues = 0;
        foreach ($sup as $s) {
            $okReview = !$s['review_due'] && in_array($s['last_result'], ['approved', 'conditional'], true);
            $okClauses = !Suppliers::missingClauses($s);
            $sScore += ($okReview ? 0.5 : 0) + ($okClauses ? 0.5 : 0);
            $sIssues += (int) (!$okReview || !$okClauses);
        }
        $parts['suppliers'] = !$sup
            ? ['label' => 'Tedarikçiler', 'pct' => 100, 'detail' => 'etkin tedarikçi yok']
            : self::part('Tedarikçiler', $sScore, count($sup), count($sup) . " etkin tedarikçi, $sIssues tanesinde eksik");

        $weighted = 0.0;
        foreach (self::WEIGHTS as $k => $w) {
            $weighted += $w * $parts[$k]['pct'] / 100;
        }

        // Cezalar
        $penalties = [];
        $majors = (int) Db::value("SELECT COUNT(*) FROM audit_findings WHERE type = 'major_nc' AND status = 'open'");
        if ($majors) {
            $penalties[] = ['label' => "$majors açık büyük uygunsuzluk", 'points' => min(30, 10 * $majors)];
        }
        $critical = $v ? count(array_filter(Consistency::findings((int) $v['id']), static fn ($f) => $f['level'] === 'critical')) : 0;
        if ($critical) {
            $penalties[] = ['label' => "$critical kritik tutarsızlık", 'points' => min(20, 5 * $critical)];
        }
        $score = (int) round(max(0, min(100, $weighted - array_sum(array_column($penalties, 'points')))));

        return [
            'score'      => $score,
            'grade'      => match (true) { $score >= 85 => 'Hazır', $score >= 65 => 'Büyük ölçüde hazır', $score >= 40 => 'Eksikler var', default => 'Hazır değil' },
            'parts'      => $parts,
            'penalties'  => $penalties,
            'blockers'   => self::blockers($majors),
        ];
    }

    /** Sertifikasyon denetiminin 1. aşamasında doğrudan sorun çıkaracak eksikler. */
    public static function blockers(int $openMajors): array
    {
        $b = [];
        if (!Soa::currentApproved()) {
            $b[] = 'Onaylı bir Uygulanabilirlik Bildirgesi yok (6.1.3 d).';
        }
        if (!Db::value("SELECT 1 FROM audits WHERE status = 'completed' AND completed_at >= NOW() - INTERVAL 12 MONTH")) {
            $b[] = 'Son 12 ayda tamamlanmış bir iç denetim yok (9.2).';
        }
        if (!Db::value("SELECT 1 FROM reviews WHERE status = 'closed' AND held_on >= CURDATE() - INTERVAL 12 MONTH")) {
            $b[] = 'Son 12 ayda kapatılmış bir yönetim gözden geçirmesi yok (9.3).';
        }
        if ($openMajors) {
            $b[] = "$openMajors büyük uygunsuzluk açık (10.2).";
        }
        foreach (Db::all(
            "SELECT cl.code, cl.title FROM clauses cl JOIN clause_status s ON s.clause_id = cl.id
              WHERE s.status = 'not_started' ORDER BY cl.sort_key"
        ) as $cl) {
            $b[] = "Madde {$cl['code']} {$cl['title']} karşılanmamış.";
        }
        if (!Db::value("SELECT 1 FROM documents WHERE doc_type = 'policy' AND status = 'active'")) {
            $b[] = 'Yürürlükte bir bilgi güvenliği politikası yok (5.2).';
        }
        if (!Db::value("SELECT 1 FROM risks WHERE status <> 'closed'")) {
            $b[] = 'Bilgi güvenliği risk değerlendirmesi yapılmamış (6.1.2, 8.2).';
        }
        $ap = Risks::appetite();
        $undecided = (int) Db::value("SELECT COUNT(*) FROM risks WHERE status = 'open' AND inherent_score > ?", [$ap]);
        if ($undecided) {
            $b[] = "Risk iştahını aşan $undecided risk için işleme kararı verilmemiş (6.1.3).";
        }
        $unowned = (int) Db::value("SELECT COUNT(*) FROM risks WHERE status = 'treating' AND residual_score > ? AND target_date < CURDATE()", [$ap]);
        if ($unowned) {
            $b[] = "İştahı aşan $unowned riskin işleme planı gecikmiş ve kalan risk kabul edilmemiş (6.1.3 f).";
        }
        $kvkk = (int) Db::value("SELECT COUNT(*) FROM incidents WHERE personal_data_breach = 1 AND authority_notified_at IS NULL
                                   AND not_notifiable_reason IS NULL AND notify_deadline < NOW()");
        if ($kvkk) {
            $b[] = "$kvkk kişisel veri ihlalinde 72 saatlik KVKK Kurul bildirim süresi aşıldı (KVKK m.12/5).";
        }
        return $b;
    }

    /** Onaylı sürümler boyunca Ek A uygulanma oranı. */
    public static function trend(): array
    {
        return Db::all(
            "SELECT v.version_no, v.status, v.approved_at,
                    SUM(e.applicable = 1) AS applicable,
                    SUM(e.applicable = 1 AND e.impl_status = 'implemented') AS implemented,
                    SUM(e.applicable = 1 AND e.impl_status = 'partial') AS partial
               FROM soa_versions v JOIN soa_entries e ON e.soa_version_id = v.id
              WHERE v.status IN ('approved','superseded')
           GROUP BY v.id ORDER BY v.version_no"
        );
    }

    private static function part(string $label, float $num, int $den, string $detail): array
    {
        return ['label' => $label, 'pct' => $den > 0 ? (int) round($num * 100 / $den) : 0, 'detail' => $detail];
    }
}
