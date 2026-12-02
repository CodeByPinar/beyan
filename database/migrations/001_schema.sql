-- Beyan — ISO/IEC 27001:2022 Uygulanabilirlik Bildirgesi (SoA) yöneticisi
-- Şema. MariaDB 10.11+ (Ubuntu 24.04 deposundaki sürüm).
--
-- Temel ilke: ONAYLANMIŞ BİR SoA DEĞİŞTİRİLEMEZ. Bu kural uygulama
-- kodunda değil, 002_triggers.sql içindeki tetikleyicilerde yaşar.
-- Uygulamanın veritabanı hesabının TRIGGER/DROP yetkisi yoktur
-- (deploy/mariadb/users.sql), yani uygulama ele geçirilse bile
-- onaylı bir bildirge sessizce değiştirilemez.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS schema_migrations (
    name        VARCHAR(100) NOT NULL PRIMARY KEY,
    applied_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE users (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email          VARCHAR(190) NOT NULL UNIQUE,
    name           VARCHAR(120) NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,
    role           ENUM('admin','editor','approver','viewer') NOT NULL DEFAULT 'viewer',
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at  DATETIME     NULL
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(190) NOT NULL,
    ip          VARCHAR(45)  NOT NULL,
    success     TINYINT(1)   NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_login_recent (email, created_at),
    KEY idx_login_ip (ip, created_at)
) ENGINE=InnoDB;

CREATE TABLE settings (
    k  VARCHAR(64)  NOT NULL PRIMARY KEY,
    v  VARCHAR(500) NOT NULL
) ENGINE=InnoDB;

-- Ek A kontrolleri. YALNIZCA numara ve projenin kendi kısa Türkçe
-- başlığı depoda bulunur. Standardın resmî metni telifli olduğu için
-- licensed_text alanı boş gelir; standardı satın almış kurum kendi
-- kurulumunda doldurabilir.
CREATE TABLE controls (
    id             SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code           VARCHAR(8)   NOT NULL UNIQUE,
    theme          ENUM('org','people','physical','tech') NOT NULL,
    sort_key       SMALLINT UNSIGNED NOT NULL,
    title          VARCHAR(200) NOT NULL,
    licensed_text  TEXT NULL,
    KEY idx_controls_sort (sort_key)
) ENGINE=InnoDB;

CREATE TABLE soa_versions (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    version_no      INT UNSIGNED NOT NULL UNIQUE,
    status          ENUM('draft','in_review','approved','superseded') NOT NULL DEFAULT 'draft',
    scope_text      TEXT NOT NULL,
    based_on_id     INT UNSIGNED NULL,
    created_by      INT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    submitted_by    INT UNSIGNED NULL,
    submitted_at    DATETIME NULL,
    approved_by     INT UNSIGNED NULL,
    approved_at     DATETIME NULL,
    content_sha256  CHAR(64) NULL,
    review_note     VARCHAR(1000) NULL,
    -- Aynı anda en fazla BİR açık (taslak ya da incelemede) sürüm olabilir.
    -- NULL değerler UNIQUE kısıtında çakışmaz; açık sürümler 1 değerini alır.
    open_flag       TINYINT AS (IF(status IN ('draft','in_review'), 1, NULL)) PERSISTENT,
    UNIQUE KEY uq_one_open_version (open_flag),
    CONSTRAINT fk_soa_based_on  FOREIGN KEY (based_on_id)  REFERENCES soa_versions(id),
    CONSTRAINT fk_soa_created   FOREIGN KEY (created_by)   REFERENCES users(id),
    CONSTRAINT fk_soa_submitted FOREIGN KEY (submitted_by) REFERENCES users(id),
    CONSTRAINT fk_soa_approved  FOREIGN KEY (approved_by)  REFERENCES users(id),
    CONSTRAINT chk_soa_approved_fields CHECK (
        status NOT IN ('approved','superseded')
        OR (approved_by IS NOT NULL AND approved_at IS NOT NULL AND content_sha256 IS NOT NULL)
    )
) ENGINE=InnoDB;

CREATE TABLE soa_entries (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    soa_version_id  INT UNSIGNED NOT NULL,
    control_id      SMALLINT UNSIGNED NOT NULL,
    -- NULL = henüz karar verilmedi, 1 = uygulanabilir, 0 = hariç tutuldu
    applicable      TINYINT(1) NULL,
    reason_risk     TINYINT(1) NOT NULL DEFAULT 0,
    reason_legal    TINYINT(1) NOT NULL DEFAULT 0,
    reason_contract TINYINT(1) NOT NULL DEFAULT 0,
    reason_business TINYINT(1) NOT NULL DEFAULT 0,
    justification   TEXT NULL,
    impl_status     ENUM('not_started','partial','implemented') NULL,
    owner_user_id   INT UNSIGNED NULL,
    target_date     DATE NULL,
    updated_by      INT UNSIGNED NULL,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_entry (soa_version_id, control_id),
    CONSTRAINT fk_entry_version FOREIGN KEY (soa_version_id) REFERENCES soa_versions(id),
    CONSTRAINT fk_entry_control FOREIGN KEY (control_id)     REFERENCES controls(id),
    CONSTRAINT fk_entry_owner   FOREIGN KEY (owner_user_id)  REFERENCES users(id),
    CONSTRAINT fk_entry_updater FOREIGN KEY (updated_by)     REFERENCES users(id),
    -- Hariç tutulan bir kontrolün uygulama durumu ve dahil etme gerekçesi olamaz.
    CONSTRAINT chk_excluded_is_clean CHECK (
        applicable IS NULL OR applicable = 1
        OR (impl_status IS NULL AND reason_risk = 0 AND reason_legal = 0
            AND reason_contract = 0 AND reason_business = 0)
    )
) ENGINE=InnoDB;

CREATE TABLE evidence (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title          VARCHAR(200) NOT NULL,
    original_name  VARCHAR(255) NOT NULL,
    stored_name    CHAR(64)     NOT NULL UNIQUE,
    mime           VARCHAR(100) NOT NULL,
    size_bytes     INT UNSIGNED NOT NULL,
    sha256         CHAR(64)     NOT NULL,
    valid_until    DATE NULL,
    uploaded_by    INT UNSIGNED NOT NULL,
    uploaded_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at     DATETIME NULL,
    CONSTRAINT fk_evidence_user FOREIGN KEY (uploaded_by) REFERENCES users(id),
    KEY idx_evidence_valid (valid_until)
) ENGINE=InnoDB;

CREATE TABLE evidence_control (
    evidence_id  INT UNSIGNED NOT NULL,
    control_id   SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (evidence_id, control_id),
    CONSTRAINT fk_ec_evidence FOREIGN KEY (evidence_id) REFERENCES evidence(id),
    CONSTRAINT fk_ec_control  FOREIGN KEY (control_id)  REFERENCES controls(id)
) ENGINE=InnoDB;

-- RiskOps'taki risklere bağlantı. Risk burada YAŞAMAZ; yalnızca kodu
-- ve (varsa RiskOps senkronundan gelen) başlık/durum önbelleği tutulur.
CREATE TABLE control_risk_links (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    control_id   SMALLINT UNSIGNED NOT NULL,
    risk_code    VARCHAR(20)  NOT NULL,
    risk_title   VARCHAR(255) NULL,
    risk_open    TINYINT(1)   NOT NULL DEFAULT 1,
    synced_at    DATETIME     NULL,
    linked_by    INT UNSIGNED NOT NULL,
    linked_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_control_risk (control_id, risk_code),
    CONSTRAINT fk_crl_control FOREIGN KEY (control_id) REFERENCES controls(id),
    CONSTRAINT fk_crl_user    FOREIGN KEY (linked_by)  REFERENCES users(id),
    CONSTRAINT chk_risk_code  CHECK (risk_code REGEXP '^RISK-[0-9]{4}-[0-9]{4,}$')
) ENGINE=InnoDB;

-- Yalnızca eklenebilir denetim izi (002_triggers.sql UPDATE/DELETE'i engeller).
CREATE TABLE audit_log (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NULL,
    action       VARCHAR(64)  NOT NULL,
    entity       VARCHAR(32)  NOT NULL,
    entity_id    VARCHAR(32)  NULL,
    detail       TEXT NULL,
    ip           VARCHAR(45)  NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_entity (entity, entity_id),
    KEY idx_audit_time (created_at)
) ENGINE=InnoDB;
