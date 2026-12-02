<?php
// Beyan yapılandırması.
// Sunucuda bu dosya /etc/beyan/config.php olarak durur (depoda DEĞİL),
// sahibi root:beyan, izinleri 640. Farklı bir yol için BEYAN_CONFIG
// ortam değişkenini kullanın.

return [
    // Uygulamanın kullandığı hesap: yalnızca SELECT/INSERT/UPDATE/DELETE.
    'db' => [
        'dsn'  => 'mysql:host=localhost;dbname=beyan;charset=utf8mb4',
        'user' => 'beyan_app',
        'pass' => 'DEGISTIR',
    ],

    // Yalnızca bin/migrate.php kullanır: tablo ve tetikleyici oluşturabilir.
    'db_migrate' => [
        'dsn'  => 'mysql:host=localhost;dbname=beyan;charset=utf8mb4',
        'user' => 'beyan_migrate',
        'pass' => 'DEGISTIR',
    ],

    // Kanıt dosyaları: web kökünün DIŞINDA olmalı.
    'evidence_dir' => '/var/lib/beyan/evidence',
    'max_upload_bytes' => 20 * 1024 * 1024,

    // HTTPS arkasında true olmalı (oturum çerezi yalnızca HTTPS ile gider).
    'secure_cookies' => true,

    // Hata ayrıntılarını ekrana bas. Üretimde false.
    'debug' => false,

    // İsteğe bağlı RiskOps bağlantısı. Boşsa risk kodları elle girilir
    // ve açık kabul edilir. Beklenen yanıt için README > RiskOps.
    'riskops' => [
        'url'   => '',          // ör. https://riskops.kurum.local
        'token' => '',
    ],

    // Kanıt süresi uyarıları için e-posta (boşsa yalnızca günlüğe yazılır).
    'notify_email' => '',
];
