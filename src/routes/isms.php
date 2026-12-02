<?php
declare(strict_types=1);

// BGYS maddeleri, kontrol testleri, dokümanlar, yönetimin gözden geçirmesi.

use Beyan\Actions;
use Beyan\Audits;
use Beyan\Auth;
use Beyan\Clauses;
use Beyan\ControlTests;
use Beyan\Db;
use Beyan\Documents;
use Beyan\Evidence;
use Beyan\HttpError;
use Beyan\Reviews;
use Beyan\View;

$CL = '(?<code>(?:4|5|6|7|8|9|10)\.\d(?:\.\d)?)';
$C = '(?<code>[5-8]\.\d{1,2})';
$DOC = '(?<code>[A-Z]{2,5}-\d{2,4})';
$R = '(?<code>YGG-\d{4}-\d{2,})';
$loadClause = static fn (string $c): array => Clauses::get($c) ?? throw new HttpError(404, "Madde bulunamadı: $c");
$loadControl = static fn (string $c): array => Db::one('SELECT * FROM controls WHERE code = ?', [$c]) ?? throw new HttpError(404);
$loadDoc = static fn (string $c): array => Documents::get($c) ?? throw new HttpError(404, "Doküman bulunamadı: $c");
$loadReview = static fn (string $c): array => Reviews::get($c) ?? throw new HttpError(404, "Gözden geçirme bulunamadı: $c");

