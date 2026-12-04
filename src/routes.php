<?php
declare(strict_types=1);

use Beyan\Audit;
use Beyan\Auth;
use Beyan\Consistency;
use Beyan\Db;
use Beyan\Evidence;
use Beyan\HttpError;
use Beyan\Riskops;
use Beyan\Soa;
use Beyan\View;

/** Kontrolü koduna göre bulur ya da 404. */
$control = static function (string $code): array {
    $c = Db::one('SELECT * FROM controls WHERE code = ?', [$code]);
    return $c ?? throw new HttpError(404, "Kontrol bulunamadı: $code");
};

/** Sürümü numarasına göre bulur ya da 404. */
$version = static function (string $no): array {
    return Soa::version((int) $no) ?? throw new HttpError(404, "SoA sürümü bulunamadı: v$no");
};

/** İş kuralı ihlallerini (tetikleyici ya da DomainException) flash mesajına çevirir. */
$guard = static function (callable $fn, string $back): never {
    try {
        $fn();
    } catch (\DomainException $e) {
        flash('error', $e->getMessage());
    } catch (\PDOException $e) {
        $msg = Db::ruleViolation($e);
        if ($msg === null) {
            throw $e;
        }
        flash('error', $msg);
    }
    redirect($back);
};

$C = '(?<code>[5-8]\.\d{1,2})';
$N = '(?<no>\d+)';
$I = '(?<id>\d+)';

