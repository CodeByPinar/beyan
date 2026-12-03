<?php
declare(strict_types=1);

namespace Beyan;

/**
 * Dizin (LDAP / Active Directory) ile oturum açma.
 *
 *   'ldap' => [
 *       'enabled'       => true,
 *       'uri'           => 'ldaps://dc1.kurum.local',     // birden çok: boşlukla ayır
 *       'starttls'      => false,                         // ldap:// + StartTLS için true
 *       'ca_file'       => '/etc/ssl/certs/kurum-ca.pem', // boşsa sistem deposu
 *       'base_dn'       => 'DC=kurum,DC=local',
 *       'bind_dn'       => 'CN=svc-beyan,OU=Servis,DC=kurum,DC=local',
 *       'bind_password' => '...',
 *       'user_filter'   => '(&(objectClass=user)(|(sAMAccountName={u})(userPrincipalName={u})(mail={u})))',
 *       'attr_email'    => 'mail',
 *       'attr_name'     => 'displayName',
 *       'nested_groups' => true,   // AD: LDAP_MATCHING_RULE_IN_CHAIN ile iç içe grup
 *       'role_map'      => [       // grup DN → rol; ilk eşleşen değil, en yetkili kazanır
 *           'CN=Beyan-Yonetici,OU=Gruplar,DC=kurum,DC=local' => 'admin',
 *           'CN=Beyan-Onay,OU=Gruplar,DC=kurum,DC=local'     => 'approver',
 *           'CN=Beyan-Duzenle,OU=Gruplar,DC=kurum,DC=local'  => 'editor',
 *           'CN=Beyan-Izle,OU=Gruplar,DC=kurum,DC=local'     => 'viewer',
 *       ],
 *   ],
 *
 * Kurallar:
 *  - Boş parola ile bağlanma reddedilir (LDAP'ta anonim bağlanma "başarılı" sayılır).
 *  - Filtreye giren kullanıcı adı ldap_escape ile kaçırılır.
 *  - Hiçbir grubu role eşlenmeyen kullanıcı içeri alınmaz.
 *  - Yerel hesaplar (auth_source = local) her zaman yerel parola ile girer: dizin
 *    erişilemezse "cam kırma" yönetici hesabı çalışır.
 *  - Dizin hesabının rolü ve adı her girişte dizinden eşitlenir; 2FA açıksa yine sorulur.
 */
interface Directory
{
    /**
     * Kimlik doğrular. Başarılıysa ['dn','email','name','groups'=>string[]], değilse null.
     * Dizine ulaşılamıyorsa \RuntimeException.
     */
    public function authenticate(string $username, string $password): ?array;

    /** Servis hesabıyla bağlanıp bağlanamadığını sınar; tanılama için. */
    public function probe(): array;
}

final class Ldap
{
    private const RANK = ['viewer' => 1, 'editor' => 2, 'approver' => 3, 'admin' => 4];

    private static ?Directory $directory = null;

    public static function enabled(): bool
    {
        return (bool) Config::get('ldap.enabled', false);
    }

    /** Testler sahte dizin verebilir. */
    public static function use(?Directory $d): void
    {
        self::$directory = $d;
    }

    public static function directory(): Directory
    {
        if (self::$directory === null) {
            self::$directory = new LdapDirectory((array) Config::get('ldap', []));
        }
        return self::$directory;
    }

    /** Grup listesinden en yetkili eşleşen rol; eşleşme yoksa null. Karşılaştırma büyük/küçük harf duyarsız. */
    public static function roleFor(array $groups): ?string
    {
        $map = [];
        foreach ((array) Config::get('ldap.role_map', []) as $dn => $role) {
            if (isset(self::RANK[$role])) {
                $map[self::normDn((string) $dn)] = $role;
            }
        }
        $best = null;
        foreach ($groups as $g) {
            $role = $map[self::normDn((string) $g)] ?? null;
            if ($role !== null && ($best === null || self::RANK[$role] > self::RANK[$best])) {
                $best = $role;
            }
        }
        return $best;
    }

    private static function normDn(string $dn): string
    {
        return mb_strtolower(preg_replace('/\s*,\s*/', ',', trim($dn)));
    }