return [
    // ------------------------------------------------------------ Maddeler
    ['GET', '/clauses', static function () {
        Auth::require('view');
        return View::render('clauses', ['title' => 'BGYS maddeleri (4–10)', 'rows' => Clauses::all()]);
    }],

    ['GET', "/clauses/$CL", static function (string $code) use ($loadClause) {
        Auth::require('view');
        $cl = $loadClause($code);
        return View::render('clause', [
            'title'     => "Madde {$cl['code']} {$cl['title']}",
            'cl'        => $cl,
            'evidence'  => Clauses::evidence((int) $cl['id']),
            'documents' => Documents::forClause((int) $cl['id']),
            'findings'  => Db::all("SELECT f.*, a.code AS audit_code FROM audit_findings f JOIN audits a ON a.id = f.audit_id
                                     WHERE f.clause_id = ? ORDER BY f.id DESC", [$cl['id']]),
            'actions'   => Db::all("SELECT * FROM actions WHERE clause_id = ? ORDER BY FIELD(status,'open','in_progress','done','verified','cancelled'), due_date", [$cl['id']]),
            'library'   => Evidence::all(),
        ]);
    }],

    ['POST', "/clauses/$CL", static function (string $code) use ($loadClause) {
        $u = Auth::require('edit');
        $cl = $loadClause($code);
        guard(static function () use ($cl, $u) {
            Clauses::save($cl, $_POST, (int) $u['id']);
            flash('ok', "Madde {$cl['code']} kaydedildi.");
        }, "/clauses/$code");
    }],

    ['POST', "/clauses/$CL/evidence", static function (string $code) use ($loadClause) {
        Auth::require('edit');
        $cl = $loadClause($code);
        if ($id = id_or_null(post('evidence_id'))) {
            Db::exec('INSERT IGNORE INTO evidence_clause (evidence_id, clause_id) VALUES (?, ?)', [$id, $cl['id']]);
            Beyan\Audit::log('evidence.link', 'evidence', (string) $id, ['clause' => $cl['code']]);
            flash('ok', 'Kanıt bağlandı.');
        }
        redirect("/clauses/$code");
    }],

    // ------------------------------------------------------------ Kontrol testleri
    ['GET', '/tests', static function () {
        Auth::require('view');
        return View::render('tests', [
            'title'    => 'Kontrol etkinlik testleri',
            'schedule' => ControlTests::schedule(),
            'recent'   => ControlTests::recent(25),
        ]);
    }],

    ['GET', "/controls/$C/tests", static function (string $code) use ($loadControl) {
        Auth::require('view');
        $c = $loadControl($code);
        return View::render('control_tests', [
            'title'    => "A.{$c['code']} etkinlik testleri",
            'c'        => $c,
            'plan'     => ControlTests::plan((int) $c['id']),
            'history'  => ControlTests::history((int) $c['id']),
            'evidence' => Evidence::forControl((int) $c['id']),
        ]);
    }],

    ['POST', "/controls/$C/test-plan", static function (string $code) use ($loadControl) {
        $u = Auth::require('edit');
        $c = $loadControl($code);
        guard(static function () use ($c, $u) {
            ControlTests::savePlan($c, $_POST, (int) $u['id']);
            flash('ok', 'Test planı kaydedildi.');
        }, "/controls/$code/tests");
    }],

    ['POST', "/controls/$C/tests", static function (string $code) use ($loadControl) {
        $u = Auth::require('view');
        $c = $loadControl($code);
        $plan = ControlTests::plan((int) $c['id']);
        if (!Auth::can('edit') && (int) ($plan['tester_user_id'] ?? 0) !== (int) $u['id']) {
            throw new HttpError(403, 'Test kaydını yalnızca atanmış test eden ya da düzenleyici girebilir.');
        }
        guard(static function () use ($c, $u) {
            $r = ControlTests::record($c, $_POST, (int) $u['id']);
            flash('ok', 'Test kaydedildi.' . ($r['action'] ? " Sonuç etkin olmadığı için {$r['action']} aksiyonu açıldı." : ''));
        }, "/controls/$code/tests");
    }],

    // ------------------------------------------------------------ Dokümanlar
    ['GET', '/documents', static function () {
        Auth::require('view');
        $f = ['type' => query('type'), 'status' => query('status'), 'due' => query('due')];
        return View::render('documents', ['title' => 'Doküman kaydı', 'rows' => Documents::list($f), 'f' => $f]);
    }],

    ['GET', '/documents/new', static function () {
        Auth::require('edit');
        return View::render('document_form', ['title' => 'Yeni doküman', 'd' => null, 'linked' => ['controls' => [], 'clauses' => []], 'library' => Evidence::all()]);
    }],

    ['POST', '/documents', static function () {
        $u = Auth::require('edit');
        guard(static function () use ($u) {
            $code = Documents::save(null, $_POST, (int) $u['id']);
            flash('ok', "$code kaydedildi. Yürürlüğe girmesi için onaylanmalı.");
            return "/documents/$code";
        }, '/documents/new');
    }],

    ['GET', "/documents/$DOC", static function (string $code) use ($loadDoc) {
        Auth::require('view');
        $d = $loadDoc($code);
        $ids = Documents::linkedIds((int) $d['id']);
        return View::render('document', [
            'title'    => "{$d['code']} {$d['title']}",
            'd'        => $d,
            'controls' => $ids['controls'] ? Db::all('SELECT code, title FROM controls WHERE id IN (' . implode(',', $ids['controls']) . ') ORDER BY sort_key') : [],
            'clauses'  => $ids['clauses'] ? Db::all('SELECT code, title FROM clauses WHERE id IN (' . implode(',', $ids['clauses']) . ') ORDER BY sort_key') : [],
            'history'  => Db::all("SELECT a.*, u.name AS user_name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id
                                    WHERE a.entity = 'document' AND a.entity_id = ? ORDER BY a.id DESC LIMIT 30", [$d['code']]),
        ]);
    }],

    ['GET', "/documents/$DOC/edit", static function (string $code) use ($loadDoc) {
        Auth::require('edit');
        $d = $loadDoc($code);
        return View::render('document_form', ['title' => "{$d['code']} düzenle", 'd' => $d, 'linked' => Documents::linkedIds((int) $d['id']), 'library' => Evidence::all()]);
    }],

    ['POST', "/documents/$DOC", static function (string $code) use ($loadDoc) {
        $u = Auth::require('edit');
        $d = $loadDoc($code);
        guard(static function () use ($d, $u) {
            Documents::save($d, $_POST, (int) $u['id']);
            flash('ok', 'Doküman güncellendi.');
        }, "/documents/$code");
    }],

    ['POST', "/documents/$DOC/(?<op>approve|reviewed|retire)", static function (string $code, string $op) use ($loadDoc) {
        $u = Auth::require($op === 'approve' ? 'approve' : 'edit');
        $d = $loadDoc($code);
        guard(static function () use ($d, $op, $u) {
            match ($op) {
                'approve'  => Documents::approve($d, (int) $u['id']),
                'reviewed' => Documents::markReviewed($d),
                'retire'   => Documents::retire($d),
            };
            flash('ok', ['approve' => 'Doküman onaylandı ve yürürlüğe girdi.', 'reviewed' => 'Gözden geçirildi; sonraki tarih güncellendi.', 'retire' => 'Doküman yürürlükten kaldırıldı.'][$op]);
        }, "/documents/$code");
    }],

    // ------------------------------------------------------------ Yönetimin gözden geçirmesi
    ['GET', '/reviews', static function () {
        Auth::require('view');
        return View::render('reviews', ['title' => 'Yönetimin gözden geçirmesi', 'rows' => Reviews::list()]);
    }],

    ['POST', '/reviews', static function () {
        $u = Auth::require('edit');
        guard(static function () use ($u) {
            $code = Reviews::create($_POST, (int) $u['id']);
            flash('ok', "$code açıldı. a) ve d) girdileri sistemden önceden dolduruldu; gözden geçirin.");
            return "/reviews/$code";
        }, '/reviews');
    }],

    ['GET', "/reviews/$R", static function (string $code) use ($loadReview) {
        Auth::require('view');
        $r = $loadReview($code);
        return View::render('review', [
            'title'   => "{$r['code']} {$r['title']}",
            'r'       => $r,
            'actions' => Actions::list(['review_id' => $r['id']]),
        ]);
    }],

    ['GET', "/reviews/$R/minutes", static function (string $code) use ($loadReview) {
        Auth::require('view');
        $r = $loadReview($code);
        return View::render('review_minutes', ['title' => "Toplantı tutanağı {$r['code']}", 'r' => $r, 'back' => "/reviews/{$r['code']}",
            'actions' => Actions::list(['review_id' => $r['id']])], 'layout_print');
    }],

    ['POST', "/reviews/$R", static function (string $code) use ($loadReview) {
        Auth::require('edit');
        $r = $loadReview($code);
        guard(static function () use ($r) {
            Reviews::save($r, $_POST);
            flash('ok', 'Kaydedildi.');
        }, "/reviews/$code");
    }],

    ['POST', "/reviews/$R/close", static function (string $code) use ($loadReview) {
        Auth::require('edit');
        $r = $loadReview($code);
        guard(static function () use ($r) {
            Reviews::close($r);
            flash('ok', 'Gözden geçirme kapatıldı; artık değiştirilemez.');
        }, "/reviews/$code");
    }],
];
