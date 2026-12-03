-- delimiter //
-- v0.3 iş kuralları. Uygulama hesabı (beyan_app) bu tetikleyicileri kaldıramaz;
-- kurallar uygulama atlanıp doğrudan SQL yazılsa da geçerlidir.

-- ------------------------------------------------------------ Varlıklar
CREATE TRIGGER trg_assets_bu BEFORE UPDATE ON assets FOR EACH ROW
BEGIN
    IF OLD.status = 'retired' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Emekliye ayrılmış varlık değiştirilemez.';
    END IF;
    -- Açık riskleri olan varlık emekliye ayrılmadan önce riskleri kapatılmalı/yeniden bağlanmalı.
    IF NEW.status = 'retired' AND EXISTS (
        SELECT 1 FROM risk_assets ra JOIN risks r ON r.id = ra.risk_id
         WHERE ra.asset_id = OLD.id AND r.status IN ('open','treating')) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Varlığa bağlı işlenmekte olan riskler var; önce riskleri kapatın ya da başka varlığa bağlayın.';
    END IF;
END
//

CREATE TRIGGER trg_assets_bd BEFORE DELETE ON assets FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Varlıklar silinemez; emekliye ayırın (imha kaydıyla).';
END
//

-- ------------------------------------------------------------ Riskler
CREATE TRIGGER trg_risks_bi BEFORE INSERT ON risks FOR EACH ROW
BEGIN
    IF NEW.status <> 'open' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Yeni risk "değerlendirildi" durumunda açılır; işleme kararı ayrıca verilir.';
    END IF;
END
//

