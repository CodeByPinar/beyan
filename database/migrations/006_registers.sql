-- Beyan v0.3 — kayıt defterleri: varlık envanteri, risk değerlendirme ve
-- işleme, tedarikçi güvenliği, bilgi güvenliği olayları, personel eğitimi ve
-- politika onayları, mevzuat eşlemesi, e-posta kuyruğu, denetçi paketi, LDAP.
-- İş kuralları 007_registers_triggers.sql içinde.

-- ---------------------------------------------------------------- Tedarikçiler (5.19–5.23)
CREATE TABLE suppliers (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code               VARCHAR(20)  NOT NULL UNIQUE,
    name               VARCHAR(200) NOT NULL,
    service            TEXT NOT NULL,
    category           ENUM('cloud','software','it_service','telecom','logistics','facility','consulting','other') NOT NULL,
    criticality        ENUM('low','medium','high','critical') NOT NULL,
    data_access        ENUM('none','internal','confidential','personal') NOT NULL,
    owner_user_id      INT UNSIGNED NOT NULL,
    contact_name       VARCHAR(120) NULL,
    contact_email      VARCHAR(190) NULL,
    country            VARCHAR(80)  NULL,
    cross_border       TINYINT(1) NOT NULL DEFAULT 0,
    certifications     VARCHAR(255) NULL,
    contract_start     DATE NULL,
    contract_end       DATE NULL,
    -- Sözleşmedeki güvenlik maddeleri (5.20)
    cl_nda             TINYINT(1) NOT NULL DEFAULT 0,
    cl_security        TINYINT(1) NOT NULL DEFAULT 0,
    cl_audit_right     TINYINT(1) NOT NULL DEFAULT 0,
    cl_incident_notice TINYINT(1) NOT NULL DEFAULT 0,
    cl_subprocessor    TINYINT(1) NOT NULL DEFAULT 0,
    cl_data_return     TINYINT(1) NOT NULL DEFAULT 0,
    cl_dpa             TINYINT(1) NOT NULL DEFAULT 0,
    cl_sla             TINYINT(1) NOT NULL DEFAULT 0,
    cl_bcp             TINYINT(1) NOT NULL DEFAULT 0,
    status             ENUM('candidate','active','suspended','terminated') NOT NULL DEFAULT 'candidate',
    review_months      TINYINT UNSIGNED NOT NULL DEFAULT 12,
    next_review        DATE NULL,
    terminated_on      DATE NULL,
    exit_note          TEXT NULL,
    notes              TEXT NULL,
    created_by         INT UNSIGNED NOT NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by         INT UNSIGNED NULL,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_sup_owner FOREIGN KEY (owner_user_id) REFERENCES users(id),
    CONSTRAINT fk_sup_cby   FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_sup_uby   FOREIGN KEY (updated_by) REFERENCES users(id),
    CONSTRAINT chk_sup_review CHECK (review_months IN (6, 12, 24)),
    CONSTRAINT chk_sup_contract CHECK (contract_end IS NULL OR contract_start IS NULL OR contract_end >= contract_start),
    -- Çıkış (5.22/5.23): ilişkisi biten tedarikçide veri iadesi/imhası anlatılmalı.
    CONSTRAINT chk_sup_exit CHECK (status <> 'terminated' OR (terminated_on IS NOT NULL AND NULLIF(TRIM(exit_note), '') IS NOT NULL)),
    KEY idx_sup_status (status, next_review)
) ENGINE=InnoDB;

