<?php
declare(strict_types=1);

use Beyan\Actions;
use Beyan\Audits;
use Beyan\Auth;
use Beyan\HttpError;
use Beyan\View;

$D = '(?<code>DEN-\d{4}-\d{2,})';
$F = '(?<code>BUL-\d{4}-\d{4,})';
$loadAudit = static fn (string $c): array => Audits::get($c) ?? throw new HttpError(404, "Denetim bulunamadı: $c");
$loadFinding = static fn (string $c): array => Audits::finding($c) ?? throw new HttpError(404, "Bulgu bulunamadı: $c");

return [
    ['GET', '/audits', static function () {
        Auth::require('view');
        return View::render('audits', [
            'title'    => 'İç denetimler',
            'audits'   => Audits::list(),
            'findings' => Audits::findings(null, true),
        ]);
    }],

    ['POST', '/audits', static function () {
        $u = Auth::require('edit');
        guard(static function () use ($u) {
            $code = Audits::create($_POST, (int) $u['id']);
            flash('ok', "$code planlandı.");
            return "/audits/$code";
        }, '/audits');
    }],

    ['GET', "/audits/$D", static function (string $code) use ($loadAudit) {
        Auth::require('view');
        $a = $loadAudit($code);
        return View::render('audit_detail', [
            'title'    => "{$a['code']} {$a['title']}",
            'a'        => $a,
            'findings' => Audits::findings((int) $a['id']),
            'warnings' => Audits::independenceWarnings($a),
        ]);
    }],

    ['GET', "/audits/$D/report", static function (string $code) use ($loadAudit) {
        Auth::require('view');
        $a = $loadAudit($code);
        return View::render('audit_report', [
            'title'    => "Denetim raporu {$a['code']}",
            'back'     => "/audits/{$a['code']}",
            'a'        => $a,
            'findings' => Audits::findings((int) $a['id']),
        ], 'layout_print');
    }],

    ['POST', "/audits/$D/(?<op>start|complete|cancel)", static function (string $code, string $op) use ($loadAudit) {
        Auth::require('edit');
        $a = $loadAudit($code);
        guard(static function () use ($a, $op) {
            match ($op) {
                'start'    => Audits::start($a),
                'complete' => Audits::complete($a, post('summary')),
                'cancel'   => Audits::cancel($a, post('summary')),
            };
            flash('ok', ['start' => 'Denetim başladı.', 'complete' => 'Denetim tamamlandı.', 'cancel' => 'Denetim iptal edildi.'][$op]);
        }, "/audits/$code");
    }],

    ['POST', "/audits/$D/findings", static function (string $code) use ($loadAudit) {
        $u = Auth::require('edit');
        $a = $loadAudit($code);
        guard(static function () use ($a, $u) {
            $fc = Audits::addFinding($a, $_POST, (int) $u['id']);
            flash('ok', "$fc kaydedildi.");
            return "/findings/$fc";
        }, "/audits/$code");
    }],

    ['GET', "/findings/$F", static function (string $code) use ($loadFinding) {
        Auth::require('view');
        $f = $loadFinding($code);
        return View::render('finding', [
            'title'   => "{$f['code']} {$f['title']}",
            'f'       => $f,
            'actions' => Actions::list(['finding_id' => $f['id']]),
        ]);
    }],

    ['POST', "/findings/$F/close", static function (string $code) use ($loadFinding) {
        $u = Auth::require('approve');
        $f = $loadFinding($code);
        guard(static function () use ($f, $u) {
            Audits::closeFinding($f, (int) $u['id']);
            flash('ok', "{$f['code']} kapatıldı.");
        }, "/findings/$code");
    }],
];
