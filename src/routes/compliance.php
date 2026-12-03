<?php
declare(strict_types=1);

use Beyan\Auth;
use Beyan\Csv;
use Beyan\Db;
use Beyan\Frameworks;
use Beyan\HttpError;
use Beyan\View;

$FW = '(?<code>[A-Z0-9][A-Z0-9-]{1,19})';
$fw = static fn (string $code): array => Frameworks::get($code) ?? throw new HttpError(404, "Çerçeve bulunamadı: $code");

return [
    ['GET', '/compliance', static function () {
        Auth::require('view');
        return View::render('frameworks', ['title' => 'Mevzuat eşleme', 'rows' => Frameworks::all()]);
    }],

    ['GET', '/compliance/new', static function () {
        Auth::require('admin');
        return View::render('framework_new', ['title' => 'Yeni çerçeve']);
    }],

    ['POST', '/compliance', static function () {
        Auth::require('admin');
        guard(static function () {
            $code = Frameworks::createFramework($_POST);
            flash('ok', "$code oluşturuldu. Gereksinimleri CSV ile yükleyin.");
            return "/compliance/$code/import";
        }, '/compliance/new');
    }],

    ['GET', "/compliance/$FW", static function (string $code) use ($fw) {
        Auth::require('view');
        $f = $fw($code);
        $reqs = Frameworks::requirements((int) $f['id']);
        $state = query('state');
        $groups = [];
        foreach ($reqs as $r) {
            if ($state === '' || $r['state'] === $state || ($state === 'conflict' && $r['conflicts'])) {
                $groups[$r['grp']][] = $r;
            }
        }
        return View::render('framework', ['title' => $f['name'], 'fw' => $f, 'groups' => $groups,
            'sum' => Frameworks::summary($reqs), 'state' => $state]);
    }],

    ['GET', "/compliance/$FW/print", static function (string $code) use ($fw) {
        Auth::require('view');
        $f = $fw($code);
        $reqs = Frameworks::requirements((int) $f['id']);
        return View::render('framework_print', ['title' => $f['name'] . ' — uyum raporu', 'back' => "/compliance/$code",
            'fw' => $f, 'reqs' => $reqs, 'sum' => Frameworks::summary($reqs)], 'layout_print');
    }],

    ['GET', "/compliance/$FW\.csv", static function (string $code) use ($fw) {
        Auth::require('view');
        $f = $fw($code);
        Csv::send('beyan-' . strtolower($f['code']) . '-' . date('Ymd') . '.csv',
            ['ref', 'grup', 'baslik', 'kontroller', 'maddeler', 'durum', 'yuzde', 'kapsam_disi_gerekce', 'not'],
            array_map(static fn ($r) => [$r['ref'], $r['grp'], $r['title'],
                implode(',', array_map(static fn ($c) => $c['code'], $r['controls'])),
                implode(',', array_map(static fn ($c) => $c['code'], $r['clauses'])),
                Frameworks::STATES[$r['state']][0], $r['pct'], $r['na_reason'], $r['note']], Frameworks::requirements((int) $f['id'])));
    }],

    ['GET', "/compliance/$FW/(?<id>\d+)", static function (string $code, string $id) use ($fw) {
        Auth::require('view');
        $f = $fw($code);
        $r = Frameworks::requirements((int) $f['id'], (int) $id)[0] ?? throw new HttpError(404, 'Gereksinim bulunamadı.');
        return View::render('fw_requirement', ['title' => $f['code'] . ' ' . $r['ref'], 'fw' => $f, 'r' => $r]);
    }],

    ['POST', "/compliance/$FW/(?<id>\d+)", static function (string $code, string $id) use ($fw) {
        $u = Auth::require('edit');
        $fw($code);
        $r = Frameworks::requirement((int) $id);
        if ($r === null || $r['fw_code'] !== $code) {
            throw new HttpError(404, 'Gereksinim bulunamadı.');
        }
        guard(static function () use ($r, $u) {
            Frameworks::saveRequirement($r, $_POST, (int) $u['id']);
            flash('ok', "{$r['ref']} güncellendi.");
        }, "/compliance/$code/$id");
    }],

    ['POST', "/compliance/$FW/toggle", static function (string $code) use ($fw) {
        Auth::require('admin');
        $f = $fw($code);
        Db::exec('UPDATE frameworks SET is_active = 1 - is_active WHERE id = ?', [$f['id']]);
        \Beyan\Audit::log('framework.toggle', 'framework', $code);
        flash('ok', $f['is_active'] ? 'Çerçeve izlemeden çıkarıldı.' : 'Çerçeve yeniden izleniyor.');
        redirect("/compliance/$code");
    }],

    ['GET', "/compliance/$FW/import", static function (string $code) use ($fw) {
        Auth::require('admin');
        return View::render('framework_import', ['title' => 'Gereksinim içe aktar', 'fw' => $fw($code), 'result' => null]);
    }],

    ['POST', "/compliance/$FW/import", static function (string $code) use ($fw) {
        Auth::require('admin');
        $f = $fw($code);
        $file = $_FILES['file'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
            flash('error', 'En fazla 2 MB bir CSV dosyası seçin.');
            redirect("/compliance/$code/import");
        }
        try {
            $result = Frameworks::import($f, $file['tmp_name'], post('apply') !== '1');
        } catch (\DomainException $e) {
            flash('error', $e->getMessage());
            redirect("/compliance/$code/import");
        }
        if ($result['applied']) {
            flash('ok', 'Gereksinimler yüklendi.');
            redirect("/compliance/$code");
        }
        return View::render('framework_import', ['title' => 'Gereksinim içe aktar', 'fw' => $f, 'result' => $result]);
    }],
];
