<?php
declare(strict_types=1);

use Beyan\Actions;
use Beyan\Auth;
use Beyan\Csv;
use Beyan\HttpError;
use Beyan\Notify;
use Beyan\View;

$A = '(?<code>AKS-\d{4}-\d{4,})';
$load = static fn (string $code): array => Actions::get($code) ?? throw new HttpError(404, "Aksiyon bulunamadı: $code");

return [
    ['GET', '/actions', static function () {
        Auth::require('view');
        $f = ['status' => query('status', 'active'), 'source' => query('source'), 'owner' => query('owner'),
              'overdue' => query('overdue'), 'q' => query('q')];
        return View::render('actions', [
            'title'  => 'Aksiyonlar',
            'rows'   => Actions::list($f),
            'f'      => $f,
            'counts' => Actions::counts(),
        ]);
    }],

    ['GET', '/actions.csv', static function () {
        Auth::require('view');
        $rows = Actions::list(['status' => query('status')]);
        Csv::send('beyan-aksiyonlar-' . date('Ymd') . '.csv',
            ['Kod', 'Başlık', 'Kaynak', 'Öncelik', 'Kontrol', 'Madde', 'Bulgu', 'Sorumlu', 'Termin', 'Durum', 'Gecikmiş'],
            array_map(static fn ($a) => [$a['code'], $a['title'], Actions::SOURCES[$a['source']], Actions::PRIORITIES[$a['priority']],
                $a['control_code'], $a['clause_code'], $a['finding_code'], $a['owner_name'], $a['due_date'],
                Actions::STATUSES[$a['status']], $a['overdue'] ? 'Evet' : ''], $rows));
    }],

    ['GET', '/actions/new', static function () {
        Auth::require('edit');
        return View::render('action_form', [
            'title'  => 'Yeni aksiyon',
            'a'      => null,
            'preset' => [
                'source'     => query('source', 'gap'),
                'control_id' => id_or_null(query('control_id')),
                'clause_id'  => id_or_null(query('clause_id')),
                'finding_id' => id_or_null(query('finding_id')),
                'review_id'  => id_or_null(query('review_id')),
                'risk_code'  => query('risk_code'),
                'incident_id'=> id_or_null(query('incident_id')),
                'supplier_id'=> id_or_null(query('supplier_id')),
                'title'      => query('title'),
            ],
        ]);
    }],

    ['POST', '/actions', static function () {
        $u = Auth::require('edit');
        guard(static function () use ($u) {
            $code = Actions::create($_POST, (int) $u['id']);
            if ((int) ($_POST['owner_user_id'] ?? 0) !== (int) $u['id']) {
                Notify::safely(static fn () => Notify::actionAssigned($code));
            }
            flash('ok', "$code oluşturuldu.");
            return "/actions/$code";
        }, '/actions/new');
    }],

    ['GET', "/actions/$A", static function (string $code) use ($load) {
        Auth::require('view');
        $a = $load($code);
        return View::render('action', ['title' => $a['code'] . ' ' . $a['title'], 'a' => $a]);
    }],

    ['GET', "/actions/$A/edit", static function (string $code) use ($load) {
        Auth::require('edit');
        $a = $load($code);
        return View::render('action_form', ['title' => $a['code'] . ' düzenle', 'a' => $a, 'preset' => []]);
    }],

    ['POST', "/actions/$A", static function (string $code) use ($load) {
        Auth::require('edit');
        $a = $load($code);
        guard(static function () use ($a) {
            Actions::update($a, $_POST);
            flash('ok', 'Aksiyon güncellendi.');
        }, "/actions/$code");
    }],

    ['POST', "/actions/$A/(?<op>start|complete|verify|reopen|cancel)", static function (string $code, string $op) use ($load) {
        $u = Auth::require('view');
        $a = $load($code);
        $isOwner = (int) $a['owner_user_id'] === (int) $u['id'];
        // Başlatma/tamamlama: sorumlu ya da düzenleyici. Doğrulama/yeniden açma: onaylayıcı ya da düzenleyici.
        $allowed = match ($op) {
            'start', 'complete' => $isOwner || Auth::can('edit'),
            'verify', 'reopen'  => Auth::can('approve') || Auth::can('edit'),
            'cancel'            => Auth::can('edit'),
        };
        if (!$allowed) {
            throw new HttpError(403);
        }
        guard(static function () use ($a, $op, $u) {
            match ($op) {
                'start'    => Actions::start($a),
                'complete' => (static function () use ($a, $u): void {
                    Actions::complete($a, post('note'), (int) $u['id']);
                    Notify::safely(static fn () => Notify::actionAwaitingVerification($a['code']));
                })(),
                'verify'   => Actions::verify($a, post('note'), (int) $u['id']),
                'reopen'   => Actions::reopen($a, post('note')),
                'cancel'   => Actions::cancel($a, post('note')),
            };
            flash('ok', match ($op) {
                'start' => 'Aksiyon başlatıldı.', 'complete' => 'Tamamlandı; etkinlik doğrulaması bekleniyor.',
                'verify' => 'Etkinlik doğrulandı, aksiyon kapandı.', 'reopen' => 'Aksiyon yeniden açıldı.', 'cancel' => 'Aksiyon iptal edildi.',
            });
        }, "/actions/$code");
    }],
];
