<?php
declare(strict_types=1);

use Beyan\Actions;
use Beyan\Audits;
use Beyan\Auth;
use Beyan\Consistency;
use Beyan\Csv;
use Beyan\Db;
use Beyan\HttpError;
use Beyan\Readiness;
use Beyan\Soa;
use Beyan\SoaImport;
use Beyan\View;

$N = '(?<no>\d+)';

return [
    ['GET', '/reports', static function () {
        Auth::require('view');
        return View::render('reports', [
            'title'     => 'Raporlar',
            'readiness' => Readiness::compute(),
            'trend'     => Readiness::trend(),
        ]);
    }],

    ['GET', '/reports/executive', static function () {
        Auth::require('view');
        $v = Soa::workingVersion();
        $findings = $v ? Consistency::findings((int) $v['id']) : [];
        return View::render('report_executive', [
            'title'     => 'Yönetici özeti',
            'back'      => '/reports',
            'readiness' => Readiness::compute(),
            'trend'     => Readiness::trend(),
            'version'   => $v,
            'approved'  => Soa::currentApproved(),
            'counts'    => Consistency::counts($findings),
            'top'       => array_slice($findings, 0, 8),
            'actions'   => Actions::counts(),
            'ncs'       => Db::one("SELECT SUM(type='major_nc' AND status='open') AS maj, SUM(type='minor_nc' AND status='open') AS min,
                                           SUM(type IN ('observation','ofi') AND status='open') AS obs FROM audit_findings"),
            'lastAudit' => Db::one("SELECT code, title, completed_at FROM audits WHERE status = 'completed' ORDER BY completed_at DESC LIMIT 1"),
            'lastReview'=> Db::one("SELECT code, title, held_on FROM reviews WHERE status = 'closed' ORDER BY held_on DESC LIMIT 1"),
        ], 'layout_print');
    }],

    ['GET', '/reports/gap', static function () {
        Auth::require('view');
        $v = Soa::workingVersion() ?? throw new HttpError(404, 'SoA sürümü yok.');
        $rows = Db::all(
            "SELECT c.code, c.title, c.theme, e.impl_status, e.target_date, u.name AS owner_name, e.justification,
                    (SELECT GROUP_CONCAT(CONCAT(a.code, ' (', a.status, ')') SEPARATOR ', ') FROM actions a
                      WHERE a.control_id = c.id AND a.status NOT IN ('verified','cancelled')) AS open_actions
               FROM soa_entries e JOIN controls c ON c.id = e.control_id LEFT JOIN users u ON u.id = e.owner_user_id
              WHERE e.soa_version_id = ? AND e.applicable = 1 AND e.impl_status <> 'implemented'
           ORDER BY FIELD(e.impl_status, 'not_started','partial'), e.target_date IS NULL, e.target_date, c.sort_key",
            [$v['id']]
        );
        $clauses = Db::all(
            "SELECT cl.code, cl.title, s.status, u.name AS owner_name FROM clauses cl JOIN clause_status s ON s.clause_id = cl.id
          LEFT JOIN users u ON u.id = s.owner_user_id WHERE s.status <> 'implemented' ORDER BY cl.sort_key"
        );
        return View::render('report_gap', ['title' => 'Boşluk analizi', 'back' => '/reports', 'v' => $v, 'rows' => $rows, 'clauses' => $clauses], 'layout_print');
    }],

    ['GET', "/soa/$N/csv", static function (string $no) {
        Auth::require('view');
        $v = Soa::version((int) $no) ?? throw new HttpError(404);
        \Beyan\Audit::log('soa.export_csv', 'soa_version', $no);
        $users = array_column(Db::all('SELECT id, email FROM users'), 'email', 'id');
        // Sütunlar içe aktarma biçimiyle aynı: dışa aktarılan dosya düzenlenip geri yüklenebilir.
        Csv::send("beyan-soa-v$no.csv",
            ['kontrol', 'baslik', 'tema', 'karar', 'gerekce', 'durum', 'sorumlu_eposta', 'hedef_tarih', 'risk', 'yasal', 'sozlesme', 'is'],
            array_map(static fn ($e) => [
                $e['code'], $e['title'], THEMES[$e['theme']],
                $e['applicable'] === null ? '' : ((int) $e['applicable'] ? 'evet' : 'hayır'),
                $e['justification'],
                match ($e['impl_status']) { 'implemented' => 'uygulandı', 'partial' => 'kısmen', 'not_started' => 'başlanmadı', default => '' },
                $users[$e['owner_user_id']] ?? '', $e['target_date'],
                (int) $e['reason_risk'] ? 'x' : '', (int) $e['reason_legal'] ? 'x' : '', (int) $e['reason_contract'] ? 'x' : '', (int) $e['reason_business'] ? 'x' : '',
            ], Soa::entries((int) $v['id'])));
    }],

    ['GET', '/soa/import', static function () {
        Auth::require('edit');
        return View::render('soa_import', ['title' => 'SoA içe aktar', 'open' => Soa::openVersion(), 'result' => $_SESSION['import_result'] ?? null]);
    }],

    ['POST', '/soa/import', static function () {
        $u = Auth::require('edit');
        unset($_SESSION['import_result']);
        guard(static function () use ($u) {
            $v = Soa::openVersion() ?? throw new \DomainException('Önce bir taslak sürüm açın.');
            $f = $_FILES['file'] ?? null;
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
                throw new \DomainException('CSV dosyası seçin.');
            }
            if ($f['size'] > 2 * 1024 * 1024) {
                throw new \DomainException('Dosya en fazla 2 MB olabilir.');
            }
            $r = SoaImport::run($v, $f['tmp_name'], (int) $u['id'], post('apply') === '1');
            $_SESSION['import_result'] = $r;
            if ($r['applied']) {
                flash('ok', "{$r['valid']} kontrol v{$v['version_no']} taslağına aktarıldı.");
            } elseif (!$r['errors']) {
                flash('ok', "Kuru çalıştırma başarılı: {$r['valid']} satır aktarılmaya hazır. Uygulamak için “Aktar” ile tekrar yükleyin.");
            }
        }, '/soa/import');
    }],

    ['GET', '/soa/import/template.csv', static function () {
        Auth::require('view');
        Csv::send('beyan-soa-sablon.csv', SoaImport::COLUMNS, [
            ['5.1', 'evet', 'Yönetim onaylı politika seti mevcut.', 'uygulandı', '', '', '', '', 'x'],
            ['8.30', 'hayır', 'Dış kaynaklı yazılım geliştirme yapılmıyor.', '', '', '', '', '', ''],
        ]);
    }],
];