-- Değerlendirmeler yalnızca eklenebilir; soru yanıtları JSON.
CREATE TABLE supplier_assessments (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    supplier_id  INT UNSIGNED NOT NULL,
    assessed_on  DATE NOT NULL,
    assessor_id  INT UNSIGNED NOT NULL,
    answers      LONGTEXT NOT NULL,
    score        TINYINT UNSIGNED NOT NULL,
    result       ENUM('approved','conditional','rejected') NOT NULL,
    conditions   TEXT NULL,
    notes        TEXT NULL,
    evidence_id  INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_sa_sup  FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
    CONSTRAINT fk_sa_user FOREIGN KEY (assessor_id) REFERENCES users(id),
    CONSTRAINT fk_sa_ev   FOREIGN KEY (evidence_id) REFERENCES evidence(id),
    CONSTRAINT chk_sa_json CHECK (JSON_VALID(answers)),
    CONSTRAINT chk_sa_score CHECK (score <= 100),
    -- Düşük puanla "onaylı" denemez; koşullu onayın koşulları yazılmalı.
    CONSTRAINT chk_sa_approved CHECK (result <> 'approved' OR score >= 70),
    CONSTRAINT chk_sa_conditional CHECK (result <> 'conditional' OR (score >= 40 AND NULLIF(TRIM(conditions), '') IS NOT NULL)),
    KEY idx_sa_sup (supplier_id, assessed_on)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- Varlık envanteri (5.9–5.13)
CREATE TABLE assets (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code              VARCHAR(20)  NOT NULL UNIQUE,
    name              VARCHAR(200) NOT NULL,
    asset_type        ENUM('information','software','hardware','service','people','site') NOT NULL,
    description       TEXT NULL,
    owner_user_id     INT UNSIGNED NOT NULL,
    custodian         VARCHAR(200) NULL,
    location          VARCHAR(200) NULL,
    classification    ENUM('public','internal','confidential','restricted') NOT NULL DEFAULT 'internal',
    conf              TINYINT UNSIGNED NOT NULL DEFAULT 2,
    integ             TINYINT UNSIGNED NOT NULL DEFAULT 2,
    avail             TINYINT UNSIGNED NOT NULL DEFAULT 2,
    criticality       TINYINT UNSIGNED AS (GREATEST(conf, integ, avail)) PERSISTENT,
    personal_data     TINYINT(1) NOT NULL DEFAULT 0,
    special_category  TINYINT(1) NOT NULL DEFAULT 0,
    supplier_id       INT UNSIGNED NULL,
    status            ENUM('active','retired') NOT NULL DEFAULT 'active',
    next_review       DATE NULL,
    retired_on        DATE NULL,
    disposal_note     TEXT NULL,
    created_by        INT UNSIGNED NOT NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by        INT UNSIGNED NULL,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_ast_owner FOREIGN KEY (owner_user_id) REFERENCES users(id),
    CONSTRAINT fk_ast_sup   FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
    CONSTRAINT fk_ast_cby   FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_ast_uby   FOREIGN KEY (updated_by) REFERENCES users(id),
    CONSTRAINT chk_ast_cia CHECK (conf BETWEEN 1 AND 3 AND integ BETWEEN 1 AND 3 AND avail BETWEEN 1 AND 3),
    -- Sınıflandırma ile gizlilik değeri çelişemez (5.12).
    CONSTRAINT chk_ast_class CHECK (classification NOT IN ('confidential','restricted') OR conf >= 2),
    CONSTRAINT chk_ast_public CHECK (classification <> 'public' OR (conf = 1 AND personal_data = 0)),
    -- Özel nitelikli kişisel veri (KVKK m.6) en az "gizli" sınıfta tutulur.
    CONSTRAINT chk_ast_special CHECK (special_category = 0 OR (personal_data = 1 AND classification IN ('confidential','restricted'))),
    -- Emekliye ayrılan varlıkta güvenli imha/iade kaydı zorunlu (7.14, 5.11).
    CONSTRAINT chk_ast_retired CHECK (status <> 'retired' OR (retired_on IS NOT NULL AND NULLIF(TRIM(disposal_note), '') IS NOT NULL)),
    KEY idx_ast_status (status, asset_type),
    FULLTEXT KEY ft_ast (code, name, description)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- Risk değerlendirme ve işleme (6.1.2, 6.1.3, 8.2, 8.3)
CREATE TABLE risks (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code             VARCHAR(20)  NOT NULL UNIQUE,
    title            VARCHAR(255) NOT NULL,
    description      TEXT NULL,
    threat           VARCHAR(255) NOT NULL,
    vulnerability    VARCHAR(255) NOT NULL,
    consequence      ENUM('confidentiality','integrity','availability','compliance') NOT NULL,
    owner_user_id    INT UNSIGNED NOT NULL,
    likelihood       TINYINT UNSIGNED NOT NULL,
    impact           TINYINT UNSIGNED NOT NULL,
    inherent_score   TINYINT UNSIGNED AS (likelihood * impact) PERSISTENT,
    treatment        ENUM('reduce','accept','transfer','avoid') NULL,
    treatment_plan   TEXT NULL,
    target_date      DATE NULL,
    res_likelihood   TINYINT UNSIGNED NULL,
    res_impact       TINYINT UNSIGNED NULL,
    residual_score   TINYINT UNSIGNED AS (res_likelihood * res_impact) PERSISTENT,
    status           ENUM('open','treating','accepted','closed') NOT NULL DEFAULT 'open',
    acceptance_note  TEXT NULL,
    accepted_by      INT UNSIGNED NULL,
    accepted_at      DATETIME NULL,
    accepted_score   TINYINT UNSIGNED NULL,
    review_months    TINYINT UNSIGNED NOT NULL DEFAULT 12,
    next_review      DATE NULL,
    closed_note      TEXT NULL,
    created_by       INT UNSIGNED NOT NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by       INT UNSIGNED NULL,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_risk_owner FOREIGN KEY (owner_user_id) REFERENCES users(id),
    CONSTRAINT fk_risk_acc   FOREIGN KEY (accepted_by) REFERENCES users(id),
    CONSTRAINT fk_risk_cby   FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_risk_uby   FOREIGN KEY (updated_by) REFERENCES users(id),
    CONSTRAINT chk_risk_scale CHECK (likelihood BETWEEN 1 AND 5 AND impact BETWEEN 1 AND 5
        AND (res_likelihood IS NULL OR res_likelihood BETWEEN 1 AND 5)
        AND (res_impact IS NULL OR res_impact BETWEEN 1 AND 5)),
    CONSTRAINT chk_risk_res_pair CHECK ((res_likelihood IS NULL) = (res_impact IS NULL)),
    CONSTRAINT chk_risk_review CHECK (review_months IN (3, 6, 12, 24)),
    -- Karar verilmiş riskte işleme seçeneği, kalan risk tahmini ve (kabul dışı) plan zorunlu.
    CONSTRAINT chk_risk_decided CHECK (status IN ('open','closed') OR (treatment IS NOT NULL AND res_likelihood IS NOT NULL)),
    CONSTRAINT chk_risk_plan CHECK (status <> 'treating' OR treatment = 'accept'
        OR (NULLIF(TRIM(treatment_plan), '') IS NOT NULL AND target_date IS NOT NULL)),
    -- Kaçınma/aktarma/azaltma kalan riski artıramaz.
    CONSTRAINT chk_risk_residual CHECK (res_likelihood IS NULL OR res_likelihood * res_impact <= likelihood * impact),
    CONSTRAINT chk_risk_accepted CHECK (status <> 'accepted' OR (accepted_by IS NOT NULL AND accepted_at IS NOT NULL
        AND accepted_score IS NOT NULL AND NULLIF(TRIM(acceptance_note), '') IS NOT NULL)),
    CONSTRAINT chk_risk_closed CHECK (status <> 'closed' OR NULLIF(TRIM(closed_note), '') IS NOT NULL),
    KEY idx_risk_status (status, next_review),
    FULLTEXT KEY ft_risk (code, title, threat, vulnerability)
) ENGINE=InnoDB;

CREATE TABLE risk_assets (
    risk_id   INT UNSIGNED NOT NULL,
    asset_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (risk_id, asset_id),
    CONSTRAINT fk_ra_risk  FOREIGN KEY (risk_id)  REFERENCES risks(id),
    CONSTRAINT fk_ra_asset FOREIGN KEY (asset_id) REFERENCES assets(id)
) ENGINE=InnoDB;

-- Riskin işlenmesinde seçilen Ek A kontrolleri: SoA'daki "Risk" gerekçesinin kaynağı.
CREATE TABLE risk_controls (
    risk_id     INT UNSIGNED NOT NULL,
    control_id  SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (risk_id, control_id),
    CONSTRAINT fk_rc_risk FOREIGN KEY (risk_id)    REFERENCES risks(id),
    CONSTRAINT fk_rc_ctl  FOREIGN KEY (control_id) REFERENCES controls(id)
) ENGINE=InnoDB;

-- Her değerlendirme değişikliği tetikleyiciyle buraya yazılır; yalnızca eklenebilir.
CREATE TABLE risk_history (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    risk_id         INT UNSIGNED NOT NULL,
    status          VARCHAR(16) NOT NULL,
    likelihood      TINYINT UNSIGNED NOT NULL,
    impact          TINYINT UNSIGNED NOT NULL,
    res_likelihood  TINYINT UNSIGNED NULL,
    res_impact      TINYINT UNSIGNED NULL,
    treatment       VARCHAR(16) NULL,
    changed_by      INT UNSIGNED NULL,
    changed_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_rh_risk FOREIGN KEY (risk_id) REFERENCES risks(id),
    KEY idx_rh_risk (risk_id, changed_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- Bilgi güvenliği olayları (5.24–5.28, 6.8)
CREATE TABLE incidents (
    id                     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code                   VARCHAR(20)  NOT NULL UNIQUE,
    title                  VARCHAR(255) NOT NULL,
    description            TEXT NOT NULL,
    category               ENUM('malware','phishing','unauthorized_access','data_leak','loss_theft','dos',
                                'misconfiguration','physical','supplier','other') NOT NULL,
    severity               ENUM('low','medium','high','critical') NOT NULL,
    status                 ENUM('new','triage','contained','resolved','closed') NOT NULL DEFAULT 'new',
    occurred_at            DATETIME NULL,
    detected_at            DATETIME NOT NULL,
    reporter_user_id       INT UNSIGNED NOT NULL,
    handler_user_id        INT UNSIGNED NULL,
    supplier_id            INT UNSIGNED NULL,
    -- KVKK m.12/5: kişisel veri ihlali 72 saat içinde Kurul'a bildirilir.
    personal_data_breach   TINYINT(1) NOT NULL DEFAULT 0,
    affected_records       INT UNSIGNED NULL,
    notify_deadline        DATETIME AS (IF(personal_data_breach = 1, detected_at + INTERVAL 72 HOUR, NULL)) PERSISTENT,
    authority_notified_at  DATETIME NULL,
    authority_ref          VARCHAR(100) NULL,
    subjects_notified_at   DATETIME NULL,
    not_notifiable_reason  TEXT NULL,
    contained_at           DATETIME NULL,
    resolved_at            DATETIME NULL,
    closed_at              DATETIME NULL,
    root_cause             TEXT NULL,
    lessons_learned        TEXT NULL,
    created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by             INT UNSIGNED NULL,
    updated_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_inc_rep  FOREIGN KEY (reporter_user_id) REFERENCES users(id),
    CONSTRAINT fk_inc_hdl  FOREIGN KEY (handler_user_id) REFERENCES users(id),
    CONSTRAINT fk_inc_sup  FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
    CONSTRAINT fk_inc_uby  FOREIGN KEY (updated_by) REFERENCES users(id),
    CONSTRAINT chk_inc_times CHECK (occurred_at IS NULL OR occurred_at <= detected_at),
    -- Kapanışta kök neden ve çıkarılan dersler (5.27) zorunlu.
    CONSTRAINT chk_inc_closed CHECK (status <> 'closed' OR (NULLIF(TRIM(root_cause), '') IS NOT NULL
        AND NULLIF(TRIM(lessons_learned), '') IS NOT NULL AND closed_at IS NOT NULL)),
    -- Kişisel veri ihlali kapanmadan önce ya Kurul'a bildirilmiş ya da bildirim gerekmediği gerekçelendirilmiş olmalı.
    CONSTRAINT chk_inc_kvkk CHECK (status <> 'closed' OR personal_data_breach = 0
        OR authority_notified_at IS NOT NULL OR NULLIF(TRIM(not_notifiable_reason), '') IS NOT NULL),
    CONSTRAINT chk_inc_handler CHECK (status IN ('new') OR handler_user_id IS NOT NULL),
    KEY idx_inc_status (status, severity),
    FULLTEXT KEY ft_inc (code, title, description)
) ENGINE=InnoDB;

CREATE TABLE incident_events (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    incident_id  INT UNSIGNED NOT NULL,
    at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    user_id      INT UNSIGNED NULL,
    kind         ENUM('note','status','notification','evidence','action') NOT NULL,
    body         TEXT NOT NULL,
    CONSTRAINT fk_ie_inc  FOREIGN KEY (incident_id) REFERENCES incidents(id),
    CONSTRAINT fk_ie_user FOREIGN KEY (user_id) REFERENCES users(id),
    KEY idx_ie_inc (incident_id, at)
) ENGINE=InnoDB;

CREATE TABLE incident_assets (
    incident_id  INT UNSIGNED NOT NULL,
    asset_id     INT UNSIGNED NOT NULL,
    PRIMARY KEY (incident_id, asset_id),
    CONSTRAINT fk_ia_inc   FOREIGN KEY (incident_id) REFERENCES incidents(id),
    CONSTRAINT fk_ia_asset FOREIGN KEY (asset_id) REFERENCES assets(id)
) ENGINE=InnoDB;

-- Olayda zayıf kaldığı görülen kontroller (tutarlılık denetimine girer).
CREATE TABLE incident_controls (
    incident_id  INT UNSIGNED NOT NULL,
    control_id   SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (incident_id, control_id),
    CONSTRAINT fk_ic_inc FOREIGN KEY (incident_id) REFERENCES incidents(id),
    CONSTRAINT fk_ic_ctl FOREIGN KEY (control_id) REFERENCES controls(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- Aksiyonlar: yeni kaynaklar
ALTER TABLE actions
    MODIFY source ENUM('gap','audit','test','review','risk','incident','supplier','other') NOT NULL,
    ADD COLUMN incident_id INT UNSIGNED NULL AFTER test_id,
    ADD COLUMN supplier_id INT UNSIGNED NULL AFTER incident_id,
    ADD CONSTRAINT fk_act_incident FOREIGN KEY (incident_id) REFERENCES incidents(id),
    ADD CONSTRAINT fk_act_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id);

ALTER TABLE actions DROP CONSTRAINT chk_act_source;

ALTER TABLE actions ADD CONSTRAINT chk_act_source CHECK (
       (source <> 'audit'    OR finding_id  IS NOT NULL)
   AND (source <> 'review'   OR review_id   IS NOT NULL)
   AND (source <> 'test'     OR test_id     IS NOT NULL)
   AND (source <> 'risk'     OR risk_code   IS NOT NULL)
   AND (source <> 'incident' OR incident_id IS NOT NULL)
   AND (source <> 'supplier' OR supplier_id IS NOT NULL)
   AND (source <> 'gap'      OR control_id  IS NOT NULL OR clause_id IS NOT NULL));

-- ---------------------------------------------------------------- Personel, eğitim ve farkındalık (6.3, 7.2, 7.3)
CREATE TABLE personnel (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sicil       VARCHAR(32)  NOT NULL UNIQUE,
    name        VARCHAR(120) NOT NULL,
    email       VARCHAR(190) NULL UNIQUE,
    department  VARCHAR(100) NOT NULL,
    job_title   VARCHAR(100) NULL,
    start_date  DATE NULL,
    end_date    DATE NULL,
    status      ENUM('active','left') NOT NULL DEFAULT 'active',
    user_id     INT UNSIGNED NULL UNIQUE,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_per_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT chk_per_left CHECK (status <> 'left' OR end_date IS NOT NULL),
    KEY idx_per_dept (status, department)
) ENGINE=InnoDB;

CREATE TABLE trainings (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code             VARCHAR(20)  NOT NULL UNIQUE,
    title            VARCHAR(200) NOT NULL,
    topic            ENUM('awareness','phishing','kvkk','secure_dev','incident','role','onboarding') NOT NULL,
    description      TEXT NULL,
    mandatory        TINYINT(1) NOT NULL DEFAULT 1,
    audience         ENUM('all','department') NOT NULL DEFAULT 'all',
    audience_value   VARCHAR(100) NULL,
    validity_months  TINYINT UNSIGNED NULL,
    pass_score       TINYINT UNSIGNED NULL,
    owner_user_id    INT UNSIGNED NOT NULL,
    status           ENUM('active','retired') NOT NULL DEFAULT 'active',
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_trn_owner FOREIGN KEY (owner_user_id) REFERENCES users(id),
    CONSTRAINT chk_trn_aud CHECK (audience = 'all' OR NULLIF(TRIM(audience_value), '') IS NOT NULL),
    CONSTRAINT chk_trn_valid CHECK (validity_months IS NULL OR validity_months IN (6, 12, 24, 36)),
    CONSTRAINT chk_trn_pass CHECK (pass_score IS NULL OR pass_score BETWEEN 1 AND 100)
) ENGINE=InnoDB;

-- Yalnızca eklenebilir; geçti/kaldı tetikleyiciyle eşik puana göre hesaplanır.
CREATE TABLE training_records (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    training_id    INT UNSIGNED NOT NULL,
    personnel_id   INT UNSIGNED NOT NULL,
    completed_on   DATE NOT NULL,
    score          TINYINT UNSIGNED NULL,
    passed         TINYINT(1) NOT NULL DEFAULT 1,
    method         ENUM('classroom','online','document') NOT NULL DEFAULT 'online',
    evidence_id    INT UNSIGNED NULL,
    recorded_by    INT UNSIGNED NOT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_tr_trn FOREIGN KEY (training_id) REFERENCES trainings(id),
    CONSTRAINT fk_tr_per FOREIGN KEY (personnel_id) REFERENCES personnel(id),
    CONSTRAINT fk_tr_ev  FOREIGN KEY (evidence_id) REFERENCES evidence(id),
    CONSTRAINT fk_tr_by  FOREIGN KEY (recorded_by) REFERENCES users(id),
    CONSTRAINT chk_tr_score CHECK (score IS NULL OR score <= 100),
    KEY idx_tr_lookup (training_id, personnel_id, completed_on)
) ENGINE=InnoDB;

-- Politika "okudum, anladım" onayları; dokümanın sürümüne bağlı.
ALTER TABLE documents ADD COLUMN requires_ack TINYINT(1) NOT NULL DEFAULT 0 AFTER review_months;

CREATE TABLE document_acks (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id   INT UNSIGNED NOT NULL,
    doc_version   VARCHAR(20) NOT NULL,
    personnel_id  INT UNSIGNED NOT NULL,
    method        ENUM('self','recorded') NOT NULL,
    recorded_by   INT UNSIGNED NULL,
    acked_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ack (document_id, doc_version, personnel_id),
    CONSTRAINT fk_ack_doc FOREIGN KEY (document_id) REFERENCES documents(id),
    CONSTRAINT fk_ack_per FOREIGN KEY (personnel_id) REFERENCES personnel(id),
    CONSTRAINT fk_ack_by  FOREIGN KEY (recorded_by) REFERENCES users(id),
    CONSTRAINT chk_ack_method CHECK (method = 'self' OR recorded_by IS NOT NULL)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- Mevzuat ve çerçeve eşlemesi
CREATE TABLE frameworks (
    id            SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code          VARCHAR(20)  NOT NULL UNIQUE,
    name          VARCHAR(200) NOT NULL,
    issuer        VARCHAR(200) NOT NULL,
    version_label VARCHAR(60)  NOT NULL,
    description   TEXT NULL,
    is_active     TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE fw_requirements (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    framework_id  SMALLINT UNSIGNED NOT NULL,
    ref           VARCHAR(40)  NOT NULL,
    grp           VARCHAR(120) NOT NULL,
    title         VARCHAR(300) NOT NULL,
    sort_key      INT UNSIGNED NOT NULL,
    applicable    TINYINT(1) NOT NULL DEFAULT 1,
    na_reason     TEXT NULL,
    note          TEXT NULL,
    updated_by    INT UNSIGNED NULL,
    UNIQUE KEY uq_fw_ref (framework_id, ref),
    CONSTRAINT fk_fwr_fw  FOREIGN KEY (framework_id) REFERENCES frameworks(id),
    CONSTRAINT fk_fwr_uby FOREIGN KEY (updated_by) REFERENCES users(id),
    CONSTRAINT chk_fwr_na CHECK (applicable = 1 OR NULLIF(TRIM(na_reason), '') IS NOT NULL),
    FULLTEXT KEY ft_fwr (ref, title)
) ENGINE=InnoDB;

CREATE TABLE fw_mappings (
    requirement_id  INT UNSIGNED NOT NULL,
    control_id      SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (requirement_id, control_id),
    CONSTRAINT fk_fwm_req FOREIGN KEY (requirement_id) REFERENCES fw_requirements(id),
    CONSTRAINT fk_fwm_ctl FOREIGN KEY (control_id) REFERENCES controls(id)
) ENGINE=InnoDB;

-- Bazı gereksinimler Ek A kontrolüyle değil, 4–10. maddelerle karşılanır.
CREATE TABLE fw_clause_map (
    requirement_id  INT UNSIGNED NOT NULL,
    clause_id       TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (requirement_id, clause_id),
    CONSTRAINT fk_fwc_req FOREIGN KEY (requirement_id) REFERENCES fw_requirements(id),
    CONSTRAINT fk_fwc_cl  FOREIGN KEY (clause_id) REFERENCES clauses(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- E-posta bildirimleri
CREATE TABLE notification_prefs (
    user_id    INT UNSIGNED NOT NULL PRIMARY KEY,
    immediate  TINYINT(1) NOT NULL DEFAULT 1,
    daily      TINYINT(1) NOT NULL DEFAULT 1,
    digest     ENUM('weekly','off') NOT NULL DEFAULT 'weekly',
    CONSTRAINT fk_np_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE mail_queue (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    to_email    VARCHAR(190) NOT NULL,
    to_user_id  INT UNSIGNED NULL,
    subject     VARCHAR(255) NOT NULL,
    body_text   MEDIUMTEXT NOT NULL,
    kind        VARCHAR(40)  NOT NULL,
    dedupe_key  VARCHAR(190) NULL UNIQUE,
    status      ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
    attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_error  VARCHAR(500) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at     DATETIME NULL,
    CONSTRAINT fk_mq_user FOREIGN KEY (to_user_id) REFERENCES users(id),
    KEY idx_mq_status (status, created_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- Denetçi paketi (gözetim zinciri)
CREATE TABLE audit_packs (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    created_by  INT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    file_name   VARCHAR(120) NOT NULL,
    sha256      CHAR(64) NOT NULL,
    size_bytes  BIGINT UNSIGNED NOT NULL,
    file_count  INT UNSIGNED NOT NULL,
    options     TEXT NOT NULL,
    CONSTRAINT fk_ap_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- Dizin (LDAP / Active Directory)
ALTER TABLE users
    ADD COLUMN auth_source ENUM('local','ldap') NOT NULL DEFAULT 'local' AFTER role,
    ADD COLUMN ldap_dn VARCHAR(500) NULL AFTER auth_source;

-- ---------------------------------------------------------------- Ayarlar
INSERT INTO settings (k, v) VALUES
('risk_appetite', '8'),
('training_target', '90');
