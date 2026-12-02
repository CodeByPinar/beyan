-- delimiter //
-- Bu dosyadaki ifadeler "//" satırlarıyla ayrılır (bin/migrate.php).
--
-- Değiştirilemezlik kuralları veritabanında yaşar. Hata mesajları
-- SQLSTATE 45000 ile döner; uygulama bunları kullanıcıya olduğu gibi gösterir.

CREATE TRIGGER trg_entries_bi BEFORE INSERT ON soa_entries FOR EACH ROW
BEGIN
    IF (SELECT status FROM soa_versions WHERE id = NEW.soa_version_id) <> 'draft' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Yalnızca taslak sürüme kayıt eklenebilir.';
    END IF;
END
//

CREATE TRIGGER trg_entries_bu BEFORE UPDATE ON soa_entries FOR EACH ROW
BEGIN
    IF NEW.soa_version_id <> OLD.soa_version_id OR NEW.control_id <> OLD.control_id THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kaydın sürümü ya da kontrolü değiştirilemez.';
    END IF;
    IF (SELECT status FROM soa_versions WHERE id = OLD.soa_version_id) <> 'draft' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Onaya sunulmuş ya da onaylanmış bir SoA değiştirilemez.';
    END IF;
END
//

CREATE TRIGGER trg_entries_bd BEFORE DELETE ON soa_entries FOR EACH ROW
BEGIN
    IF (SELECT status FROM soa_versions WHERE id = OLD.soa_version_id) <> 'draft' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Onaya sunulmuş ya da onaylanmış bir SoA kaydı silinemez.';
    END IF;
END
//

CREATE TRIGGER trg_versions_bi BEFORE INSERT ON soa_versions FOR EACH ROW
BEGIN
    IF NEW.status <> 'draft' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Yeni sürüm yalnızca taslak olarak açılabilir.';
    END IF;
END
//

CREATE TRIGGER trg_versions_bu BEFORE UPDATE ON soa_versions FOR EACH ROW
BEGIN
    DECLARE incomplete INT;
    DECLARE total INT;

    IF OLD.status = 'superseded' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Yerini yeni sürüme bırakmış bir SoA değiştirilemez.';
    END IF;

    -- Onaylı sürümde değişebilecek TEK şey: durumun 'superseded' olması.
    IF OLD.status = 'approved' THEN
        IF NEW.status <> 'superseded'
           OR NOT (NEW.version_no     <=> OLD.version_no)
           OR NOT (NEW.scope_text     <=> OLD.scope_text)
           OR NOT (NEW.content_sha256 <=> OLD.content_sha256)
           OR NOT (NEW.approved_by    <=> OLD.approved_by)
           OR NOT (NEW.approved_at    <=> OLD.approved_at)
           OR NOT (NEW.submitted_by   <=> OLD.submitted_by)
           OR NOT (NEW.submitted_at   <=> OLD.submitted_at)
           OR NOT (NEW.created_by     <=> OLD.created_by)
           OR NOT (NEW.based_on_id    <=> OLD.based_on_id) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Onaylanmış bir SoA değiştirilemez; yeni sürüm açın.';
        END IF;
    END IF;

    -- İzin verilen geçişler
    IF NOT (
           (OLD.status = 'draft'     AND NEW.status IN ('draft','in_review'))
        OR (OLD.status = 'in_review' AND NEW.status IN ('draft','approved'))
        OR (OLD.status = 'approved'  AND NEW.status = 'superseded')
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Geçersiz durum geçişi.';
    END IF;

    IF OLD.status = 'in_review' AND NEW.status = 'in_review' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'İncelemedeki sürüm düzenlenemez.';
    END IF;

    IF OLD.status = 'draft' AND NEW.status = 'in_review' AND NEW.submitted_by IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Onaya sunan kullanıcı belirtilmeli.';
    END IF;

    IF OLD.status = 'in_review' AND NEW.status = 'approved' THEN
        -- ISO 27001 5.3 Görevler ayrılığı: sunan kişi kendi sunduğunu onaylayamaz.
        IF NEW.approved_by <=> NEW.submitted_by THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Görevler ayrılığı: onaya sunan kişi aynı sürümü onaylayamaz.';
        END IF;

        SELECT COUNT(*) INTO total FROM soa_entries WHERE soa_version_id = OLD.id;
        IF total <> (SELECT COUNT(*) FROM controls) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'SoA tüm kontrolleri içermiyor.';
        END IF;

        SELECT COUNT(*) INTO incomplete FROM soa_entries
         WHERE soa_version_id = OLD.id
           AND (   applicable IS NULL
                OR justification IS NULL OR TRIM(justification) = ''
                OR (applicable = 1 AND (impl_status IS NULL
                    OR reason_risk + reason_legal + reason_contract + reason_business = 0)));
        IF incomplete > 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Eksik kayıt varken SoA onaylanamaz.';
        END IF;
    END IF;
END
//

CREATE TRIGGER trg_versions_bd BEFORE DELETE ON soa_versions FOR EACH ROW
BEGIN
    IF OLD.status <> 'draft' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Yalnızca taslak sürüm silinebilir.';
    END IF;
END
//

CREATE TRIGGER trg_audit_bu BEFORE UPDATE ON audit_log FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Denetim izi değiştirilemez.';
END
//

CREATE TRIGGER trg_audit_bd BEFORE DELETE ON audit_log FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Denetim izi silinemez.';
END
//
