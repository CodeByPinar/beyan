<?php
declare(strict_types=1);

use Beyan\Api;
use Beyan\Audit;
use Beyan\Auth;
use Beyan\Db;
use Beyan\HttpError;
use Beyan\Ldap;
use Beyan\Notify;
use Beyan\Training;
use Beyan\Search;
use Beyan\Soa;
use Beyan\Totp;
use Beyan\View;

/** Parola doğrulaması: yerel hesapta özet, dizin hesabında dizin. */
$checkPassword = static function (array $u, string $pass): bool {
    if (($u['auth_source'] ?? 'local') === 'ldap') {
        try {
            return $pass !== '' && Ldap::directory()->authenticate($u['email'], $pass) !== null;
        } catch (\RuntimeException) {
            throw new \DomainException('Dizine ulaşılamadı; daha sonra deneyin.');
        }
    }
    $row = Db::one('SELECT password_hash FROM users WHERE id = ?', [$u['id']]);
    return password_verify($pass, $row['password_hash']);
};

return [
    // ------------------------------------------------------------ Benim işlerim
    ['GET', '/me', static function () {
        $u = Auth::require('view');
        $uid = (int) $u['id'];
        $v = Soa::workingVersion();
        $person = Training::personForUser($uid);
        return View::render('me', [
            'title'    => 'Benim işlerim',
            'risks'    => Db::all(
                "SELECT code, title, status, inherent_score, residual_score, target_date, next_review,
                        (status = 'treating' AND residual_score IS NOT NULL) AS awaiting_accept
                   FROM risks WHERE owner_user_id = ? AND status <> 'closed'
                    AND (status IN ('open','treating') OR next_review <= CURDATE() + INTERVAL 30 DAY)
               ORDER BY FIELD(status, 'treating','open','accepted'), COALESCE(residual_score, inherent_score) DESC", [$uid]),
            'incidents'=> Db::all(
                "SELECT code, title, severity, status, personal_data_breach, notify_deadline, authority_notified_at, not_notifiable_reason
                   FROM incidents WHERE handler_user_id = ? AND status <> 'closed' ORDER BY FIELD(severity, 'critical','high','medium','low'), detected_at", [$uid]),
            'suppliers'=> Db::all(
                "SELECT code, name, status, next_review FROM suppliers WHERE owner_user_id = ?
                    AND ((status IN ('active','suspended') AND (next_review IS NULL OR next_review <= CURDATE() + INTERVAL 30 DAY)) OR status = 'candidate')
               ORDER BY next_review IS NOT NULL, next_review", [$uid]),
            'acks'     => $person ? Training::pendingAcks((int) $person['id']) : [],
            'person'   => $person,
            'controls' => $v ? Db::all(
                "SELECT c.code, c.title, e.impl_status, e.target_date FROM soa_entries e JOIN controls c ON c.id = e.control_id
                  WHERE e.soa_version_id = ? AND e.owner_user_id = ? AND e.applicable = 1 AND e.impl_status <> 'implemented'
               ORDER BY e.target_date IS NULL, e.target_date, c.sort_key", [$v['id'], $uid]) : [],
            'actions'  => Db::all(
                "SELECT code, title, due_date, status, priority FROM actions
                  WHERE owner_user_id = ? AND status IN ('open','in_progress') ORDER BY due_date", [$uid]),
            'verify'   => Auth::can('approve') || Auth::can('edit') ? Db::all(
                "SELECT a.code, a.title, a.completed_at, u.name AS completed_name FROM actions a JOIN users u ON u.id = a.completed_by
                  WHERE a.status = 'done' AND a.completed_by <> ? ORDER BY a.completed_at", [$uid]) : [],
            'tests'    => Db::all(
                "SELECT c.code, c.title, p.frequency_months,
                        (SELECT MAX(t.tested_on) FROM control_tests t WHERE t.control_id = c.id) AS last_tested
                   FROM control_test_plans p JOIN controls c ON c.id = p.control_id WHERE p.tester_user_id = ?
               ORDER BY last_tested IS NOT NULL, last_tested", [$uid]),
            'docs'     => Db::all(
                "SELECT code, title, status, next_review FROM documents
                  WHERE owner_user_id = ? AND (status = 'draft' OR (status = 'active' AND next_review <= CURDATE() + INTERVAL 30 DAY))
               ORDER BY next_review", [$uid]),
            'approvals'=> Auth::can('approve') ? [
                'soa'  => Db::one("SELECT version_no, submitted_by FROM soa_versions WHERE status = 'in_review' AND submitted_by <> ?", [$uid]),
                'docs' => Db::all("SELECT code, title, version FROM documents WHERE status = 'draft' AND owner_user_id <> ?", [$uid]),
                'findings' => Db::all("SELECT f.code, f.title FROM audit_findings f WHERE f.status = 'open' AND f.type IN ('major_nc','minor_nc')
                                         AND EXISTS (SELECT 1 FROM actions a WHERE a.finding_id = f.id AND a.status = 'verified')
                                         AND NOT EXISTS (SELECT 1 FROM actions a WHERE a.finding_id = f.id AND a.status IN ('open','in_progress','done'))"),
            ] : null,
        ]);
    }],

    // ------------------------------------------------------------ Güvenlik: parola ve 2FA
    ['GET', '/me/security', static function () {
        $u = Auth::requireLogin();
        $row = Db::one('SELECT totp_enabled FROM users WHERE id = ?', [$u['id']]);
        if (!(int) $row['totp_enabled'] && empty($_SESSION['totp_setup'])) {
            $_SESSION['totp_setup'] = Totp::newSecret();
        }
        return View::render('me_security', [
            'title'   => 'Güvenlik',
            'ldap'    => ($u['auth_source'] ?? 'local') === 'ldap',
            'prefs'   => Notify::prefs((int) $u['id']),
            'enabled' => (int) $row['totp_enabled'] === 1,
            'secret'  => $_SESSION['totp_setup'] ?? null,
            'uri'     => isset($_SESSION['totp_setup']) ? Totp::uri($_SESSION['totp_setup'], $u['email']) : null,
        ]);
    }],

    ['POST', '/me/password', static function () {
        $u = Auth::requireLogin();
        guard(static function () use ($u) {
            if (($u['auth_source'] ?? 'local') === 'ldap') {
                throw new \DomainException('Dizin hesabınızın parolası kurum dizininde (Active Directory) değiştirilir.');
            }
            $row = Db::one('SELECT password_hash FROM users WHERE id = ?', [$u['id']]);
            if (!password_verify((string) ($_POST['current'] ?? ''), $row['password_hash'])) {
                throw new \DomainException('Mevcut parola hatalı.');
            }
            $new = (string) ($_POST['new'] ?? '');
            if (mb_strlen($new) < 12) {
                throw new \DomainException('Yeni parola en az 12 karakter olmalı.');
            }
            if ($new !== (string) ($_POST['confirm'] ?? '')) {
                throw new \DomainException('Yeni parolalar eşleşmiyor.');
            }
            Db::exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
            session_regenerate_id(true);
            Audit::log('user.password_change', 'user', (string) $u['id']);
            flash('ok', 'Parola değiştirildi.');
        }, '/me/security');
    }],

    ['POST', '/me/2fa/enable', static function () {
        $u = Auth::requireLogin();
        guard(static function () use ($u) {
            $secret = $_SESSION['totp_setup'] ?? throw new \DomainException('Kurulum süresi doldu, sayfayı yenileyin.');
            $step = Totp::verify($secret, post('code'));
            if ($step === null) {
                throw new \DomainException('Kod doğrulanamadı. Uygulamadaki güncel 6 haneli kodu girin.');
            }
            Db::exec('UPDATE users SET totp_secret = ?, totp_enabled = 1, totp_last_step = ? WHERE id = ?', [$secret, $step, $u['id']]);
            unset($_SESSION['totp_setup']);
            Audit::log('user.2fa_enable', 'user', (string) $u['id']);
            flash('ok', 'İki aşamalı doğrulama etkin.');
        }, '/me/security');
    }],

    ['POST', '/me/2fa/disable', static function () use ($checkPassword) {
        $u = Auth::requireLogin();
        guard(static function () use ($u, $checkPassword) {
            if (setting('require_2fa', '0') === '1' && in_array($u['role'], ['admin', 'approver'], true)) {
                throw new \DomainException('Kurum politikası gereği rolünüz için 2FA kapatılamaz.');
            }
            if (!$checkPassword($u, (string) ($_POST['current'] ?? ''))) {
                throw new \DomainException('Parola hatalı.');
            }
            Db::exec('UPDATE users SET totp_secret = NULL, totp_enabled = 0, totp_last_step = NULL WHERE id = ?', [$u['id']]);
            Audit::log('user.2fa_disable', 'user', (string) $u['id']);
            flash('ok', 'İki aşamalı doğrulama kapatıldı.');
        }, '/me/security');
    }],

    ['POST', '/me/notifications', static function () {
        $u = Auth::requireLogin();
        Notify::savePrefs((int) $u['id'], $_POST);
        flash('ok', 'Bildirim tercihleri kaydedildi.');
        redirect('/me/security');
    }],

    // ------------------------------------------------------------ Arama
    ['GET', '/search', static function () {
        Auth::require('view');
        $q = query('q');
        return View::render('search', ['title' => 'Arama', 'q' => $q, 'groups' => Search::run($q)]);
    }],

    // ------------------------------------------------------------ API anahtarları (yönetici)
    ['GET', '/settings/api', static function () {
        Auth::require('admin');
        $new = $_SESSION['new_token'] ?? null;
        unset($_SESSION['new_token']);
        return View::render('api_tokens', ['title' => 'API anahtarları', 'tokens' => Api::tokens(), 'new' => $new]);
    }],

    ['POST', '/settings/api', static function () {
        $u = Auth::require('admin');
        guard(static function () use ($u) {
            $name = post('name');
            if ($name === '') {
                throw new \DomainException('Anahtara bir ad verin (ör. RiskOps entegrasyonu).');
            }
            $_SESSION['new_token'] = Api::createToken($name, (int) $u['id']);
        }, '/settings/api');
    }],

    ['POST', '/settings/api/(?<id>\d+)/revoke', static function (string $id) {
        Auth::require('admin');
        Api::revoke((int) $id);
        flash('ok', 'Anahtar iptal edildi.');
        redirect('/settings/api');
    }],

    // ------------------------------------------------------------ REST API v1 (salt okunur)
    ['GET', '/api/v1/soa', static function () {
        Api::authenticate();
        Api::json(Api::soa());
    }],

    ['GET', '/api/v1/readiness', static function () {
        Api::authenticate();
        Api::json(Beyan\Readiness::compute());
    }],

    ['GET', '/api/v1/actions', static function () {
        Api::authenticate();
        Api::json(array_map(static fn ($a) => [
            'code' => $a['code'], 'title' => $a['title'], 'source' => $a['source'], 'priority' => $a['priority'],
            'control' => $a['control_code'], 'clause' => $a['clause_code'], 'owner' => $a['owner_name'],
            'due_date' => $a['due_date'], 'status' => $a['status'], 'overdue' => (bool) $a['overdue'],
        ], Beyan\Actions::list(['status' => query('status', 'active')])));
    }],

    ['GET', '/api/v1/risks/(?<code>(?:RISK|RSK)-\d{4}-\d{4,})/controls', static function (string $code) {
        Api::authenticate();
        Api::json(['risk' => $code, 'controls' => Api::controlsForRisk($code)]);
    }],

    ['GET', '/api/v1/risks', static function () {
        Api::authenticate();
        Api::json([
            'appetite' => Beyan\Risks::appetite(),
            'risks'    => array_map(static fn ($r) => [
                'code' => $r['code'], 'title' => $r['title'], 'owner' => $r['owner_name'], 'status' => $r['status'],
                'consequence' => $r['consequence'], 'likelihood' => (int) $r['likelihood'], 'impact' => (int) $r['impact'],
                'inherent' => (int) $r['inherent_score'], 'treatment' => $r['treatment'],
                'residual' => $r['residual_score'] === null ? null : (int) $r['residual_score'],
                'target_date' => $r['target_date'], 'next_review' => $r['next_review'], 'controls' => (int) $r['control_n'],
                'assets' => $r['asset_codes'] ? explode(', ', $r['asset_codes']) : [],
            ], Beyan\Risks::list(['status' => query('status', 'active')])),
        ]);
    }],

    ['GET', '/api/v1/assets', static function () {
        Api::authenticate();
        Api::json(array_map(static fn ($a) => [
            'code' => $a['code'], 'name' => $a['name'], 'type' => $a['asset_type'], 'owner' => $a['owner_name'],
            'classification' => $a['classification'], 'cia' => [(int) $a['conf'], (int) $a['integ'], (int) $a['avail']],
            'criticality' => (int) $a['criticality'], 'personal_data' => (bool) $a['personal_data'], 'status' => $a['status'],
            'open_risks' => (int) $a['risk_n'],
        ], Beyan\Assets::list(['status' => query('status', 'active')])));
    }],

    ['GET', '/api/v1/suppliers', static function () {
        Api::authenticate();
        Api::json(array_map(static fn ($s) => [
            'code' => $s['code'], 'name' => $s['name'], 'category' => $s['category'], 'criticality' => $s['criticality'],
            'data_access' => $s['data_access'], 'status' => $s['status'], 'last_score' => $s['last_score'] === null ? null : (int) $s['last_score'],
            'last_result' => $s['last_result'], 'next_review' => $s['next_review'], 'review_due' => (bool) $s['review_due'],
            'missing_clauses' => Beyan\Suppliers::missingClauses($s),
        ], Beyan\Suppliers::list(['status' => query('status', 'current')])));
    }],

    ['GET', '/api/v1/incidents', static function () {
        Api::authenticate();
        Api::json(array_map(static fn ($i) => [
            'code' => $i['code'], 'title' => $i['title'], 'category' => $i['category'], 'severity' => $i['severity'],
            'status' => $i['status'], 'detected_at' => $i['detected_at'], 'personal_data_breach' => (bool) $i['personal_data_breach'],
            'notify_deadline' => $i['notify_deadline'], 'authority_notified_at' => $i['authority_notified_at'],
        ], Beyan\Incidents::list(['status' => query('status', 'open')])));
    }],

    ['GET', '/api/v1/compliance/(?<code>[A-Z0-9][A-Z0-9-]{1,19})', static function (string $code) {
        Api::authenticate();
        $fw = Beyan\Frameworks::get($code) ?? Api::json(['error' => 'not_found'], 404);
        $reqs = Beyan\Frameworks::requirements((int) $fw['id']);
        Api::json([
            'framework' => ['code' => $fw['code'], 'name' => $fw['name'], 'issuer' => $fw['issuer'], 'version' => $fw['version_label']],
            'summary'   => Beyan\Frameworks::summary($reqs),
            'requirements' => array_map(static fn ($r) => [
                'ref' => $r['ref'], 'group' => $r['grp'], 'title' => $r['title'], 'state' => $r['state'], 'pct' => $r['pct'],
                'controls' => array_column($r['controls'], 'code'), 'clauses' => array_column($r['clauses'], 'code'),
                'conflicts' => $r['conflicts'],
            ], $reqs),
        ]);
    }],
];
