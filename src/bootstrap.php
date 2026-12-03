<?php
declare(strict_types=1);

const BEYAN_VERSION = '0.3.0';
const BEYAN_ROOT = __DIR__ . '/..';

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Beyan\\')) {
        // Aynı dosyada duran yardımcı sınıflar.
        $short = substr($class, 6);
        $short = ['Smtp' => 'Mailer', 'Directory' => 'Ldap', 'LdapDirectory' => 'Ldap', 'FakeDirectory' => 'Ldap'][$short] ?? $short;
        $file = __DIR__ . '/' . str_replace('\\', '/', $short) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require __DIR__ . '/helpers.php';

date_default_timezone_set('Europe/Istanbul');
mb_internal_encoding('UTF-8');

Beyan\Config::load();
