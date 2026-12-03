<?php
declare(strict_types=1);

use Beyan\Audit;
use Beyan\AuditPack;
use Beyan\Auth;
use Beyan\Config;
use Beyan\Ldap;
use Beyan\Mailer;
use Beyan\Notify;
use Beyan\Soa;
use Beyan\View;

return [
    // ------------------------------------------------------------------ E-posta
    ['GET', '/admin/mail', static function () {
        Auth::require('admin');
        return View::render('admin_mail', [
            'title'     => 'E-posta bildirimleri',
            'transport' => Mailer::transport(),
            'cfg'       => [
                'host'       => (string) Config::get('mail.host', ''),
                'port'       => (int) Config::get('mail.port', 587),
                'encryption' => (string) Config::get('mail.encryption', 'starttls'),
                'from'       => Mailer::from(),
                'auth'       => (string) Config::get('mail.username', '') !== '',
                'app_url'    => (string) Config::get('app_url', ''),
            ],
            'stats' => Notify::queueStats(),
            'queue' => Notify::queue(50),
        ]);
    }],

    ['POST', '/admin/mail/test', static function () {
        $u = Auth::require('admin');
        $to = post('to') ?: $u['email'];
        try {
            Mailer::send($to, 'Beyan deneme iletisi', "Bu ileti Beyan e-posta ayarlarını sınamak için gönderildi.\n\n"
                . 'Gönderen: ' . $u['name'] . "\nZaman: " . date('d.m.Y H:i') . "\n");
            Audit::log('mail.test', 'mail', null, ['to' => $to]);
            flash('ok', "Deneme iletisi gönderildi: $to" . (Mailer::transport() === 'log' ? ' (log kipi: sunucu günlüğüne yazıldı)' : ''));
        } catch (\RuntimeException $e) {
            flash('error', 'Gönderilemedi: ' . $e->getMessage());
        }
        redirect('/admin/mail');
    }],

    ['POST', '/admin/mail/flush', static function () {
        Auth::require('admin');
        $r = Notify::flush(100);
        flash(!empty($r['skipped']) ? 'error' : 'ok', !empty($r['skipped'])
            ? 'Gönderim kapalı (mail.transport = off); kuyruk bekliyor.'
            : "Gönderildi: {$r['sent']}, başarısız: {$r['failed']}.");
        redirect('/admin/mail');
    }],

    ['POST', '/admin/mail/(?<id>\d+)/retry', static function (string $id) {
        Auth::require('admin');
        Notify::retry((int) $id);
        flash('ok', 'İleti yeniden kuyruğa alındı.');
        redirect('/admin/mail');
    }],

    ['POST', '/admin/mail/digest', static function () {
        Auth::require('admin');
        $n = Notify::daily() + Notify::weekly(true);
        flash('ok', "$n özet iletisi kuyruğa alındı (aynı gün ikinci kez kuyruğa alınmaz).");
        redirect('/admin/mail');
    }],

    // ------------------------------------------------------------------ Dizin (LDAP)
    ['GET', '/admin/directory', static function () {
        Auth::require('admin');
        $probe = $_SESSION['ldap_probe'] ?? null;
        unset($_SESSION['ldap_probe']);
        return View::render('admin_directory', ['title' => 'Dizin ile giriş', 's' => Ldap::status(), 'probe' => $probe]);
    }],

    ['POST', '/admin/directory/probe', static function () {
        Auth::require('admin');
        try {
            $r = Ldap::directory()->probe();
            $_SESSION['ldap_probe'] = ['ok' => true, 'msg' => "Servis hesabı bağlandı ({$r['ms']} ms)."];
        } catch (\RuntimeException $e) {
            $_SESSION['ldap_probe'] = ['ok' => false, 'msg' => $e->getMessage()];
        }
        redirect('/admin/directory');
    }],

    // Bir kullanıcının dizinde nasıl göründüğünü dener; hesap oluşturmaz, oturum açmaz.
    ['POST', '/admin/directory/test', static function () {
        Auth::require('admin');
        $user = post('username');
        try {
            $e = Ldap::directory()->authenticate($user, (string) ($_POST['password'] ?? ''));
            if ($e === null) {
                $_SESSION['ldap_probe'] = ['ok' => false, 'msg' => 'Kimlik doğrulanamadı (kullanıcı yok, belirsiz ya da parola yanlış).'];
            } else {
                $role = Ldap::roleFor($e['groups']);
                $_SESSION['ldap_probe'] = ['ok' => $role !== null, 'msg' => "{$e['name']} <{$e['email']}> · "
                    . count($e['groups']) . ' grup · rol: ' . ($role !== null ? ROLES[$role] : 'EŞLEŞME YOK — giriş reddedilir'),
                    'groups' => array_slice($e['groups'], 0, 40)];
            }
            Audit::log('ldap.test', 'user', $user, ['ok' => $e !== null]);
        } catch (\RuntimeException $ex) {
            $_SESSION['ldap_probe'] = ['ok' => false, 'msg' => $ex->getMessage()];
        }
        redirect('/admin/directory');
    }],

    // ------------------------------------------------------------------ Denetçi paketi
    ['GET', '/reports/audit-pack', static function () {
        $u = Auth::require('view');
        if (!(Auth::can('admin') || Auth::can('approve'))) {
            throw new \Beyan\HttpError(403);
        }
        return View::render('audit_pack', [
            'title'     => 'Denetçi paketi',
            'available' => AuditPack::available(),
            'history'   => AuditPack::history(),
            'soa'       => Soa::currentApproved() ?? Soa::workingVersion(),
        ]);
    }],

    ['POST', '/reports/audit-pack', static function () {
        $u = Auth::require('view');
        if (!(Auth::can('admin') || Auth::can('approve'))) {
            throw new \Beyan\HttpError(403);
        }
        @set_time_limit(300);
        try {
            $pack = AuditPack::build([
                'sections'        => (array) ($_POST['sections'] ?? []),
                'log_months'      => (int) post('log_months', '12'),
                'include_expired' => post('include_expired') === '1',
            ], (int) $u['id']);
        } catch (\DomainException | \RuntimeException $e) {
            flash('error', $e->getMessage());
            redirect('/reports/audit-pack');
        }
        AuditPack::send($pack);
    }],
];