return [
    // ---------------------------------------------------------------- Oturum
    ['GET', '/login', static function () {
        if (Auth::user()) {
            redirect('/');
        }
        return View::render('login', ['title' => 'Giriş'], 'layout_bare');
    }],

    ['POST', '/login', static function () {
        $r = Auth::attempt(post('email'), (string) ($_POST['password'] ?? ''));
        if ($r === 'ok') {
            redirect('/');
        }
        if ($r === 'totp') {
            redirect('/login/2fa');
        }
        flash('error', 'E-posta ya da parola hatalı.');
        redirect('/login');
    }],

    ['GET', '/login/2fa', static function () {
        if (!Auth::pendingTotp()) {
            redirect('/login');
        }
        return View::render('login_2fa', ['title' => 'İki aşamalı doğrulama'], 'layout_bare');
    }],

    ['POST', '/login/2fa', static function () {
        if (Auth::attemptTotp(post('code'))) {
            redirect('/');
        }
        flash('error', Auth::pendingTotp() ? 'Kod hatalı. Uygulamadaki güncel kodu girin.' : 'Süre doldu, yeniden giriş yapın.');
        redirect(Auth::pendingTotp() ? '/login/2fa' : '/login');
    }],

    ['POST', '/logout', static function () {
        Audit::log('logout', 'user', (string) Auth::id());
        Auth::logout();
        redirect('/login');
    }],

    // ---------------------------------------------------------------- Panel
    ['GET', '/', static function () {
        Auth::require('view');
        $v = Soa::workingVersion();
        $stats = [];
        $findings = [];
        if ($v) {
            $stats = Db::all(
                "SELECT c.theme,
                        COUNT(*) AS total,
                        SUM(e.applicable = 1) AS applicable,
                        SUM(e.applicable = 0) AS excluded,
                        SUM(e.applicable IS NULL) AS undecided,
                        SUM(e.applicable = 1 AND e.impl_status = 'implemented') AS implemented,
                        SUM(e.applicable = 1 AND e.impl_status = 'partial') AS partial,
                        SUM(e.applicable = 1 AND e.impl_status = 'not_started') AS not_started
                   FROM soa_entries e JOIN controls c ON c.id = e.control_id
                  WHERE e.soa_version_id = ?
               GROUP BY c.theme ORDER BY FIELD(c.theme, 'org','people','physical','tech')",
                [$v['id']]
            );
            $findings = Consistency::findings((int) $v['id']);
        }
        return View::render('dashboard', [
            'title'    => 'Panel',
            'version'  => $v,
            'approved' => Soa::currentApproved(),
            'stats'    => $stats,
            'findings' => $findings,
            'counts'   => Consistency::counts($findings),
            'readiness'=> \Beyan\Readiness::compute(),
            'heat'     => \Beyan\Risks::heatmap('residual'),
            'heatIn'   => \Beyan\Risks::heatmap('inherent'),
            'appetite' => \Beyan\Risks::appetite(),
            'rstats'   => \Beyan\Risks::stats(),
            'istats'   => \Beyan\Incidents::stats(),
            'sstats'   => \Beyan\Suppliers::stats(),
            'tpct'     => \Beyan\Training::matrix()['pct'],
            'ackpct'   => \Beyan\Training::ackCompliance(),
            'ttarget'  => (int) setting('training_target', '90'),
            'isms'     => Db::one(
                "SELECT (SELECT COUNT(*) FROM actions WHERE status IN ('open','in_progress')) AS actions_open,
                        (SELECT COUNT(*) FROM actions WHERE status IN ('open','in_progress') AND due_date < CURDATE()) AS actions_late,
                        (SELECT COUNT(*) FROM audit_findings WHERE status = 'open' AND type = 'major_nc') AS major_open,
                        (SELECT COUNT(*) FROM audit_findings WHERE status = 'open' AND type = 'minor_nc') AS minor_open,
                        (SELECT COUNT(*) FROM documents WHERE status = 'active' AND next_review < CURDATE()) AS docs_late,
                        (SELECT COUNT(*) FROM clause_status WHERE status = 'implemented') AS clauses_ok,
                        (SELECT COUNT(*) FROM clause_status) AS clauses_n"),
        ]);
    }],

    // ---------------------------------------------------------------- Kontroller
    ['GET', '/controls', static function () {
        Auth::require('view');
        $v = Soa::workingVersion();
        $filters = [
            'theme'  => query('theme'),
            'app'    => query('app'),
            'status' => query('status'),
            'owner'  => query('owner'),
            'q'      => query('q'),
        ];
        $rows = [];
        if ($v) {
            $where = ['e.soa_version_id = ?'];
            $p = [$v['id']];
            if (isset(THEMES[$filters['theme']])) {
                $where[] = 'c.theme = ?';
                $p[] = $filters['theme'];
            }
            match ($filters['app']) {
                '1' => $where[] = 'e.applicable = 1',
                '0' => $where[] = 'e.applicable = 0',
                'none' => $where[] = 'e.applicable IS NULL',
                default => null,
            };
            if (isset(IMPL_STATUSES[$filters['status']])) {
                $where[] = 'e.impl_status = ?';
                $p[] = $filters['status'];
            }
            if ($filters['owner'] === 'none') {
                $where[] = 'e.owner_user_id IS NULL';
            } elseif (ctype_digit($filters['owner'])) {
                $where[] = 'e.owner_user_id = ?';
                $p[] = (int) $filters['owner'];
            }
            if ($filters['q'] !== '') {
                $where[] = '(c.code LIKE ? OR c.title LIKE ? OR e.justification LIKE ?)';
                $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
                array_push($p, $like, $like, $like);
            }
            $rows = Db::all(
                'SELECT e.*, c.code, c.title, c.theme, u.name AS owner_name,
                        (SELECT COUNT(*) FROM evidence_control ec JOIN evidence ev ON ev.id = ec.evidence_id
                          WHERE ec.control_id = c.id AND ev.deleted_at IS NULL) AS evidence_count,
                        (SELECT COUNT(*) FROM ' . \Beyan\Risks::OPEN_LINKS . ' l WHERE l.control_id = c.id) AS risk_count
                   FROM soa_entries e
                   JOIN controls c ON c.id = e.control_id
              LEFT JOIN users u ON u.id = e.owner_user_id
                  WHERE ' . implode(' AND ', $where) . '
               ORDER BY c.sort_key',
                $p
            );
        }
        return View::render('controls', [
            'title'   => 'Kontroller',
            'version' => $v,
            'rows'    => $rows,
            'filters' => $filters,
            'users'   => Db::all('SELECT id, name FROM users WHERE is_active = 1 ORDER BY name'),
        ]);
    }],

    ['GET', "/controls/$C", static function (string $code) use ($control) {
        Auth::require('view');
        $c = $control($code);
        $v = Soa::workingVersion();
        $history = Db::all(
            'SELECT e.*, v.version_no, v.status AS version_status, u.name AS owner_name
               FROM soa_entries e
               JOIN soa_versions v ON v.id = e.soa_version_id
          LEFT JOIN users u ON u.id = e.owner_user_id
              WHERE e.control_id = ?
           ORDER BY v.version_no DESC',
            [$c['id']]
        );
        $linked = Evidence::forControl((int) $c['id']);
        $linkedIds = array_column($linked, 'id');
        $otherEvidence = array_filter(Evidence::all(), static fn ($e) => !in_array($e['id'], $linkedIds, true));
        return View::render('control', [
            'title'    => $c['code'] . ' ' . $c['title'],
            'c'        => $c,
            'version'  => $v,
            'entry'    => $v ? Soa::entry((int) $v['id'], (int) $c['id']) : null,
            'history'  => $history,
            'evidence' => $linked,
            'other'    => $otherEvidence,
            'risks'    => Riskops::linksFor((int) $c['id']),
            'irisks'   => \Beyan\Risks::forControl((int) $c['id']),
            'fwreqs'   => \Beyan\Frameworks::forControl((int) $c['id']),
            'incs'     => Db::all("SELECT i.code, i.title, i.severity, i.status FROM incident_controls ic JOIN incidents i ON i.id = ic.incident_id
                                    WHERE ic.control_id = ? ORDER BY i.detected_at DESC LIMIT 10", [$c['id']]),
            'users'    => Db::all("SELECT id, name FROM users WHERE is_active = 1 ORDER BY name"),
            'riskops'  => Riskops::enabled(),
            'plan'     => \Beyan\ControlTests::plan((int) $c['id']),
            'lastTest' => Db::one('SELECT tested_on, result FROM control_tests WHERE control_id = ? ORDER BY tested_on DESC, id DESC LIMIT 1', [$c['id']]),
            'docs'     => \Beyan\Documents::forControl((int) $c['id']),
            'actions'  => \Beyan\Actions::list(['control_id' => $c['id']]),
            'cfindings'=> Db::all("SELECT f.code, f.title, f.type, f.status FROM audit_findings f WHERE f.control_id = ? ORDER BY f.status = 'open' DESC, f.id DESC", [$c['id']]),
        ]);
    }],

    ['POST', "/controls/$C/entry", static function (string $code) use ($control, $guard) {
        $u = Auth::require('edit');
        $c = $control($code);
        $guard(static function () use ($c, $u) {
            $v = Soa::openVersion();
            if (!$v || $v['status'] !== 'draft') {
                throw new \DomainException('Düzenlenebilir bir taslak sürüm yok.');
            }
            Soa::saveEntry((int) $v['id'], (int) $c['id'], $_POST, (int) $u['id']);
            Audit::log('entry.update', 'control', $c['code'], ['version' => $v['version_no']]);
            flash('ok', "{$c['code']} kaydedildi.");
        }, "/controls/{$c['code']}");
    }],

    ['POST', "/controls/$C/risks", static function (string $code) use ($control, $guard) {
        $u = Auth::require('edit');
        $c = $control($code);
        $guard(static function () use ($c, $u) {
            try {
                Riskops::addLink((int) $c['id'], post('risk_code'), post('risk_title'), (int) $u['id']);
            } catch (\PDOException $e) {
                if (($e->errorInfo[1] ?? 0) === 1062) {
                    throw new \DomainException('Bu risk zaten bağlı.');
                }
                throw $e;
            } catch (\RuntimeException $e) {
                throw new \DomainException($e->getMessage());
            }
            flash('ok', 'Risk bağlandı.');
        }, "/controls/{$c['code']}");
    }],

    ['POST', "/controls/$C/risks/$I/delete", static function (string $code, string $id) use ($control) {
        Auth::require('edit');
        $c = $control($code);
        $link = Db::one('SELECT id FROM control_risk_links WHERE id = ? AND control_id = ?', [(int) $id, $c['id']]);
        if ($link) {
            Riskops::removeLink((int) $link['id']);
            flash('ok', 'Risk bağlantısı kaldırıldı.');
        }
        redirect("/controls/{$c['code']}");
    }],

    ['POST', "/controls/$C/evidence", static function (string $code) use ($control) {
        Auth::require('edit');
        $c = $control($code);
        $ev = Evidence::get((int) post('evidence_id'));
        if ($ev) {
            Evidence::link((int) $ev['id'], (int) $c['id']);
            flash('ok', 'Kanıt bağlandı.');
        }
        redirect("/controls/{$c['code']}");
    }],

    ['POST', "/controls/$C/evidence/$I/unlink", static function (string $code, string $id) use ($control) {
        Auth::require('edit');
        $c = $control($code);
        Evidence::unlink((int) $id, (int) $c['id']);
        flash('ok', 'Kanıt bağlantısı kaldırıldı.');
        redirect("/controls/{$c['code']}");
    }],

    ['POST', "/controls/$C/licensed-text", static function (string $code) use ($control) {
        Auth::require('admin');
        $c = $control($code);
        $text = post('licensed_text');
        Db::exec('UPDATE controls SET licensed_text = ? WHERE id = ?', [$text === '' ? null : $text, $c['id']]);
        Audit::log('control.licensed_text', 'control', $c['code']);
        flash('ok', 'Lisanslı metin kaydedildi.');
        redirect("/controls/{$c['code']}");
    }],

    // ---------------------------------------------------------------- SoA sürümleri
    ['GET', '/soa', static function () {
        Auth::require('view');
        $versions = Soa::versions();
        $open = Soa::openVersion();
        return View::render('soa_list', [
            'title'      => 'SoA sürümleri',
            'versions'   => $versions,
            'open'       => $open,
            'incomplete' => $open ? Soa::incompleteCount((int) $open['id']) : 0,
        ]);
    }],

    ['POST', '/soa/new', static function () use ($guard) {
        $u = Auth::require('edit');
        $guard(static function () use ($u) {
            if (Soa::openVersion()) {
                throw new \DomainException('Zaten açık bir sürüm var. Aynı anda yalnızca bir taslak olabilir.');
            }
            $no = Soa::createDraft((int) $u['id']);
            flash('ok', "v$no taslağı açıldı.");
        }, '/soa');
    }],

    ['POST', "/soa/$N/scope", static function (string $no) use ($version, $guard) {
        Auth::require('edit');
        $v = $version($no);
        $guard(static function () use ($v) {
            $scope = post('scope_text');
            if ($scope === '') {
                throw new \DomainException('Kapsam metni boş olamaz.');
            }
            Soa::updateScope((int) $v['id'], $scope);
            flash('ok', 'Kapsam güncellendi.');
        }, '/soa');
    }],

    ['POST', "/soa/$N/submit", static function (string $no) use ($version, $guard) {
        $u = Auth::require('edit');
        $v = $version($no);
        $guard(static function () use ($v, $u) {
            Soa::submit($v, (int) $u['id']);
            \Beyan\Notify::safely(static fn () => \Beyan\Notify::soaSubmitted((int) $v['version_no'], (int) $u['id']));
            flash('ok', "v{$v['version_no']} onaya sunuldu.");
        }, '/soa');
    }],

    ['POST', "/soa/$N/reject", static function (string $no) use ($version, $guard) {
        Auth::require('approve');
        $v = $version($no);
        $guard(static function () use ($v) {
            $note = post('review_note');
            if ($note === '') {
                throw new \DomainException('Ret gerekçesi yazılmalı.');
            }
            Soa::reject($v, mb_substr($note, 0, 1000));
            flash('ok', "v{$v['version_no']} taslağa geri gönderildi.");
        }, '/soa');
    }],

    ['POST', "/soa/$N/approve", static function (string $no) use ($version, $guard) {
        $u = Auth::require('approve');
        $v = $version($no);
        $guard(static function () use ($v, $u) {
            $hash = Soa::approve($v, (int) $u['id']);
            flash('ok', "v{$v['version_no']} onaylandı. SHA-256: " . substr($hash, 0, 16) . '…');
        }, '/soa');
    }],

    ['POST', "/soa/$N/delete", static function (string $no) use ($version, $guard) {
        Auth::require('edit');
        $v = $version($no);
        $guard(static function () use ($v) {
            Soa::deleteDraft($v);
            flash('ok', "v{$v['version_no']} taslağı silindi.");
        }, '/soa');
    }],

    ['GET', "/soa/$N", static function (string $no) use ($version) {
        Auth::require('view');
        $v = $version($no);
        $approver = $v['approved_by'] ? Db::one('SELECT name FROM users WHERE id = ?', [$v['approved_by']]) : null;
        return View::render('soa_print', [
            'title'    => "Uygulanabilirlik Bildirgesi v{$v['version_no']}",
            'v'        => $v,
            'entries'  => Soa::entries((int) $v['id']),
            'approver' => $approver['name'] ?? null,
        ], 'layout_print');
    }],

    ['GET', "/soa/$N/verify", static function (string $no) use ($version) {
        Auth::require('view');
        $v = $version($no);
        $now = Soa::contentHash((int) $v['id']);
        return View::render('soa_verify', [
            'title'  => "v{$v['version_no']} doğrulama",
            'v'      => $v,
            'actual' => $now,
            'match'  => $v['content_sha256'] !== null && hash_equals($v['content_sha256'], $now),
        ]);
    }],

    ['GET', "/soa/$N/json", static function (string $no) use ($version) {
        Auth::require('view');
        $v = $version($no);
        Audit::log('soa.export_json', 'soa_version', (string) $v['version_no']);
        header('Content-Type: application/json; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"beyan-soa-v{$v['version_no']}.json\"");
        // Dosyanın SHA-256 özeti onay özetine birebir eşittir:
        //   sha256sum beyan-soa-vN.json
        echo Soa::canonicalContent((int) $v['id']);
        exit;
    }],

    ['GET', '/soa/diff', static function () {
        Auth::require('view');
        $versions = Soa::versions();
        $a = Soa::version((int) query('a'));
        $b = Soa::version((int) query('b'));
        if ((!$a || !$b) && count($versions) >= 2) {
            $b = $versions[0];
            $a = $versions[1];
        }
        return View::render('soa_diff', [
            'title'    => 'Sürüm karşılaştırma',
            'versions' => $versions,
            'a'        => $a,
            'b'        => $b,
            'changes'  => ($a && $b) ? Soa::diff((int) $a['id'], (int) $b['id']) : [],
        ]);
    }],

    // ---------------------------------------------------------------- Kanıtlar
    ['GET', '/evidence', static function () {
        Auth::require('view');
        return View::render('evidence', [
            'title'    => 'Kanıt kütüphanesi',
            'items'    => Evidence::all(),
            'controls' => Db::all('SELECT id, code, title FROM controls ORDER BY sort_key'),
            'exts'     => Evidence::allowedExtensions(),
        ]);
    }],

    ['POST', '/evidence', static function () use ($guard) {
        $u = Auth::require('edit');
        $back = post('back') !== '' && preg_match('#^/controls/[5-8]\.\d{1,2}$#', post('back')) ? post('back') : '/evidence';
        $guard(static function () use ($u) {
            $controls = $_POST['controls'] ?? [];
            Evidence::store(
                $_FILES['file'] ?? [],
                post('title'),
                post('valid_until') ?: null,
                is_array($controls) ? $controls : [$controls],
                (int) $u['id']
            );
            flash('ok', 'Kanıt yüklendi.');
        }, $back);
    }],

    ['GET', "/evidence/$I/download", static function (string $id) {
        Auth::require('view');
        $ev = Evidence::get((int) $id) ?? throw new HttpError(404);
        Evidence::send($ev);
    }],

    ['POST', "/evidence/$I/delete", static function (string $id) {
        Auth::require('edit');
        Evidence::softDelete((int) $id);
        flash('ok', 'Kanıt kaldırıldı (kayıt denetim için saklanıyor).');
        redirect('/evidence');
    }],

    // ---------------------------------------------------------------- Yönetim
    ['GET', '/audit', static function () {
        Auth::require('admin');
        $page = max(1, (int) query('page', '1'));
        $per = 100;
        $rows = Db::all(
            'SELECT a.*, u.name AS user_name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id
           ORDER BY a.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per)
        );
        return View::render('audit', [
            'title' => 'Denetim izi',
            'rows'  => $rows,
            'page'  => $page,
            'more'  => count($rows) === $per,
        ]);
    }],

    ['GET', '/users', static function () {
        Auth::require('admin');
        return View::render('users', [
            'title' => 'Kullanıcılar',
            'users' => Db::all('SELECT id, email, name, role, is_active, last_login_at, auth_source FROM users ORDER BY name'),
            'ldap'  => \Beyan\Ldap::enabled(),
        ]);
    }],

    ['POST', '/users', static function () use ($guard) {
        Auth::require('admin');
        $guard(static function () {
            $email = mb_strtolower(post('email'));
            $name = post('name');
            $role = post('role');
            $pass = (string) ($_POST['password'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || !isset(ROLES[$role])) {
                throw new \DomainException('Geçerli e-posta, ad ve rol girin.');
            }
            if (mb_strlen($pass) < 12) {
                throw new \DomainException('Parola en az 12 karakter olmalı.');
            }
            if (Db::value('SELECT 1 FROM users WHERE email = ?', [$email])) {
                throw new \DomainException('Bu e-posta zaten kayıtlı.');
            }
            $id = Db::insert('INSERT INTO users (email, name, role, password_hash) VALUES (?, ?, ?, ?)',
                [$email, $name, $role, password_hash($pass, PASSWORD_DEFAULT)]);
            Audit::log('user.create', 'user', (string) $id, ['email' => $email, 'role' => $role]);
            flash('ok', "$name eklendi.");
        }, '/users');
    }],

    ['POST', "/users/$I", static function (string $id) use ($guard) {
        $me = Auth::require('admin');
        $guard(static function () use ($id, $me) {
            $target = Db::one('SELECT * FROM users WHERE id = ?', [(int) $id]) ?? throw new HttpError(404);
            $role = post('role');
            $active = post('is_active') === '1' ? 1 : 0;
            if ((int) $target['id'] === (int) $me['id'] && ($role !== 'admin' || !$active)) {
                throw new \DomainException('Kendi yönetici yetkinizi kaldıramazsınız.');
            }
            if (!isset(ROLES[$role])) {
                throw new \DomainException('Geçersiz rol.');
            }
            if ($target['auth_source'] === 'ldap' && $role !== $target['role']) {
                throw new \DomainException('Dizin hesabının rolü dizin gruplarından gelir; rolü grup üyeliğiyle değiştirin.');
            }
            Db::exec('UPDATE users SET role = ?, is_active = ? WHERE id = ?', [$role, $active, $target['id']]);
            $pass = (string) ($_POST['password'] ?? '');
            if ($pass !== '' && $target['auth_source'] === 'ldap') {
                throw new \DomainException('Dizin hesabının parolası dizinde değiştirilir.');
            }
            if ($pass !== '') {
                if (mb_strlen($pass) < 12) {
                    throw new \DomainException('Parola en az 12 karakter olmalı.');
                }
                Db::exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $target['id']]);
            }
            Audit::log('user.update', 'user', (string) $target['id'], ['role' => $role, 'active' => $active, 'password_reset' => $pass !== '']);
            flash('ok', "{$target['name']} güncellendi.");
        }, '/users');
    }],

    ['GET', '/settings', static function () {
        Auth::require('admin');
        return View::render('settings', [
            'title'   => 'Ayarlar',
            'riskops' => Riskops::enabled(),
        ]);
    }],

    ['POST', '/settings', static function () use ($guard) {
        Auth::require('admin');
        $guard(static function () {
            $org = mb_substr(post('org_name'), 0, 200);
            $days = post('evidence_warn_days');
            if ($org === '' || !ctype_digit($days) || (int) $days > 365) {
                throw new \DomainException('Kurum adı boş olamaz; uyarı süresi 0–365 gün olmalı.');
            }
            $twofa = post('require_2fa') === '1' ? '1' : '0';
            $appetite = post('risk_appetite');
            $target = post('training_target');
            if (!ctype_digit($appetite) || (int) $appetite < 1 || (int) $appetite > 25) {
                throw new \DomainException('Risk iştahı 1–25 arasında bir puan olmalı.');
            }
            if (!ctype_digit($target) || (int) $target > 100) {
                throw new \DomainException('Eğitim hedefi 0–100 arasında olmalı.');
            }
            Db::exec('REPLACE INTO settings (k, v) VALUES (?, ?), (?, ?), (?, ?), (?, ?), (?, ?)',
                ['org_name', $org, 'evidence_warn_days', $days, 'require_2fa', $twofa, 'risk_appetite', $appetite, 'training_target', $target]);
            settings_reset();
            Audit::log('settings.update', 'settings', null, ['org_name' => $org, 'evidence_warn_days' => $days, 'require_2fa' => $twofa,
                'risk_appetite' => $appetite, 'training_target' => $target]);
            flash('ok', 'Ayarlar kaydedildi.');
        }, '/settings');
    }],

    // İlk kurulum sihirbazı: kurum adı, risk iştahı, takip süreleri, iki adımlı doğrulama.
    ['GET', '/setup', static function () {
        Auth::require('admin');
        return View::render('setup', ['title' => 'İlk kurulum']);
    }],

    ['POST', '/setup', static function () use ($guard) {
        Auth::require('admin');
        $guard(static function () {
            $org = trim(mb_substr(post('org_name'), 0, 200));
            if ($org === '' || $org === 'Kurum Adı') {
                throw new \DomainException('Kurumunuzun adını yazın.');
            }
            $appetite = post('risk_appetite') === 'custom' ? post('risk_appetite_custom') : post('risk_appetite');
            if (!ctype_digit($appetite) || (int) $appetite < 1 || (int) $appetite > 25) {
                throw new \DomainException('Risk iştahı 1–25 arasında bir puan olmalı.');
            }
            $days = post('evidence_warn_days');
            if (!ctype_digit($days) || (int) $days > 365) {
                throw new \DomainException('Kanıt uyarı süresi 0–365 gün olmalı.');
            }
            $target = post('training_target');
            if (!ctype_digit($target) || (int) $target > 100) {
                throw new \DomainException('Eğitim hedefi 0–100 arasında olmalı.');
            }
            $vals = ['org_name' => $org, 'risk_appetite' => $appetite, 'evidence_warn_days' => $days, 'training_target' => $target,
                     'require_2fa' => post('require_2fa') === '1' ? '1' : '0', 'setup_done' => '1'];
            foreach ($vals as $k => $v) {
                Db::exec('REPLACE INTO settings (k, v) VALUES (?, ?)', [$k, $v]);
            }
            settings_reset();
            Audit::log('settings.setup', 'settings', null, $vals);
            flash('ok', 'Kurulum tamamlandı. Şimdi Ek A kontrollerinden başlayın: her biri kurumunuzda uygulanıyor mu, seçin.');
            redirect('/controls');
        }, '/setup');
    }],

    ['POST', '/riskops/sync', static function () {
        Auth::require('admin');
        if (!Riskops::enabled()) {
            flash('error', 'RiskOps bağlantısı yapılandırılmamış.');
            redirect('/settings');
        }
        $r = Riskops::syncAll();
        flash($r['errors'] ? 'error' : 'ok',
            "{$r['synced']} risk güncellendi." . ($r['errors'] ? ' Hatalar: ' . implode('; ', $r['errors']) : ''));
        redirect('/settings');
    }],
];
