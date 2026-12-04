-- İlk kurulum sihirbazı. Kurum adı girilmiş (kullanımdaki) kurulumlar sihirbaza yönlendirilmez.
INSERT IGNORE INTO settings (k, v)
SELECT 'setup_done', IF(EXISTS (SELECT 1 FROM settings WHERE k = 'org_name' AND v NOT IN ('', 'Kurum Adı')), '1', '0');
