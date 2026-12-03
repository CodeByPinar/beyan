<?php
declare(strict_types=1);

use Beyan\Auth;
use Beyan\Csv;
use Beyan\Db;
use Beyan\Documents;
use Beyan\HttpError;
use Beyan\Training;
use Beyan\View;

$E = '(?<code>EGT-\d{4}-\d{4,})';
$DOC = '(?<code>[A-Z]{2,5}-\d{2,4})';
$tr = static fn (string $code): array => Training::training($code) ?? throw new HttpError(404, "Eğitim bulunamadı: $code");
$person = static fn (string $id): array => Db::one('SELECT * FROM personnel WHERE id = ?', [(int) $id]) ?? throw new HttpError(404, 'Personel bulunamadı.');
$ackDoc = static function (string $code): array {
    $d = Documents::get($code);
    if ($d === null || $d['status'] !== 'active' || !(int) $d['requires_ack']) {
        throw new HttpError(404, 'Onay gerektiren etkin bir belge değil.');
    }
    return $d;
};
$evidenceOptions = static fn (): array => Db::all('SELECT id, title FROM evidence WHERE deleted_at IS NULL ORDER BY uploaded_at DESC LIMIT 200');

return [
    // ------------------------------------------------------------------ Matris
    ['GET', '/training', static function () {
        Auth::require('view');
        $dept = query('dept') ?: null;
        return View::render('training', [
            'title'  => 'Eğitim ve farkındalık',
            'm'      => Training::matrix($dept),
            'dept'   => $dept,
            'depts'  => Training::departments(),
            'target' => (int) setting('training_target', '90'),
            'acks'   => Training::ackDocuments(),
            'ackPct' => Training::ackCompliance(),
            'people' => (int) Db::value("SELECT COUNT(*) FROM personnel WHERE status = 'active'"),
        ]);
    }],

    ['GET', '/training/matrix.csv', static function () {
        Auth::require('view');
        $m = Training::matrix(query('dept') ?: null);
        $rows = [];
        foreach ($m['people'] as $pe) {
            $r = [$pe['sicil'], $pe['name'], $pe['department']];
            foreach ($m['trainings'] as $t) {
                $c = $m['cells'][$pe['id']][$t['id']] ?? null;
                $r[] = $c === null ? '—' : Training::CELL[$c['state']][0] . ($c['date'] ? ' ' . $c['date'] : '') . ($c['expires'] ? ' → ' . $c['expires'] : '');
            }
            $rows[] = $r;
        }
        Csv::send('beyan-egitim-matrisi-' . date('Ymd') . '.csv',
            array_merge(['Sicil', 'Ad', 'Departman'], array_map(static fn ($t) => $t['code'] . ' ' . $t['title'], $m['trainings'])), $rows);
    }],

    // ------------------------------------------------------------------ Eğitimler
    ['GET', '/trainings', static function () {
        Auth::require('view');
        $m = Training::matrix();
        return View::render('trainings', ['title' => 'Eğitimler', 'rows' => Training::trainings(false), 'by' => $m['byTraining']]);
    }],

    ['GET', '/trainings/new', static function () {
        Auth::require('edit');
        return View::render('training_form', ['title' => 'Yeni eğitim', 't' => null, 'depts' => Training::departments()]);
    }],

    ['POST', '/trainings', static function () {
        $u = Auth::require('edit');
        guard(static function () use ($u) {
            $code = Training::saveTraining(null, $_POST, (int) $u['id']);
            flash('ok', "$code oluşturuldu.");
            return "/trainings/$code";
        }, '/trainings/new');
    }],

    ['GET', "/trainings/$E", static function (string $code) use ($tr, $evidenceOptions) {
        Auth::require('view');
        $t = $tr($code);
        $m = Training::matrix();
        $status = [];
        foreach ($m['people'] as $pe) {
            if (isset($m['cells'][$pe['id']][$t['id']])) {
                $status[] = $pe + ['cell' => $m['cells'][$pe['id']][$t['id']]];
            }
        }
        return View::render('training_detail', [
            'title'    => $t['code'] . ' ' . $t['title'],
            't'        => $t,
            'records'  => Training::records(['training_id' => $t['id']]),
            'status'   => $status,
            'people'   => Training::people(),
            'evidence' => $evidenceOptions(),
            'pre'      => array_map('intval', (array) ($_GET['p'] ?? [])),
        ]);
    }],

    ['GET', "/trainings/$E/edit", static function (string $code) use ($tr) {
        Auth::require('edit');
        $t = $tr($code);
        return View::render('training_form', ['title' => $t['code'] . ' düzenle', 't' => $t, 'depts' => Training::departments()]);
    }],

    ['POST', "/trainings/$E", static function (string $code) use ($tr) {
        $u = Auth::require('edit');
        $t = $tr($code);
        guard(static function () use ($t, $u) {
            Training::saveTraining($t, $_POST, (int) $u['id']);
            flash('ok', 'Eğitim güncellendi.');
        }, "/trainings/$code");
    }],

    ['POST', "/trainings/$E/retire", static function (string $code) use ($tr) {
        Auth::require('edit');
        $t = $tr($code);
        guard(static function () use ($t) {
            Training::retire($t);
            flash('ok', 'Eğitim kullanımdan kaldırıldı; geçmiş kayıtlar korunur.');
        }, "/trainings/$code");
    }],

    ['POST', "/trainings/$E/record", static function (string $code) use ($tr) {
        $u = Auth::require('edit');
        $t = $tr($code);
        guard(static function () use ($t, $u) {
            $n = Training::record($t, id_list($_POST['personnel_ids'] ?? []), post('completed_on'), post('method'),
                (array) ($_POST['score'] ?? []), id_or_null(post('evidence_id')), (int) $u['id']);
            flash('ok', "$n kişi için tamamlama kaydedildi.");
        }, "/trainings/$code");
    }],

    // ------------------------------------------------------------------ Personel
    ['GET', '/people', static function () {
        Auth::require('view');
        $f = ['status' => query('status', 'active'), 'dept' => query('dept'), 'q' => query('q')];
        return View::render('people', ['title' => 'Personel', 'rows' => Training::people($f), 'f' => $f, 'depts' => Training::departments()]);
    }],

    ['GET', '/people/new', static function () {
        Auth::require('edit');
        return View::render('person_form', ['title' => 'Yeni personel', 'p' => null, 'depts' => Training::departments()]);
    }],

    ['POST', '/people', static function () {
        Auth::require('edit');
        guard(static function () {
            $sicil = Training::savePerson(null, $_POST);
            flash('ok', "$sicil eklendi.");
            return '/people';
        }, '/people/new');
    }],

    ['GET', '/people/import', static function () {
        Auth::require('edit');
        return View::render('people_import', ['title' => 'Personel içe aktar', 'result' => null]);
    }],

    ['POST', '/people/import', static function () {
        Auth::require('edit');
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2 * 1024 * 1024) {
            flash('error', 'En fazla 2 MB bir CSV dosyası seçin.');
            redirect('/people/import');
        }
        try {
            $result = Training::importPeople($f['tmp_name'], post('apply') !== '1');
        } catch (\DomainException $e) {
            flash('error', $e->getMessage());
            redirect('/people/import');
        }
        if ($result['applied']) {
            flash('ok', "{$result['created']} kişi eklendi, {$result['updated']} kişi güncellendi.");
            redirect('/people');
        }
        return View::render('people_import', ['title' => 'Personel içe aktar', 'result' => $result]);
    }],

    ['GET', '/people/(?<id>\d+)', static function (string $id) use ($person) {
        Auth::require('view');
        $p = $person($id);
        return View::render('person', [
            'title'   => $p['name'],
            'p'       => $p,
            'records' => Training::records(['personnel_id' => $p['id']]),
            'pending' => $p['status'] === 'active' ? Training::pendingAcks((int) $p['id']) : [],
            'cells'   => (Training::matrix()['cells'][$p['id']] ?? []),
            'trains'  => Training::trainings(),
            'acks'    => Db::all('SELECT d.code, d.title, a.doc_version, a.acked_at, a.method FROM document_acks a JOIN documents d ON d.id = a.document_id
                                   WHERE a.personnel_id = ? ORDER BY a.acked_at DESC', [$p['id']]),
        ]);
    }],

    ['GET', '/people/(?<id>\d+)/edit', static function (string $id) use ($person) {
        Auth::require('edit');
        return View::render('person_form', ['title' => 'Personeli düzenle', 'p' => $person($id), 'depts' => Training::departments()]);
    }],

    ['POST', '/people/(?<id>\d+)', static function (string $id) use ($person) {
        Auth::require('edit');
        $p = $person($id);
        guard(static function () use ($p) {
            Training::savePerson($p, $_POST);
            flash('ok', 'Personel güncellendi.');
        }, "/people/$id");
    }],

    ['POST', '/people/(?<id>\d+)/leave', static function (string $id) use ($person) {
        Auth::require('edit');
        $p = $person($id);
        guard(static function () use ($p) {
            Training::leave($p, post('end_date'));
            flash('ok', 'Ayrılış kaydedildi. Kullanıcı hesabı varsa Yönetim > Kullanıcılar sayfasından kapatın (5.18).');
        }, "/people/$id");
    }],

    // ------------------------------------------------------------------ Politika onayları
    ['GET', '/acks', static function () {
        Auth::require('view');
        return View::render('acks', ['title' => 'Politika onayları', 'docs' => Training::ackDocuments(), 'pct' => Training::ackCompliance(),
            'people' => (int) Db::value("SELECT COUNT(*) FROM personnel WHERE status = 'active'")]);
    }],

    ['GET', "/acks/$DOC", static function (string $code) use ($ackDoc) {
        Auth::require('view');
        $d = $ackDoc($code);
        return View::render('ack_detail', ['title' => $d['code'] . ' onayları', 'd' => $d, 'rows' => Training::ackStatus($d)]);
    }],

    ['POST', "/acks/$DOC/record", static function (string $code) use ($ackDoc) {
        $u = Auth::require('edit');
        $d = $ackDoc($code);
        guard(static function () use ($d, $u) {
            $n = Training::ackRecord($d, id_list($_POST['personnel_ids'] ?? []), (int) $u['id']);
            flash('ok', "$n onay kaydedildi (imzalı form).");
        }, "/acks/$code");
    }],

    // Kişinin kendi onayı: kullanıcı hesabı personel kaydına bağlı olmalı.
    ['POST', "/me/ack/$DOC", static function (string $code) use ($ackDoc) {
        $u = Auth::require('view');
        $d = $ackDoc($code);
        $p = Training::personForUser((int) $u['id']);
        if ($p === null) {
            throw new HttpError(403, 'Kullanıcı hesabınız bir personel kaydına bağlı değil.');
        }
        guard(static function () use ($d, $p) {
            if (post('confirm') !== '1') {
                throw new \DomainException('Okuduğunuzu onaylayan kutuyu işaretleyin.');
            }
            Training::ackSelf($d, $p);
            flash('ok', "{$d['code']} v{$d['version']} okundu ve onaylandı.");
        }, '/me');
    }],
];