    /**
     * Dizinden doğrula, kullanıcıyı oluştur ya da eşitle. Dönüş: users satırı ya da null.
     * Yerel hesapla aynı e-postaya sahip dizin kullanıcısı yerel hesabı ele geçiremez.
     */
    public static function login(string $username, string $password): ?array
    {
        if (!self::enabled() || $password === '' || trim($username) === '') {
            return null;
        }
        $entry = self::directory()->authenticate(trim($username), $password);
        if ($entry === null) {
            return null;
        }
        $email = mb_strtolower(trim((string) ($entry['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Audit::log('ldap.denied', 'user', $username, 'Dizin kaydında geçerli e-posta yok');
            return null;
        }
        $role = self::roleFor((array) ($entry['groups'] ?? []));
        if ($role === null) {
            Audit::log('ldap.denied', 'user', $email, 'Hiçbir grup role eşlenmedi');
            return null;
        }
        $name = mb_substr(trim((string) ($entry['name'] ?? '')) ?: $email, 0, 120);
        $dn = mb_substr((string) ($entry['dn'] ?? ''), 0, 500);

        $user = Db::one('SELECT * FROM users WHERE email = ?', [$email]);
        if ($user !== null && $user['auth_source'] !== 'ldap') {
            Audit::log('ldap.denied', 'user', (string) $user['id'], 'Aynı e-postalı yerel hesap var');
            return null;
        }
        if ($user === null) {
            // Dizin kullanıcısının yerel parolası yok: kullanılamaz rastgele özet.
            $id = Db::insert(
                "INSERT INTO users (email, name, password_hash, role, auth_source, ldap_dn) VALUES (?, ?, ?, ?, 'ldap', ?)",
                [$email, $name, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $role, $dn]
            );
            Audit::log('ldap.provision', 'user', (string) $id, "$email → $role");
            Training::linkUser($id, $email);
        } else {
            if ((int) $user['is_active'] !== 1) {
                return null; // Beyan'da devre dışı bırakılan hesap dizinden geri açılamaz.
            }
            $id = (int) $user['id'];
            if ($user['role'] !== $role || $user['name'] !== $name || (string) $user['ldap_dn'] !== $dn) {
                Db::exec('UPDATE users SET role = ?, name = ?, ldap_dn = ? WHERE id = ?', [$role, $name, $dn, $id]);
                if ($user['role'] !== $role) {
                    Audit::log('ldap.role_sync', 'user', (string) $id, "{$user['role']} → $role");
                }
            }
        }
        return Db::one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    public static function status(): array
    {
        return [
            'enabled'    => self::enabled(),
            'extension'  => extension_loaded('ldap'),
            'uri'        => (string) Config::get('ldap.uri', ''),
            'base_dn'    => (string) Config::get('ldap.base_dn', ''),
            'starttls'   => (bool) Config::get('ldap.starttls', false),
            'role_map'   => (array) Config::get('ldap.role_map', []),
            'users'      => (int) Db::value("SELECT COUNT(*) FROM users WHERE auth_source = 'ldap'"),
            'active'     => (int) Db::value("SELECT COUNT(*) FROM users WHERE auth_source = 'ldap' AND is_active = 1"),
        ];
    }
}

/** ext-ldap ile gerçek dizin. */
final class LdapDirectory implements Directory
{
    public function __construct(private array $cfg)
    {
    }

    /** @return \LDAP\Connection */
    private function connect()
    {
        if (!extension_loaded('ldap')) {
            throw new \RuntimeException('PHP ldap eklentisi kurulu değil (php8.3-ldap).');
        }
        $uri = trim((string) ($this->cfg['uri'] ?? ''));
        if ($uri === '') {
            throw new \RuntimeException('ldap.uri tanımlı değil.');
        }
        $starttls = (bool) ($this->cfg['starttls'] ?? false);
        if (!str_starts_with($uri, 'ldaps://') && !$starttls) {
            throw new \RuntimeException('Parolalar düz metin gönderilmez: ldaps:// kullanın ya da starttls açın.');
        }
        if (!empty($this->cfg['ca_file'])) {
            ldap_set_option(null, LDAP_OPT_X_TLS_CACERTFILE, (string) $this->cfg['ca_file']);
        }
        ldap_set_option(null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_DEMAND);
        $c = @ldap_connect($uri);
        if ($c === false) {
            throw new \RuntimeException('Geçersiz LDAP adresi.');
        }
        ldap_set_option($c, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($c, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($c, LDAP_OPT_NETWORK_TIMEOUT, (int) ($this->cfg['timeout'] ?? 5));
        if ($starttls && !str_starts_with($uri, 'ldaps://') && !@ldap_start_tls($c)) {
            throw new \RuntimeException('StartTLS başarısız: ' . ldap_error($c));
        }
        return $c;
    }

    private function serviceBind($c): void
    {
        $dn = (string) ($this->cfg['bind_dn'] ?? '');
        $pw = (string) ($this->cfg['bind_password'] ?? '');
        if ($dn === '' || $pw === '') {
            throw new \RuntimeException('Servis hesabı (bind_dn / bind_password) tanımlı değil.');
        }
        if (!@ldap_bind($c, $dn, $pw)) {
            throw new \RuntimeException('Servis hesabı bağlanamadı: ' . ldap_error($c));
        }
    }

    public function authenticate(string $username, string $password): ?array
    {
        if ($password === '') {
            return null; // anonim bağlanmayı başarı sanmamak için
        }
        $c = $this->connect();
        try {
            $this->serviceBind($c);
            $base = (string) ($this->cfg['base_dn'] ?? '');
            $attrEmail = (string) ($this->cfg['attr_email'] ?? 'mail');
            $attrName = (string) ($this->cfg['attr_name'] ?? 'displayName');
            $tpl = (string) ($this->cfg['user_filter'] ?? '(&(objectClass=user)(|(sAMAccountName={u})(userPrincipalName={u})(mail={u})))');
            $filter = str_replace('{u}', ldap_escape($username, '', LDAP_ESCAPE_FILTER), $tpl);
            $sr = @ldap_search($c, $base, $filter, [$attrEmail, $attrName, 'memberOf'], 0, 2);
            if ($sr === false) {
                throw new \RuntimeException('Dizin araması başarısız: ' . ldap_error($c));
            }
            $entries = ldap_get_entries($c, $sr);
            if (($entries['count'] ?? 0) !== 1) {
                return null; // yok ya da belirsiz
            }
            $e = $entries[0];
            $dn = (string) $e['dn'];
            if (!@ldap_bind($c, $dn, $password)) {
                return null;
            }
            // Gruplar servis hesabıyla okunur (kullanıcının okuma yetkisi kısıtlı olabilir).
            $this->serviceBind($c);
            $groups = [];
            if (!empty($this->cfg['nested_groups'])) {
                $gf = '(member:1.2.840.113556.1.4.1941:=' . ldap_escape($dn, '', LDAP_ESCAPE_FILTER) . ')';
                $gs = @ldap_search($c, $base, $gf, ['dn']);
                if ($gs !== false) {
                    $ge = ldap_get_entries($c, $gs);
                    for ($i = 0; $i < ($ge['count'] ?? 0); $i++) {
                        $groups[] = (string) $ge[$i]['dn'];
                    }
                }
            }
            $mo = $e['memberof'] ?? ['count' => 0];
            for ($i = 0; $i < ($mo['count'] ?? 0); $i++) {
                $groups[] = (string) $mo[$i];
            }
            $la = strtolower($attrEmail);
            $ln = strtolower($attrName);
            return [
                'dn'     => $dn,
                'email'  => (string) ($e[$la][0] ?? ''),
                'name'   => (string) ($e[$ln][0] ?? ''),
                'groups' => array_values(array_unique($groups)),
            ];
        } finally {
            @ldap_unbind($c);
        }
    }

    public function probe(): array
    {
        $t = microtime(true);
        $c = $this->connect();
        try {
            $this->serviceBind($c);
            return ['ok' => true, 'ms' => (int) round((microtime(true) - $t) * 1000)];
        } finally {
            @ldap_unbind($c);
        }
    }
}

/** Testler için bellekte dizin. */
final class FakeDirectory implements Directory
{
    /** @param array<string, array{password:string,dn:string,email:string,name:string,groups:string[]}> $users */
    public function __construct(private array $users, private bool $down = false)
    {
    }

    public function authenticate(string $username, string $password): ?array
    {
        if ($this->down) {
            throw new \RuntimeException('Dizine ulaşılamadı.');
        }
        if ($password === '') {
            return null;
        }
        $u = $this->users[mb_strtolower($username)] ?? null;
        if ($u === null || !hash_equals($u['password'], $password)) {
            return null;
        }
        unset($u['password']);
        return $u;
    }

    public function probe(): array
    {
        if ($this->down) {
            throw new \RuntimeException('Dizine ulaşılamadı.');
        }
        return ['ok' => true, 'ms' => 0];
    }
}
