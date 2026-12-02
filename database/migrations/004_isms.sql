-- Beyan v0.2 — BGYS'nin geri kalanı: maddeler 4–10, aksiyonlar (CAPA),
-- iç denetim, kontrol testleri, doküman kaydı, yönetimin gözden geçirmesi,
-- iki aşamalı doğrulama ve API anahtarları.

-- Yıl bazlı kod sayaçları (AKS-2026-0001, DEN-2026-01 ...).
-- Satır SELECT ... FOR UPDATE ile kilitlenir; eşzamanlı isteklerde çakışma olmaz.
CREATE TABLE sequences (
    name   VARCHAR(16) NOT NULL,
    year   SMALLINT UNSIGNED NOT NULL,
    last   INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (name, year)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- 4–10. maddeler
CREATE TABLE clauses (
    id        TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code      VARCHAR(8)   NOT NULL UNIQUE,
    sort_key  SMALLINT UNSIGNED NOT NULL,
    section   TINYINT UNSIGNED NOT NULL,
    title     VARCHAR(200) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE clause_status (
    clause_id      TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    status         ENUM('not_started','partial','implemented') NOT NULL DEFAULT 'not_started',
    owner_user_id  INT UNSIGNED NULL,
    notes          TEXT NULL,
    updated_by     INT UNSIGNED NULL,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_cs_clause FOREIGN KEY (clause_id) REFERENCES clauses(id),
    CONSTRAINT fk_cs_owner  FOREIGN KEY (owner_user_id) REFERENCES users(id),
    CONSTRAINT fk_cs_upd    FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE evidence_clause (
    evidence_id  INT UNSIGNED NOT NULL,
    clause_id    TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (evidence_id, clause_id),
    CONSTRAINT fk_ecl_ev FOREIGN KEY (evidence_id) REFERENCES evidence(id),
    CONSTRAINT fk_ecl_cl FOREIGN KEY (clause_id)   REFERENCES clauses(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- İç denetim (9.2)
CREATE TABLE audits (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code             VARCHAR(16)  NOT NULL UNIQUE,
    title            VARCHAR(200) NOT NULL,
    scope            TEXT NOT NULL,
    criteria         VARCHAR(500) NOT NULL DEFAULT 'ISO/IEC 27001:2022, kurum politikaları',
    lead_auditor_id  INT UNSIGNED NOT NULL,
    planned_start    DATE NOT NULL,
    planned_end      DATE NOT NULL,
    status           ENUM('planned','in_progress','completed','cancelled') NOT NULL DEFAULT 'planned',
    summary          TEXT NULL,
    completed_at     DATETIME NULL,
    created_by       INT UNSIGNED NOT NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_lead FOREIGN KEY (lead_auditor_id) REFERENCES users(id),
    CONSTRAINT fk_audit_cby  FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT chk_audit_dates CHECK (planned_end >= planned_start),
    CONSTRAINT chk_audit_summary CHECK (status <> 'completed' OR (summary IS NOT NULL AND completed_at IS NOT NULL))
) ENGINE=InnoDB;

CREATE TABLE audit_findings (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code         VARCHAR(20) NOT NULL UNIQUE,
    audit_id     INT UNSIGNED NOT NULL,
    type         ENUM('major_nc','minor_nc','observation','ofi') NOT NULL,
    control_id   SMALLINT UNSIGNED NULL,
    clause_id    TINYINT UNSIGNED NULL,
    title        VARCHAR(255) NOT NULL,
    description  TEXT NOT NULL,
    status       ENUM('open','closed') NOT NULL DEFAULT 'open',
    created_by   INT UNSIGNED NOT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    closed_by    INT UNSIGNED NULL,
    closed_at    DATETIME NULL,
    CONSTRAINT fk_af_audit   FOREIGN KEY (audit_id)   REFERENCES audits(id),
    CONSTRAINT fk_af_control FOREIGN KEY (control_id) REFERENCES controls(id),
    CONSTRAINT fk_af_clause  FOREIGN KEY (clause_id)  REFERENCES clauses(id),
    CONSTRAINT fk_af_cby     FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_af_closer  FOREIGN KEY (closed_by)  REFERENCES users(id),
    -- Her bulgu bir Ek A kontrolüne ya da bir maddeye dayanmalı.
    CONSTRAINT chk_af_ref CHECK (control_id IS NOT NULL OR clause_id IS NOT NULL),
    KEY idx_af_status (status, type)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- Yönetimin gözden geçirmesi (9.3)
CREATE TABLE reviews (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code                VARCHAR(16) NOT NULL UNIQUE,
    title               VARCHAR(200) NOT NULL,
    held_on             DATE NOT NULL,
    chair_user_id       INT UNSIGNED NOT NULL,
    attendees           TEXT NOT NULL,
    -- 9.3.2 a–g: gözden geçirmenin zorunlu girdileri
    in_prev_actions     TEXT NULL,
    in_context_changes  TEXT NULL,
    in_party_needs      TEXT NULL,
    in_performance      TEXT NULL,
    in_party_feedback   TEXT NULL,
    in_risk_treatment   TEXT NULL,
    in_improvement      TEXT NULL,
    decisions           TEXT NULL,
    status              ENUM('draft','closed') NOT NULL DEFAULT 'draft',
    closed_at           DATETIME NULL,
    created_by          INT UNSIGNED NOT NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_rev_chair FOREIGN KEY (chair_user_id) REFERENCES users(id),
    CONSTRAINT fk_rev_cby   FOREIGN KEY (created_by) REFERENCES users(id),
    -- Kapatılan bir gözden geçirmede 9.3.2'nin tüm girdileri ve kararlar dolu olmalı.
    CONSTRAINT chk_rev_complete CHECK (status <> 'closed' OR (
        NULLIF(TRIM(in_prev_actions), '') IS NOT NULL AND NULLIF(TRIM(in_context_changes), '') IS NOT NULL
        AND NULLIF(TRIM(in_party_needs), '') IS NOT NULL AND NULLIF(TRIM(in_performance), '') IS NOT NULL
        AND NULLIF(TRIM(in_party_feedback), '') IS NOT NULL AND NULLIF(TRIM(in_risk_treatment), '') IS NOT NULL
        AND NULLIF(TRIM(in_improvement), '') IS NOT NULL AND NULLIF(TRIM(decisions), '') IS NOT NULL
        AND closed_at IS NOT NULL))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- Kontrol etkinlik testleri
CREATE TABLE control_test_plans (
    control_id        SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
    frequency_months  TINYINT UNSIGNED NOT NULL,
    method            TEXT NOT NULL,
    tester_user_id    INT UNSIGNED NULL,
    updated_by        INT UNSIGNED NULL,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_ctp_control FOREIGN KEY (control_id) REFERENCES controls(id),
    CONSTRAINT fk_ctp_tester  FOREIGN KEY (tester_user_id) REFERENCES users(id),
    CONSTRAINT chk_ctp_freq CHECK (frequency_months IN (1, 3, 6, 12, 24))
) ENGINE=InnoDB;

CREATE TABLE control_tests (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    control_id   SMALLINT UNSIGNED NOT NULL,
    tested_on    DATE NOT NULL,
    tester_id    INT UNSIGNED NOT NULL,
    result       ENUM('effective','partially','ineffective') NOT NULL,
    sample       VARCHAR(500) NULL,
    notes        TEXT NOT NULL,
    evidence_id  INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ct_control  FOREIGN KEY (control_id)  REFERENCES controls(id),
    CONSTRAINT fk_ct_tester   FOREIGN KEY (tester_id)   REFERENCES users(id),
    CONSTRAINT fk_ct_evidence FOREIGN KEY (evidence_id) REFERENCES evidence(id),
    KEY idx_ct_control (control_id, tested_on)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- Doküman kaydı (7.5)
CREATE TABLE documents (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code            VARCHAR(20)  NOT NULL UNIQUE,
    title           VARCHAR(200) NOT NULL,
    doc_type        ENUM('policy','procedure','standard','plan','guideline','record') NOT NULL,
    version         VARCHAR(20)  NOT NULL,
    status          ENUM('draft','active','retired') NOT NULL DEFAULT 'draft',
    classification  ENUM('public','internal','confidential','restricted') NOT NULL DEFAULT 'internal',
    owner_user_id   INT UNSIGNED NOT NULL,
    approved_by     INT UNSIGNED NULL,
    approved_on     DATE NULL,
    review_months   TINYINT UNSIGNED NOT NULL DEFAULT 12,
    next_review     DATE NULL,
    evidence_id     INT UNSIGNED NULL,
    summary         TEXT NULL,
    updated_by      INT UNSIGNED NULL,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_doc_owner    FOREIGN KEY (owner_user_id) REFERENCES users(id),
    CONSTRAINT fk_doc_approver FOREIGN KEY (approved_by)   REFERENCES users(id),
    CONSTRAINT fk_doc_evidence FOREIGN KEY (evidence_id)   REFERENCES evidence(id),
    CONSTRAINT fk_doc_upd      FOREIGN KEY (updated_by)    REFERENCES users(id),
    -- Yürürlükteki doküman onaylı olmalı ve bir gözden geçirme tarihi taşımalı.
    CONSTRAINT chk_doc_active CHECK (status <> 'active'
        OR (approved_by IS NOT NULL AND approved_on IS NOT NULL AND next_review IS NOT NULL)),
    FULLTEXT KEY ft_doc (code, title, summary)
) ENGINE=InnoDB;

CREATE TABLE document_control (
    document_id  INT UNSIGNED NOT NULL,
    control_id   SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (document_id, control_id),
    CONSTRAINT fk_dc_doc FOREIGN KEY (document_id) REFERENCES documents(id),
    CONSTRAINT fk_dc_ctl FOREIGN KEY (control_id)  REFERENCES controls(id)
) ENGINE=InnoDB;

CREATE TABLE document_clause (
    document_id  INT UNSIGNED NOT NULL,
    clause_id    TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (document_id, clause_id),
    CONSTRAINT fk_dcl_doc FOREIGN KEY (document_id) REFERENCES documents(id),
    CONSTRAINT fk_dcl_cl  FOREIGN KEY (clause_id)   REFERENCES clauses(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- Aksiyonlar / düzeltici faaliyet (10.2)
CREATE TABLE actions (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code               VARCHAR(20)  NOT NULL UNIQUE,
    title              VARCHAR(255) NOT NULL,
    description        TEXT NULL,
    source             ENUM('gap','audit','test','review','risk','other') NOT NULL,
    priority           ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
    control_id         SMALLINT UNSIGNED NULL,
    clause_id          TINYINT UNSIGNED NULL,
    finding_id         INT UNSIGNED NULL,
    review_id          INT UNSIGNED NULL,
    test_id            INT UNSIGNED NULL,
    risk_code          VARCHAR(20)  NULL,
    root_cause         TEXT NULL,
    owner_user_id      INT UNSIGNED NOT NULL,
    due_date           DATE NOT NULL,
    status             ENUM('open','in_progress','done','verified','cancelled') NOT NULL DEFAULT 'open',
    completion_note    TEXT NULL,
    completed_by       INT UNSIGNED NULL,
    completed_at       DATETIME NULL,
    verification_note  TEXT NULL,
    verified_by        INT UNSIGNED NULL,
    verified_at        DATETIME NULL,
    created_by         INT UNSIGNED NOT NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_act_control  FOREIGN KEY (control_id)    REFERENCES controls(id),
    CONSTRAINT fk_act_clause   FOREIGN KEY (clause_id)     REFERENCES clauses(id),
    CONSTRAINT fk_act_finding  FOREIGN KEY (finding_id)    REFERENCES audit_findings(id),
    CONSTRAINT fk_act_review   FOREIGN KEY (review_id)     REFERENCES reviews(id),
    CONSTRAINT fk_act_test     FOREIGN KEY (test_id)       REFERENCES control_tests(id),
    CONSTRAINT fk_act_owner    FOREIGN KEY (owner_user_id) REFERENCES users(id),
    CONSTRAINT fk_act_cby      FOREIGN KEY (created_by)    REFERENCES users(id),
    CONSTRAINT fk_act_compl    FOREIGN KEY (completed_by)  REFERENCES users(id),
    CONSTRAINT fk_act_verif    FOREIGN KEY (verified_by)   REFERENCES users(id),
    -- Kaynağına göre bağlantı zorunlu.
    CONSTRAINT chk_act_source CHECK (
           (source <> 'audit'  OR finding_id IS NOT NULL)
       AND (source <> 'review' OR review_id  IS NOT NULL)
       AND (source <> 'test'   OR test_id    IS NOT NULL)
       AND (source <> 'risk'   OR risk_code  IS NOT NULL)
       AND (source <> 'gap'    OR control_id IS NOT NULL OR clause_id IS NOT NULL)),
    -- Tamamlanan aksiyonda tamamlama notu; doğrulananda doğrulama notu zorunlu.
    CONSTRAINT chk_act_done CHECK (status NOT IN ('done','verified')
        OR (NULLIF(TRIM(completion_note), '') IS NOT NULL AND completed_by IS NOT NULL AND completed_at IS NOT NULL)),
    CONSTRAINT chk_act_verified CHECK (status <> 'verified'
        OR (NULLIF(TRIM(verification_note), '') IS NOT NULL AND verified_by IS NOT NULL AND verified_at IS NOT NULL)),
    KEY idx_act_status (status, due_date),
    KEY idx_act_owner (owner_user_id, status),
    FULLTEXT KEY ft_act (code, title, description)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- Kimlik ve API
ALTER TABLE users
    ADD COLUMN totp_secret     VARCHAR(64) NULL AFTER password_hash,
    ADD COLUMN totp_enabled    TINYINT(1) NOT NULL DEFAULT 0 AFTER totp_secret,
    ADD COLUMN totp_last_step  BIGINT UNSIGNED NULL AFTER totp_enabled;

CREATE TABLE api_tokens (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    token_hash    CHAR(64)     NOT NULL UNIQUE,
    token_prefix  CHAR(8)      NOT NULL,
    created_by    INT UNSIGNED NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at  DATETIME NULL,
    revoked_at    DATETIME NULL,
    CONSTRAINT fk_tok_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- Kontrol başlıklarında arama için
ALTER TABLE controls ADD FULLTEXT KEY ft_controls (code, title);

-- ---------------------------------------------------------------- Seed: 4–10. maddeler
-- Yalnızca madde numaraları ve projenin kendi kısa başlıkları (telif notu: 003_controls.sql).
INSERT INTO clauses (code, section, sort_key, title) VALUES
('4.1',   4, 401, 'Kuruluşu ve bağlamını anlama'),
('4.2',   4, 402, 'İlgili tarafların ihtiyaç ve beklentileri'),
('4.3',   4, 403, 'BGYS kapsamının belirlenmesi'),
('4.4',   4, 404, 'Bilgi güvenliği yönetim sistemi'),
('5.1',   5, 501, 'Liderlik ve taahhüt'),
('5.2',   5, 502, 'Bilgi güvenliği politikası'),
('5.3',   5, 503, 'Roller, sorumluluklar ve yetkiler'),
('6.1.1', 6, 611, 'Risk ve fırsatları ele alma — genel'),
('6.1.2', 6, 612, 'Risk değerlendirme süreci'),
('6.1.3', 6, 613, 'Risk işleme süreci ve SoA'),
('6.2',   6, 620, 'Bilgi güvenliği hedefleri ve planlama'),
('6.3',   6, 630, 'Değişikliklerin planlanması'),
('7.1',   7, 701, 'Kaynaklar'),
('7.2',   7, 702, 'Yetkinlik'),
('7.3',   7, 703, 'Farkındalık'),
('7.4',   7, 704, 'İletişim'),
('7.5',   7, 705, 'Belgelenmiş bilgi'),
('8.1',   8, 801, 'Operasyonel planlama ve kontrol'),
('8.2',   8, 802, 'Risk değerlendirmesinin uygulanması'),
('8.3',   8, 803, 'Risk işlemenin uygulanması'),
('9.1',   9, 901, 'İzleme, ölçme, analiz ve değerlendirme'),
('9.2',   9, 902, 'İç denetim'),
('9.3',   9, 903, 'Yönetimin gözden geçirmesi'),
('10.1', 10, 1001, 'Sürekli iyileştirme'),
('10.2', 10, 1002, 'Uygunsuzluk ve düzeltici faaliyet');

INSERT INTO clause_status (clause_id) SELECT id FROM clauses;

INSERT INTO settings (k, v) VALUES ('require_2fa', '0');
