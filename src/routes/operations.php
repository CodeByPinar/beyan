<?php
declare(strict_types=1);

use Beyan\Assets;
use Beyan\Auth;
use Beyan\Csv;
use Beyan\Db;
use Beyan\HttpError;
use Beyan\Incidents;
use Beyan\Notify;
use Beyan\Suppliers;
use Beyan\View;

$T = '(?<code>TED-\d{4}-\d{4,})';
$O = '(?<code>OLY-\d{4}-\d{4,})';
$sup = static fn (string $code): array => Suppliers::get($code) ?? throw new HttpError(404, "Tedarikçi bulunamadı: $code");
$inc = static fn (string $code): array => Incidents::get($code) ?? throw new HttpError(404, "Olay bulunamadı: $code");
$evidenceOptions = static fn (): array => Db::all('SELECT id, title FROM evidence WHERE deleted_at IS NULL ORDER BY uploaded_at DESC LIMIT 200');

return [
    // ------------------------------------------------------------------ Tedarikçiler
    ['GET', '/suppliers', static function () {
        Auth::require('view');
        $f = ['status' => query('status', 'current'), 'crit' => query('crit'), 'category' => query('category'), 'due' => query('due'), 'q' => query('q')];
        return View::render('suppliers', ['title' => 'Tedarikçiler', 'rows' => Suppliers::list($f), 'f' => $f, 'stats' => Suppliers::stats()]);
    }],

    ['GET', '/suppliers.csv', static function () {
        Auth::require('view');
        $rows = Suppliers::list(['status' => 'all']);
        Csv::send('beyan-tedarikciler-' . date('Ymd') . '.csv',
            ['Kod', 'Ad', 'Hizmet', 'Kategori', 'Kritiklik', 'Veri erişimi', 'Sahip', 'Ülke', 'Yurt dışı aktarım', 'Sertifikalar',
             'Sözleşme başlangıç', 'Sözleşme bitiş', 'Durum', 'Son puan', 'Son sonuç', 'Son değerlendirme', 'Sonraki', 'Eksik maddeler'],
            array_map(static fn ($s) => [$s['code'], $s['name'], $s['service'], Suppliers::CATEGORIES[$s['category']], Suppliers::CRITICALITY[$s['criticality']],
                Suppliers::DATA_ACCESS[$s['data_access']], $s['owner_name'], $s['country'], $s['cross_border'] ? 'Evet' : '', $s['certifications'],
                $s['contract_start'], $s['contract_end'], Suppliers::STATUSES[$s['status']], $s['last_score'],
                $s['last_result'] ? Suppliers::RESULTS[$s['last_result']] : '', $s['last_assessed'], $s['next_review'],
                implode(', ', array_map(static fn ($c) => Suppliers::CLAUSES[$c], Suppliers::missingClauses($s)))], $rows));
    }],

    ['GET', '/suppliers/new', static function () {
        Auth::require('edit');
        return View::render('supplier_form', ['title' => 'Yeni tedarikçi', 's' => null]);
    }],

    ['POST', '/suppliers', static function () {
        $u = Auth::require('edit');
        guard(static function () use ($u) {
            $code = Suppliers::create($_POST, (int) $u['id']);
            flash('ok', "$code aday olarak kaydedildi. Etkinleştirmeden önce güvenlik değerlendirmesi yapın.");
            return "/suppliers/$code";
        }, '/suppliers/new');
    }],

    ['GET', "/suppliers/$T", static function (string $code) use ($sup) {
        Auth::require('view');
        $s = $sup($code);
        return View::render('supplier', [
            'title'       => $s['code'] . ' ' . $s['name'],
            's'           => $s,
            'assessments' => Suppliers::assessments((int) $s['id']),
            'required'    => Suppliers::requiredClauses($s),
            'missing'     => Suppliers::missingClauses($s),
            'assets'      => Db::all("SELECT code, name, classification, personal_data FROM assets WHERE supplier_id = ? AND status = 'active' ORDER BY code", [$s['id']]),
            'incidents'   => Db::all('SELECT code, title, severity, status, detected_at FROM incidents WHERE supplier_id = ? ORDER BY detected_at DESC', [$s['id']]),
            'actions'     => Db::all('SELECT code, title, status, due_date FROM actions WHERE supplier_id = ? ORDER BY id DESC', [$s['id']]),
        ]);
    }],

    ['GET', "/suppliers/$T/edit", static function (string $code) use ($sup) {
        Auth::require('edit');
        $s = $sup($code);
        return View::render('supplier_form', ['title' => $s['code'] . ' düzenle', 's' => $s]);
    }],

    ['POST', "/suppliers/$T", static function (string $code) use ($sup) {
        $u = Auth::require('edit');
        $s = $sup($code);
        guard(static function () use ($s, $u) {
            Suppliers::update($s, $_POST, (int) $u['id']);
            flash('ok', 'Tedarikçi güncellendi.');
        }, "/suppliers/$code");
    }],

    ['GET', "/suppliers/$T/assess", static function (string $code) use ($sup, $evidenceOptions) {
        Auth::require('edit');
        $s = $sup($code);
        return View::render('supplier_assess', ['title' => $s['name'] . ' · güvenlik değerlendirmesi', 's' => $s, 'evidence' => $evidenceOptions(),
            'last' => Suppliers::assessments((int) $s['id'])[0] ?? null]);
    }],

    ['POST', "/suppliers/$T/assess", static function (string $code) use ($sup) {
        $u = Auth::require('edit');
        $s = $sup($code);
        guard(static function () use ($s, $u) {
            Suppliers::assess($s, $_POST, (int) $u['id']);
            $after = Suppliers::get($s['code']);
            flash('ok', $s['status'] === 'active' && $after['status'] === 'suspended'
                ? 'Değerlendirme kaydedildi. Ret sonucu nedeniyle tedarikçi askıya alındı.'
                : 'Değerlendirme kaydedildi.');
            return '/suppliers/' . $s['code'];
        }, "/suppliers/$code/assess");
    }],

    ['POST', "/suppliers/$T/status", static function (string $code) use ($sup) {
        $u = Auth::require('edit');
        $s = $sup($code);
        guard(static function () use ($s, $u) {
            Suppliers::setStatus($s, post('status'), (int) $u['id'], post('date') ?: null, post('note') ?: null);
            flash('ok', 'Durum: ' . Suppliers::STATUSES[post('status')] . '.');
        }, "/suppliers/$code");
    }],

    // ------------------------------------------------------------------ Olaylar
    ['GET', '/incidents', static function () {
        Auth::require('view');
        $f = ['status' => query('status', 'open'), 'severity' => query('severity'), 'category' => query('category'), 'pdb' => query('pdb'), 'q' => query('q')];
        return View::render('incidents', ['title' => 'Olay kaydı', 'rows' => Incidents::list($f), 'f' => $f, 'stats' => Incidents::stats()]);
    }],

    ['GET', '/incidents.csv', static function () {
        Auth::require('view');
        $rows = Incidents::list(['status' => 'all']);
        Csv::send('beyan-olaylar-' . date('Ymd') . '.csv',
            ['Kod', 'Başlık', 'Kategori', 'Önem', 'Durum', 'Gerçekleşme', 'Tespit', 'Kontrol altı', 'Çözüm', 'Kapanış', 'Sorumlu',
             'Kişisel veri ihlali', 'Etkilenen kayıt', 'Kurul bildirim son', 'Kurula bildirim', 'Kişilere bildirim', 'Bildirim gerekmeme gerekçesi', 'Kök neden', 'Dersler'],
            array_map(static fn ($i) => [$i['code'], $i['title'], Incidents::CATEGORIES[$i['category']], Incidents::SEVERITIES[$i['severity']],
                Incidents::STATUSES[$i['status']], $i['occurred_at'], $i['detected_at'], $i['contained_at'], $i['resolved_at'], $i['closed_at'],
                $i['handler_name'], $i['personal_data_breach'] ? 'Evet' : '', $i['affected_records'], $i['notify_deadline'],
                $i['authority_notified_at'], $i['subjects_notified_at'], $i['not_notifiable_reason'], $i['root_cause'], $i['lessons_learned']], $rows));
    }],

    // Herkes olay bildirebilir (Ek A 6.8): görüntüleyici rolü de dahil.
    ['GET', '/incidents/new', static function () {
        Auth::require('view');
        return View::render('incident_form', ['title' => 'Olay bildir', 'i' => null, 'assetIds' => [], 'controlIds' => [], 'assets' => Assets::options()]);
    }],

    ['POST', '/incidents', static function () {
        $u = Auth::require('view');
        guard(static function () use ($u) {
            $in = $_POST;
            if (!Auth::can('edit')) {
                unset($in['handler_user_id']);
            }
            $code = Incidents::create($in, (int) $u['id']);
            Notify::safely(static fn () => Notify::incidentReported($code));
            flash('ok', "$code kaydedildi; olay yönetim ekibine iletildi.");
            return "/incidents/$code";
        }, '/incidents/new');
    }],

    ['GET', "/incidents/$O", static function (string $code) use ($inc) {
        Auth::require('view');
        $i = $inc($code);
        return View::render('incident', [
            'title'    => $i['code'] . ' ' . $i['title'],
            'i'        => $i,
            'events'   => Incidents::events((int) $i['id']),
            'assets'   => Db::all('SELECT a.code, a.name, a.classification, a.personal_data FROM incident_assets ia JOIN assets a ON a.id = ia.asset_id WHERE ia.incident_id = ? ORDER BY a.code', [$i['id']]),
            'controls' => Db::all('SELECT c.code, c.title FROM incident_controls ic JOIN controls c ON c.id = ic.control_id WHERE ic.incident_id = ? ORDER BY c.sort_key', [$i['id']]),
            'actions'  => Db::all('SELECT code, title, status, due_date FROM actions WHERE incident_id = ? ORDER BY id DESC', [$i['id']]),
            'left'     => Incidents::hoursLeft($i),
        ]);
    }],

    ['GET', "/incidents/$O/edit", static function (string $code) use ($inc) {
        Auth::require('edit');
        $i = $inc($code);
        if ($i['status'] === 'closed') {
            throw new HttpError(409, 'Kapanmış olay düzenlenemez.');
        }
        return View::render('incident_form', ['title' => $i['code'] . ' düzenle', 'i' => $i,
            'assetIds' => Incidents::assetIds((int) $i['id']), 'controlIds' => Incidents::controlIds((int) $i['id']), 'assets' => Assets::options()]);
    }],

    ['POST', "/incidents/$O", static function (string $code) use ($inc) {
        $u = Auth::require('edit');
        $i = $inc($code);
        guard(static function () use ($i, $u) {
            Incidents::update($i, $_POST, (int) $u['id']);
            flash('ok', 'Olay güncellendi.');
        }, "/incidents/$code");
    }],

    ['POST', "/incidents/$O/(?<op>move|note|kvkk)", static function (string $code, string $op) use ($inc) {
        $u = Auth::require('view');
        $i = $inc($code);
        $isHandler = (int) ($i['handler_user_id'] ?? 0) === (int) $u['id'];
        if (!(Auth::can('edit') || $isHandler || ($op === 'note' && (int) $i['reporter_user_id'] === (int) $u['id']))) {
            throw new HttpError(403);
        }
        guard(static function () use ($i, $op, $u) {
            match ($op) {
                'move' => Incidents::transition($i, post('to'), (int) $u['id'], $_POST),
                'note' => Incidents::note($i, post('body'), (int) $u['id']),
                'kvkk' => Incidents::kvkk($i, $_POST, (int) $u['id']),
            };
            flash('ok', match ($op) {
                'move' => 'Durum: ' . Incidents::STATUSES[post('to')] . '.', 'note' => 'Not eklendi.', 'kvkk' => 'KVKK bildirim bilgisi kaydedildi.',
            });
        }, "/incidents/$code");
    }],
];