CREATE TRIGGER trg_risks_bu BEFORE UPDATE ON risks FOR EACH ROW
BEGIN
    DECLARE appetite INT DEFAULT 8;
    DECLARE ctl_n INT DEFAULT 0;
    DECLARE acc_role VARCHAR(16);

    IF OLD.status = 'closed' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kapatılmış risk değiştirilemez; gerekirse yeni risk açın.';
    END IF;

    -- Kabul edilmiş riskin kalan değerlendirmesi, yeniden değerlendirmeye alınmadan değişemez.
    IF OLD.status = 'accepted' AND NEW.status = 'accepted' AND (
           NOT (NEW.res_likelihood <=> OLD.res_likelihood) OR NOT (NEW.res_impact <=> OLD.res_impact)
        OR NOT (NEW.treatment <=> OLD.treatment) OR NOT (NEW.likelihood <=> OLD.likelihood)
        OR NOT (NEW.impact <=> OLD.impact) OR NOT (NEW.owner_user_id <=> OLD.owner_user_id)) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kabul edilmiş riskin değerlendirmesi değiştirilemez; önce yeniden değerlendirmeye alın.';
    END IF;

    -- Kabulden çıkan riskin kabul izi temizlenir (geçmiş risk_history'de kalır).
    IF OLD.status = 'accepted' AND NEW.status <> 'accepted' THEN
        SET NEW.accepted_by = NULL, NEW.accepted_at = NULL, NEW.accepted_score = NULL;
    END IF;

    -- Azaltma kararı en az bir Ek A kontrolüne dayanmalı (6.1.3 b–c).
    IF NEW.status IN ('treating','accepted') AND NEW.treatment = 'reduce' THEN
        SELECT COUNT(*) INTO ctl_n FROM risk_controls WHERE risk_id = OLD.id;
        IF ctl_n = 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Azaltma kararı verilen riske en az bir Ek A kontrolü bağlanmalı (6.1.3 b).';
        END IF;
    END IF;

    IF NEW.status = 'accepted' AND OLD.status <> 'accepted' THEN
        -- Kalan riski risk sahibi kabul eder (6.1.3 f).
        IF NOT (NEW.accepted_by <=> NEW.owner_user_id) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kalan riski yalnızca risk sahibi kabul edebilir (6.1.3 f).';
        END IF;
        SET appetite = COALESCE((SELECT CAST(v AS UNSIGNED) FROM settings WHERE k = 'risk_appetite'), 8);
        IF NEW.res_likelihood * NEW.res_impact > appetite THEN
            SELECT role INTO acc_role FROM users WHERE id = NEW.accepted_by;
            IF acc_role NOT IN ('admin','approver') THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Risk iştahını aşan kalan risk yalnızca yönetici ya da onaylayıcı rolündeki risk sahibince kabul edilebilir.';
            END IF;
        END IF;
        SET NEW.accepted_score = NEW.res_likelihood * NEW.res_impact;
    END IF;
END
//

CREATE TRIGGER trg_risks_bd BEFORE DELETE ON risks FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riskler silinemez; gerekçesiyle kapatın.';
END
//

-- Değerlendirme geçmişi veritabanında tutulur: uygulama unutsa da kayıt düşer.
CREATE TRIGGER trg_risks_ai AFTER INSERT ON risks FOR EACH ROW
BEGIN
    INSERT INTO risk_history (risk_id, status, likelihood, impact, res_likelihood, res_impact, treatment, changed_by)
    VALUES (NEW.id, NEW.status, NEW.likelihood, NEW.impact, NEW.res_likelihood, NEW.res_impact, NEW.treatment, NEW.created_by);
END
//

CREATE TRIGGER trg_risks_au AFTER UPDATE ON risks FOR EACH ROW
BEGIN
    IF NOT (NEW.status <=> OLD.status) OR NOT (NEW.likelihood <=> OLD.likelihood) OR NOT (NEW.impact <=> OLD.impact)
       OR NOT (NEW.res_likelihood <=> OLD.res_likelihood) OR NOT (NEW.res_impact <=> OLD.res_impact)
       OR NOT (NEW.treatment <=> OLD.treatment) THEN
        INSERT INTO risk_history (risk_id, status, likelihood, impact, res_likelihood, res_impact, treatment, changed_by)
        VALUES (NEW.id, NEW.status, NEW.likelihood, NEW.impact, NEW.res_likelihood, NEW.res_impact, NEW.treatment, NEW.updated_by);
    END IF;
END
//

CREATE TRIGGER trg_risk_history_bu BEFORE UPDATE ON risk_history FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Risk geçmişi değiştirilemez.';
END
//

CREATE TRIGGER trg_risk_history_bd BEFORE DELETE ON risk_history FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Risk geçmişi silinemez.';
END
//

-- Kabul edilmiş ya da kapatılmış riskin kontrol seti, kabulün dayanağıdır: değişemez.
CREATE TRIGGER trg_risk_controls_bi BEFORE INSERT ON risk_controls FOR EACH ROW
BEGIN
    IF (SELECT status FROM risks WHERE id = NEW.risk_id) IN ('accepted','closed') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kabul edilmiş ya da kapatılmış riskin kontrolleri değiştirilemez.';
    END IF;
END
//

CREATE TRIGGER trg_risk_controls_bd BEFORE DELETE ON risk_controls FOR EACH ROW
BEGIN
    DECLARE st VARCHAR(16);
    DECLARE tr VARCHAR(16);
    SELECT status, treatment INTO st, tr FROM risks WHERE id = OLD.risk_id;
    IF st IN ('accepted','closed') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kabul edilmiş ya da kapatılmış riskin kontrolleri değiştirilemez.';
    END IF;
    IF st = 'treating' AND tr = 'reduce' AND (SELECT COUNT(*) FROM risk_controls WHERE risk_id = OLD.risk_id) <= 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Azaltılan riskin son kontrolü kaldırılamaz.';
    END IF;
END
//

-- ------------------------------------------------------------ Tedarikçiler
CREATE TRIGGER trg_suppliers_bi BEFORE INSERT ON suppliers FOR EACH ROW
BEGIN
    IF NEW.status <> 'candidate' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Yeni tedarikçi "aday" olarak açılır; değerlendirilmeden çalışılmaz (5.19).';
    END IF;
END
//

CREATE TRIGGER trg_suppliers_bu BEFORE UPDATE ON suppliers FOR EACH ROW
BEGIN
    DECLARE last_result VARCHAR(16);
    IF OLD.status = 'terminated' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'İlişkisi sonlandırılmış tedarikçi değiştirilemez.';
    END IF;
    IF NEW.status = 'active' THEN
        SET last_result = (SELECT result FROM supplier_assessments
                            WHERE supplier_id = OLD.id ORDER BY assessed_on DESC, id DESC LIMIT 1);
        IF last_result IS NULL OR last_result = 'rejected' THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tedarikçi, son güvenlik değerlendirmesi onaylı ya da koşullu onaylı olmadan etkinleştirilemez (5.19).';
        END IF;
        -- Kişisel veri işleyen tedarikçiyle veri işleme sözleşmesi ve gizlilik taahhüdü şart (KVKK m.12).
        IF NEW.data_access = 'personal' AND (NEW.cl_dpa = 0 OR NEW.cl_nda = 0) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kişisel veriye erişen tedarikçi, veri işleme sözleşmesi ve gizlilik maddesi olmadan etkinleştirilemez (KVKK m.12).';
        END IF;
        IF NEW.criticality IN ('high','critical') AND (NEW.cl_security = 0 OR NEW.cl_incident_notice = 0) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Yüksek/kritik tedarikçi sözleşmesinde güvenlik gereksinimleri ve olay bildirimi maddesi zorunlu (5.20).';
        END IF;
    END IF;
END
//

CREATE TRIGGER trg_suppliers_bd BEFORE DELETE ON suppliers FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tedarikçiler silinemez; ilişkiyi sonlandırın.';
END
//

CREATE TRIGGER trg_sa_bi BEFORE INSERT ON supplier_assessments FOR EACH ROW
BEGIN
    IF (SELECT status FROM suppliers WHERE id = NEW.supplier_id) = 'terminated' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'İlişkisi sonlandırılmış tedarikçi değerlendirilemez.';
    END IF;
    IF NEW.assessed_on > CURDATE() THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Değerlendirme tarihi ileri bir tarih olamaz.';
    END IF;
END
//

-- Değerlendirme sonrası: sonraki gözden geçirme tarihi kurulur; ret sonucunda çalışan tedarikçi askıya alınır.
CREATE TRIGGER trg_sa_ai AFTER INSERT ON supplier_assessments FOR EACH ROW
BEGIN
    UPDATE suppliers
       SET next_review = NEW.assessed_on + INTERVAL review_months MONTH,
           status = IF(NEW.result = 'rejected' AND status = 'active', 'suspended', status)
     WHERE id = NEW.supplier_id;
END
//

CREATE TRIGGER trg_sa_bu BEFORE UPDATE ON supplier_assessments FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tedarikçi değerlendirmeleri değiştirilemez; yeni değerlendirme girin.';
END
//

CREATE TRIGGER trg_sa_bd BEFORE DELETE ON supplier_assessments FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tedarikçi değerlendirmeleri silinemez.';
END
//

-- ------------------------------------------------------------ Olaylar
CREATE TRIGGER trg_incidents_bi BEFORE INSERT ON incidents FOR EACH ROW
BEGIN
    IF NEW.status <> 'new' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Olay "yeni" durumunda açılır.';
    END IF;
END
//

CREATE TRIGGER trg_incidents_bu BEFORE UPDATE ON incidents FOR EACH ROW
BEGIN
    DECLARE pending_n INT DEFAULT 0;
    IF OLD.status = 'closed' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kapatılmış olay kaydı değiştirilemez.';
    END IF;
    -- Akış: yeni → ön değerlendirme → kontrol altında → çözüldü → kapandı (ileri atlanabilir).
    -- Tek geri dönüş: çözüldü → ön değerlendirme (sorun tekrarladıysa).
    IF NOT (NEW.status = OLD.status
        OR FIELD(NEW.status, 'new','triage','contained','resolved','closed') > FIELD(OLD.status, 'new','triage','contained','resolved','closed')
        OR (OLD.status = 'resolved' AND NEW.status = 'triage')) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Geçersiz olay durum geçişi.';
    END IF;
    -- Kişisel veri ihlali işareti, Kurul'a bildirim yapıldıktan sonra kaldırılamaz.
    IF OLD.personal_data_breach = 1 AND NEW.personal_data_breach = 0 AND OLD.authority_notified_at IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kurul''a bildirilmiş ihlalin kişisel veri işareti kaldırılamaz.';
    END IF;
    IF NEW.authority_notified_at IS NOT NULL AND NEW.authority_notified_at < NEW.detected_at THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Bildirim zamanı tespit zamanından önce olamaz.';
    END IF;
    -- Zaman damgaları durumla birlikte kendiliğinden düşer.
    IF NEW.status IN ('contained','resolved','closed') AND NEW.contained_at IS NULL THEN SET NEW.contained_at = NOW(); END IF;
    IF NEW.status IN ('resolved','closed') AND NEW.resolved_at IS NULL THEN SET NEW.resolved_at = NOW(); END IF;
    IF NEW.status = 'closed' AND NEW.closed_at IS NULL THEN SET NEW.closed_at = NOW(); END IF;
    IF OLD.status = 'resolved' AND NEW.status = 'triage' THEN SET NEW.resolved_at = NULL; END IF;
    -- Bağlı düzeltici faaliyetler bitmeden olay kapanmaz.
    IF NEW.status = 'closed' THEN
        SELECT COUNT(*) INTO pending_n FROM actions WHERE incident_id = OLD.id AND status IN ('open','in_progress','done');
        IF pending_n > 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Olaya bağlı aksiyonlar doğrulanmadan olay kapatılamaz.';
        END IF;
    END IF;
END
//

CREATE TRIGGER trg_incidents_au AFTER UPDATE ON incidents FOR EACH ROW
BEGIN
    IF NOT (NEW.status <=> OLD.status) THEN
        INSERT INTO incident_events (incident_id, user_id, kind, body)
        VALUES (NEW.id, NEW.updated_by, 'status', CONCAT('Durum: ', OLD.status, ' → ', NEW.status));
    END IF;
    IF NEW.authority_notified_at IS NOT NULL AND OLD.authority_notified_at IS NULL THEN
        INSERT INTO incident_events (incident_id, user_id, kind, body)
        VALUES (NEW.id, NEW.updated_by, 'notification', CONCAT('KVKK Kurulu''na bildirildi. Ref: ', COALESCE(NEW.authority_ref, '—')));
    END IF;
END
//

CREATE TRIGGER trg_incidents_bd BEFORE DELETE ON incidents FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Olay kayıtları silinemez.';
END
//

CREATE TRIGGER trg_ie_bi BEFORE INSERT ON incident_events FOR EACH ROW
BEGIN
    IF NEW.kind <> 'status' AND (SELECT status FROM incidents WHERE id = NEW.incident_id) = 'closed' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kapatılmış olaya kayıt eklenemez.';
    END IF;
END
//

CREATE TRIGGER trg_ie_bu BEFORE UPDATE ON incident_events FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Olay zaman çizelgesi değiştirilemez.';
END
//

CREATE TRIGGER trg_ie_bd BEFORE DELETE ON incident_events FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Olay zaman çizelgesi silinemez.';
END
//

-- ------------------------------------------------------------ Personel ve eğitim
CREATE TRIGGER trg_personnel_bd BEFORE DELETE ON personnel FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Personel kaydı silinemez (eğitim ve onay geçmişi); ayrıldı olarak işaretleyin.';
END
//

CREATE TRIGGER trg_tr_bi BEFORE INSERT ON training_records FOR EACH ROW
BEGIN
    DECLARE pass INT;
    IF (SELECT status FROM personnel WHERE id = NEW.personnel_id) <> 'active' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ayrılmış personele eğitim kaydı girilemez.';
    END IF;
    IF (SELECT status FROM trainings WHERE id = NEW.training_id) <> 'active' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kullanımdan kalkmış eğitime kayıt girilemez.';
    END IF;
    IF NEW.completed_on > CURDATE() THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tamamlanma tarihi ileri bir tarih olamaz.';
    END IF;
    SELECT pass_score INTO pass FROM trainings WHERE id = NEW.training_id;
    IF pass IS NOT NULL THEN
        IF NEW.score IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Bu eğitimde geçme puanı var; sınav puanı girilmeli.';
        END IF;
        SET NEW.passed = (NEW.score >= pass);
    ELSE
        SET NEW.passed = 1;
    END IF;
END
//

CREATE TRIGGER trg_tr_bu BEFORE UPDATE ON training_records FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Eğitim kayıtları değiştirilemez; yeni kayıt girin.';
END
//

CREATE TRIGGER trg_tr_bd BEFORE DELETE ON training_records FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Eğitim kayıtları silinemez.';
END
//

CREATE TRIGGER trg_ack_bi BEFORE INSERT ON document_acks FOR EACH ROW
BEGIN
    DECLARE st VARCHAR(16);
    DECLARE ver VARCHAR(20);
    DECLARE req TINYINT;
    SELECT status, version, requires_ack INTO st, ver, req FROM documents WHERE id = NEW.document_id;
    IF st <> 'active' OR req <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Yalnızca yürürlükte ve onay gerektiren dokümanlar onaylanabilir.';
    END IF;
    IF NOT (NEW.doc_version <=> ver) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Onay, dokümanın yürürlükteki sürümü için verilmeli.';
    END IF;
    IF (SELECT status FROM personnel WHERE id = NEW.personnel_id) <> 'active' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ayrılmış personel adına onay kaydedilemez.';
    END IF;
END
//

CREATE TRIGGER trg_ack_bu BEFORE UPDATE ON document_acks FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Doküman onayları değiştirilemez.';
END
//

CREATE TRIGGER trg_ack_bd BEFORE DELETE ON document_acks FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Doküman onayları silinemez.';
END
//

-- ------------------------------------------------------------ Denetçi paketi kaydı
CREATE TRIGGER trg_ap_bu BEFORE UPDATE ON audit_packs FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Denetçi paketi kaydı değiştirilemez.';
END
//

CREATE TRIGGER trg_ap_bd BEFORE DELETE ON audit_packs FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Denetçi paketi kaydı silinemez.';
END
//
