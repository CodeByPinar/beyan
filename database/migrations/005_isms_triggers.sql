-- delimiter //
-- v0.2 iş kuralları. Uygulama hesabı bu tetikleyicileri kaldıramaz.

-- ------------------------------------------------------------ Aksiyonlar
CREATE TRIGGER trg_actions_bu BEFORE UPDATE ON actions FOR EACH ROW
BEGIN
    IF OLD.status IN ('verified','cancelled') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Doğrulanmış ya da iptal edilmiş aksiyon değiştirilemez.';
    END IF;

    IF NOT (
           OLD.status = NEW.status
        OR (OLD.status = 'open'        AND NEW.status IN ('in_progress','done','cancelled'))
        OR (OLD.status = 'in_progress' AND NEW.status IN ('open','done','cancelled'))
        OR (OLD.status = 'done'        AND NEW.status IN ('in_progress','verified'))
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Geçersiz aksiyon durum geçişi.';
    END IF;

    -- Tamamlanmış aksiyonun içeriği doğrulama beklerken değiştirilemez.
    IF OLD.status = 'done' AND NEW.status IN ('done','verified') AND (
           NOT (NEW.title <=> OLD.title) OR NOT (NEW.due_date <=> OLD.due_date)
        OR NOT (NEW.owner_user_id <=> OLD.owner_user_id) OR NOT (NEW.completion_note <=> OLD.completion_note)
        OR NOT (NEW.completed_by <=> OLD.completed_by)) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Doğrulama bekleyen aksiyon düzenlenemez; önce yeniden açın.';
    END IF;

    -- Etkinliği, aksiyonu tamamlayan kişi doğrulayamaz.
    IF NEW.status = 'verified' AND NEW.verified_by <=> NEW.completed_by THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Görevler ayrılığı: aksiyonu tamamlayan kişi etkinliğini doğrulayamaz.';
    END IF;

    -- Yeniden açılan aksiyonun tamamlama izleri temizlenir.
    IF OLD.status = 'done' AND NEW.status = 'in_progress' THEN
        SET NEW.completed_by = NULL, NEW.completed_at = NULL;
    END IF;
END
//

CREATE TRIGGER trg_actions_bd BEFORE DELETE ON actions FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Aksiyonlar silinemez; iptal edin.';
END
//

-- ------------------------------------------------------------ İç denetim
CREATE TRIGGER trg_audits_bu BEFORE UPDATE ON audits FOR EACH ROW
BEGIN
    IF OLD.status IN ('completed','cancelled') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tamamlanmış ya da iptal edilmiş denetim değiştirilemez.';
    END IF;
END
//

CREATE TRIGGER trg_audits_bd BEFORE DELETE ON audits FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Denetim kayıtları silinemez; iptal edin.';
END
//

CREATE TRIGGER trg_findings_bi BEFORE INSERT ON audit_findings FOR EACH ROW
BEGIN
    IF (SELECT status FROM audits WHERE id = NEW.audit_id) IN ('completed','cancelled') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tamamlanmış ya da iptal edilmiş denetime bulgu eklenemez.';
    END IF;
END
//

CREATE TRIGGER trg_findings_bu BEFORE UPDATE ON audit_findings FOR EACH ROW
BEGIN
    DECLARE verified_n INT;
    DECLARE pending_n INT;

    IF OLD.status = 'closed' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kapatılmış bulgu değiştirilemez.';
    END IF;

    -- Uygunsuzluk, ancak düzeltici faaliyeti doğrulandıktan sonra kapatılabilir (10.2).
    IF NEW.status = 'closed' AND NEW.type IN ('major_nc','minor_nc') THEN
        SELECT SUM(status = 'verified'), SUM(status IN ('open','in_progress','done'))
          INTO verified_n, pending_n
          FROM actions WHERE finding_id = OLD.id;
        IF COALESCE(verified_n, 0) = 0 OR COALESCE(pending_n, 0) > 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Uygunsuzluk, düzeltici faaliyetleri doğrulanmadan kapatılamaz.';
        END IF;
    END IF;
END
//

CREATE TRIGGER trg_findings_bd BEFORE DELETE ON audit_findings FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Denetim bulguları silinemez.';
END
//

-- ------------------------------------------------------------ Yönetimin gözden geçirmesi
CREATE TRIGGER trg_reviews_bu BEFORE UPDATE ON reviews FOR EACH ROW
BEGIN
    IF OLD.status = 'closed' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kapatılmış yönetim gözden geçirmesi değiştirilemez.';
    END IF;
END
//

CREATE TRIGGER trg_reviews_bd BEFORE DELETE ON reviews FOR EACH ROW
BEGIN
    IF OLD.status = 'closed' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kapatılmış yönetim gözden geçirmesi silinemez.';
    END IF;
END
//

-- ------------------------------------------------------------ Kontrol testleri: yalnızca eklenebilir
CREATE TRIGGER trg_tests_bu BEFORE UPDATE ON control_tests FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Test kayıtları değiştirilemez; yeni test kaydı girin.';
END
//

CREATE TRIGGER trg_tests_bd BEFORE DELETE ON control_tests FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Test kayıtları silinemez.';
END
//
