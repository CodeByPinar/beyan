<?php
declare(strict_types=1);

namespace Beyan;

final class Auth
{
    private const MAX_FAILS = 5;
    private const WINDOW_MINUTES = 15;

    /** Rol → yetenekler. Yönetici her şeyi yapar. */
    private const ABILITIES = [
        'view'    => ['admin', 'editor', 'approver', 'viewer'],
        'edit'    => ['admin', 'editor'],
        'approve' => ['admin', 'approver'],
        'admin'   => ['admin'],
    ];

    private static ?array $user = null;

    public static function startSession(): void
    {
        session_name('beyan_sid');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => (bool) Config::get('secure_cookies', true),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        session_start();

        // 8 saat hareketsizlikten sonra oturum düşer.
        if (isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > 8 * 3600) {
            self::logout();
            session_start();
        }
        $_SESSION['last_seen'] = time();
    }

    public static function attempt(string $email, string $password): bool
    {
        $email = mb_strtolower(trim($email));
        $ip = client_ip();

        $fails = (int) Db::value(
            'SELECT COUNT(*) FROM login_attempts
              WHERE success = 0 AND (email = ? OR ip = ?)
                AND created_at > NOW() - INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE',
            [$email, $ip]
        );
        if ($fails >= self::MAX_FAILS) {
            throw new HttpError(429);
        }

        $user = Db::one('SELECT * FROM users WHERE email = ? AND is_active = 1', [$email]);
        // Kullanıcı yoksa da hash doğrulaması yap: yanıt süresi e-postanın
        // var olup olmadığını ele vermesin.
        $hash = $user['password_hash'] ?? password_hash(random_bytes(16), PASSWORD_DEFAULT);
        $ok = password_verify($password, $hash) && $user !== null;

        Db::exec('INSERT INTO login_attempts (email, ip, success) VALUES (?, ?, ?)', [$email, $ip, (int) $ok]);
        if (!$ok) {
            return false;
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            Db::exec('UPDATE users SET password_hash = ? WHERE id = ?',
                [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }

        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $user['id'];
        Db::exec('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
        Audit::log('login', 'user', (string) $user['id']);
        return true;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        self::$user = null;
    }

    public static function user(): ?array
    {
        if (self::$user === null && isset($_SESSION['uid'])) {
            self::$user = Db::one('SELECT id, email, name, role FROM users WHERE id = ? AND is_active = 1',
                [$_SESSION['uid']]);
            if (self::$user === null) {
                unset($_SESSION['uid']);
            }
        }
        return self::$user;
    }

    public static function id(): ?int
    {
        return isset(self::user()['id']) ? (int) self::user()['id'] : null;
    }

    public static function can(string $ability): bool
    {
        $u = self::user();
        return $u !== null && in_array($u['role'], self::ABILITIES[$ability] ?? [], true);
    }

    public static function require(string $ability): array
    {
        $u = self::user();
        if ($u === null) {
            redirect('/login');
        }
        if (!self::can($ability)) {
            throw new HttpError(403);
        }
        return $u;
    }

    /** CLI ve testler için: oturum açmadan belirli bir kullanıcıyı etkin yap. */
    public static function actAs(?array $user): void
    {
        self::$user = $user;
    }
}
