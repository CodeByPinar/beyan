<?php
// Test yapılandırması. Ortam değişkenleriyle ezilebilir (CI).
$host = getenv('BEYAN_TEST_DB_HOST') ?: '127.0.0.1';
$port = getenv('BEYAN_TEST_DB_PORT') ?: '3306';
$dsn = "mysql:host=$host;port=$port;dbname=beyan_test;charset=utf8mb4";

return [
    'db'         => ['dsn' => $dsn, 'user' => 'beyan_test_app', 'pass' => getenv('BEYAN_TEST_APP_PASS') ?: 'app-test-pass'],
    'db_migrate' => ['dsn' => $dsn, 'user' => 'beyan_test_migrate', 'pass' => getenv('BEYAN_TEST_MIGRATE_PASS') ?: 'migrate-test-pass'],
    'evidence_dir' => sys_get_temp_dir() . '/beyan-test-evidence',
    'secure_cookies' => false,
    'debug' => true,
    'riskops' => ['url' => '', 'token' => ''],
];
