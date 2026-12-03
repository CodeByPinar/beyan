<?php
declare(strict_types=1);

use Beyan\Assets;
use Beyan\Auth;
use Beyan\Csv;
use Beyan\Db;
use Beyan\HttpError;
use Beyan\Incidents;
use Beyan\Notify;
use Beyan\Risks;
use Beyan\View;

$R = '(?<code>RSK-\d{4}-\d{4,})';
$V = '(?<code>VRL-\d{4}-\d{4,})';
$risk = static fn (string $code): array => Risks::get($code) ?? throw new HttpError(404, "Risk bulunamadı: $code");
$asset = static fn (string $code): array => Assets::get($code) ?? throw new HttpError(404, "Varlık bulunamadı: $code");

return [
    // ------------------------------------------------------------------ Riskler
    ['GET', '/risks', static function () {
        Auth::require('view');
        $f = ['status' => query('status', 'active'), 'owner' => query('owner'), 'level' => query('level'), 'l' => query('l'),
              'i' => query('i'), 'view' => query('view', 'inherent'), 'over' => query('over'), 'asset' => query('asset'), 'q' => query('q')];
        return View::render('risks', [
            'title'    => 'Risk kaydı',
            'rows'     => Risks::list($f),
            'f'        => $f,
            'stats'    => Risks::stats(),
            'heat'     => Risks::heatmap($f['view'] === 'residual' ? 'residual' : 'inherent'),
            'appetite' => Risks::appetite(),
        ]);
    }],

    ['GET', '/risks.csv', static function () {
        Auth::require('view');
        $rows = Risks::list(['status' => query('status', 'all')]);
        Csv::send('beyan-riskler-' . date('Ymd') . '.csv',
            ['Kod', 'Başlık', 'Tehdit', 'Zafiyet', 'Özellik', 'Sahip', 'O', 'E', 'Doğal', 'Karar', 'Plan', 'Hedef', 'Artık O', 'Artık E', 'Artık',
             'Durum', 'Kontroller', 'Varlıklar', 'Kabul', 'Sonraki gözden geçirme'],
            array_map(static fn ($r) => [$r['code'], $r['title'], $r['threat'], $r['vulnerability'], Risks::CONSEQUENCES[$r['consequence']] ?? '',
                $r['owner_name'], $r['likelihood'], $r['impact'], $r['inherent_score'], Risks::TREATMENTS[$r['treatment']] ?? '',
                $r['treatment_plan'], $r['target_date'], $r['res_likelihood'], $r['res_impact'], $r['residual_score'],
                Risks::STATUSES[$r['status']], $r['control_n'], $r['asset_codes'], $r['accepted_at'], $r['next_review']], $rows));
    }],

    ['GET', '/risks/new', static function () {
        Auth::require('edit');
        $preset = [];
        if (($a = id_or_null(query('asset'))) !== null) {
            $preset['asset_ids'] = [$a];
        }
        return View::render('risk_form', ['title' => 'Yeni risk', 'r' => null, 'assetIds' => $preset['asset_ids'] ?? [],
            'assets' => Assets::options()]);
    }],

    ['POST', '/risks', static function () {
        $u = Auth::require('edit');
        guard(static function () use ($u) {
            $code = Risks::create($_POST, (int) $u['id']);
            flash('ok', "$code kaydedildi. Sıradaki adım: işleme kararı.");
            return "/risks/$code";
        }, '/risks/new');
    }],

    ['GET', "/risks/$R", static function (string $code) use ($risk) {
        Auth::require('view');
        $r = $risk($code);
        $controls = Risks::controls((int) $r['id']);
        return View::render('risk', [
            'title'    => $r['code'] . ' ' . $r['title'],
            'r'        => $r,
            'controls' => $controls,
            'progress' => Risks::progress($controls),
            'assets'   => Risks::assets((int) $r['id']),
            'history'  => Risks::history((int) $r['id']),
            'actions'  => Db::all("SELECT code, title, status, due_date FROM actions WHERE risk_code = ? ORDER BY id DESC", [$r['code']]),
            'appetite' => Risks::appetite(),
        ]);
    }],

    ['GET', "/risks/$R/edit", static function (string $code) use ($risk) {
        Auth::require('edit');
        $r = $risk($code);
        return View::render('risk_form', ['title' => $r['code'] . ' düzenle', 'r' => $r,
            'assetIds' => array_map(static fn ($a) => (int) $a['id'], Risks::assets((int) $r['id'])), 'assets' => Assets::options()]);
    }],

    ['POST', "/risks/$R", static function (string $code) use ($risk) {
        $u = Auth::require('edit');
        $r = $risk($code);
        guard(static function () use ($r, $u) {
            Risks::update($r, $_POST, (int) $u['id']);
            flash('ok', 'Değerlendirme güncellendi.');
        }, "/risks/$code");
    }],

    ['POST', "/risks/$R/decide", static function (string $code) use ($risk) {
        $u = Auth::require('edit');
        $r = $risk($code);
        guard(static function () use ($r, $u) {
            Db::tx(static function () use ($r, $u): void {
                // Kontroller karardan önce yazılır: "azalt" kararı en az bir kontrol ister.
                if (isset($_POST['control_ids']) || ($_POST['treatment'] ?? '') === 'reduce') {
                    Risks::setControls($r, id_list($_POST['control_ids'] ?? []));
                }
                Risks::decide($r, $_POST, (int) $u['id']);
            });
            Notify::safely(static fn () => Notify::riskAwaitingAcceptance($r['code']));
            flash('ok', 'İşleme kararı kaydedildi. Kalan riski risk sahibi kabul etmeli.');
        }, "/risks/$code");
    }],

    ['POST', "/risks/$R/controls", static function (string $code) use ($risk) {
        Auth::require('edit');
        $r = $risk($code);
        guard(static function () use ($r) {
            Risks::setControls($r, id_list($_POST['control_ids'] ?? []));
            flash('ok', 'İşleme planındaki kontroller güncellendi; taslak SoA risk gerekçeleri eşitlendi.');
        }, "/risks/$code");
    }],

    ['POST', "/risks/$R/(?<op>accept|reassess|review|close)", static function (string $code, string $op) use ($risk) {
        $u = Auth::require('view');
        $r = $risk($code);
        $isOwner = (int) $r['owner_user_id'] === (int) $u['id'];
        $allowed = match ($op) {
            'accept', 'review' => $isOwner,           // rol ve iştah kuralı veritabanında
            'reassess'         => $isOwner || Auth::can('edit'),
            'close'            => Auth::can('edit') || Auth::can('approve'),
        };
        if (!$allowed) {
            throw new HttpError(403, 'Bu işlemi risk sahibi yapar.');
        }
        guard(static function () use ($r, $op, $u) {
            match ($op) {
                'accept'   => Risks::accept($r, post('note'), (int) $u['id']),
                'reassess' => Risks::reassess($r, post('note'), (int) $u['id']),
                'review'   => Risks::confirmReview($r, (int) $u['id']),
                'close'    => Risks::close($r, post('note'), (int) $u['id']),
            };
            flash('ok', match ($op) {
                'accept' => 'Kalan risk kabul edildi.', 'reassess' => 'Risk yeniden değerlendirmeye alındı.',
                'review' => 'Gözden geçirme kaydedildi; kabul geçerliliğini koruyor.', 'close' => 'Risk kapatıldı.',
            });
        }, "/risks/$code");
    }],

    // ------------------------------------------------------------------ Varlıklar
    ['GET', '/inventory', static function () {
        Auth::require('view');
        $f = ['status' => query('status', 'active'), 'type' => query('type'), 'class' => query('class'), 'owner' => query('owner'),
              'pd' => query('pd'), 'q' => query('q')];
        return View::render('assets', ['title' => 'Varlık envanteri', 'rows' => Assets::list($f), 'f' => $f, 'stats' => Assets::stats()]);
    }],

    ['GET', '/inventory.csv', static function () {
        Auth::require('view');
        $rows = Assets::list(['status' => query('status', 'all')]);
        Csv::send('beyan-varliklar-' . date('Ymd') . '.csv',
            ['Kod', 'Ad', 'Tür', 'Sahip', 'Sınıf', 'G', 'B', 'E', 'Kritiklik', 'Kişisel veri', 'Özel nitelikli', 'Konum', 'Tedarikçi', 'Durum',
             'Risk sayısı', 'En yüksek risk', 'Sonraki gözden geçirme'],
            array_map(static fn ($a) => [$a['code'], $a['name'], Assets::TYPES[$a['asset_type']], $a['owner_name'], Assets::CLASSES[$a['classification']],
                $a['conf'], $a['integ'], $a['avail'], $a['criticality'], $a['personal_data'] ? 'Evet' : '', $a['special_category'] ? 'Evet' : '',
                $a['location'], $a['supplier_name'] ?? '', Assets::STATUSES[$a['status']], $a['risk_n'], $a['max_risk'], $a['next_review']], $rows));
    }],

    ['GET', '/inventory/new', static function () {
        Auth::require('edit');
        return View::render('asset_form', ['title' => 'Yeni varlık', 'a' => null]);
    }],

    ['POST', '/inventory', static function () {
        $u = Auth::require('edit');
        guard(static function () use ($u) {
            $code = Assets::create($_POST, (int) $u['id']);
            flash('ok', "$code envantere eklendi.");
            return "/inventory/$code";
        }, '/inventory/new');
    }],

    ['GET', "/inventory/$V", static function (string $code) use ($asset) {
        Auth::require('view');
        $a = $asset($code);
        return View::render('asset', ['title' => $a['code'] . ' ' . $a['name'], 'a' => $a,
            'risks' => Assets::risks((int) $a['id']), 'incidents' => Assets::incidents((int) $a['id'])]);
    }],

    ['GET', "/inventory/$V/edit", static function (string $code) use ($asset) {
        Auth::require('edit');
        $a = $asset($code);
        return View::render('asset_form', ['title' => $a['code'] . ' düzenle', 'a' => $a]);
    }],

    ['POST', "/inventory/$V", static function (string $code) use ($asset) {
        $u = Auth::require('edit');
        $a = $asset($code);
        guard(static function () use ($a, $u) {
            Assets::update($a, $_POST, (int) $u['id']);
            flash('ok', 'Varlık güncellendi.');
        }, "/inventory/$code");
    }],

    ['POST', "/inventory/$V/(?<op>review|retire)", static function (string $code, string $op) use ($asset) {
        $u = Auth::require('view');
        $a = $asset($code);
        if (!(Auth::can('edit') || (int) $a['owner_user_id'] === (int) $u['id'])) {
            throw new HttpError(403);
        }
        guard(static function () use ($a, $op, $u) {
            if ($op === 'review') {
                Assets::confirmReview($a, (int) $u['id']);
                flash('ok', 'Gözden geçirme kaydedildi.');
            } else {
                Assets::retire($a, post('retired_on'), post('note'), (int) $u['id']);
                flash('ok', 'Varlık emekliye ayrıldı.');
            }
        }, "/inventory/$code");
    }],
];
