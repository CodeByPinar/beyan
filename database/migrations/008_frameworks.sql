-- Mevzuat ve çerçeve eşlemesi: başlangıç verisi.
--
-- TELİF VE DOĞRULUK NOTU: Başlıklar projenin kendi kısa Türkçe özetleridir;
-- resmî metin değildir. Gereksinim → kontrol eşlemeleri Beyan'ın önerisidir ve
-- kurum tarafından gözden geçirilmelidir (arayüzden düzenlenebilir). Rehber'in
-- tedbir düzeyindeki tam listesi CSV ile içe aktarılabilir (/compliance).

INSERT INTO frameworks (code, name, issuer, version_label, description) VALUES
('BIG-REHBER', 'Bilgi ve İletişim Güvenliği Rehberi', 'Cumhurbaşkanlığı Dijital Dönüşüm Ofisi', '2020 — ana başlıklar',
 'Kamu kurumları ve kritik altyapı işletmecileri için tedbirler. Bu kayıt ana başlık düzeyindedir; tedbir düzeyindeki liste CSV ile yüklenebilir.'),
('KVKK-TIT', 'KVKK teknik ve idari tedbirler', 'Kişisel Verileri Koruma Kurumu', 'Kişisel Veri Güvenliği Rehberi esas alınarak',
 '6698 sayılı Kanun m.12 kapsamında veri sorumlusunun alması gereken tedbirler.'),
('NIST-CSF-2', 'NIST Cybersecurity Framework', 'NIST (ABD)', '2.0 (2024) — kategori düzeyi',
 'Yönet, Tanımla, Koru, Tespit Et, Müdahale Et, Kurtar işlevlerindeki 22 kategori.');

CREATE TABLE fw_seed (
    fw       VARCHAR(20),
    ref      VARCHAR(40),
    grp      VARCHAR(120),
    title    VARCHAR(300),
    sort_key INT,
    codes    VARCHAR(500),
    clauses  VARCHAR(200)
) ENGINE=InnoDB;

INSERT INTO fw_seed VALUES
-- Bilgi ve İletişim Güvenliği Rehberi
('BIG-REHBER', '3.1', 'Varlık grubu güvenlik tedbirleri', 'Ağ ve sistem güvenliği', 310, '8.8,8.9,8.15,8.16,8.20,8.21,8.22', ''),
('BIG-REHBER', '3.2', 'Varlık grubu güvenlik tedbirleri', 'Uygulama ve veri güvenliği', 320, '8.11,8.12,8.13,8.24,8.25,8.26,8.28', ''),
('BIG-REHBER', '3.3', 'Varlık grubu güvenlik tedbirleri', 'Taşınabilir cihaz ve ortam güvenliği', 330, '6.7,7.10,8.1', ''),
('BIG-REHBER', '3.4', 'Varlık grubu güvenlik tedbirleri', 'Nesnelerin interneti (IoT) cihazlarının güvenliği', 340, '8.1,8.9,8.20', ''),
('BIG-REHBER', '3.5', 'Varlık grubu güvenlik tedbirleri', 'Personel güvenliği', 350, '6.1,6.2,6.3,6.4,6.5,6.6', '7.2,7.3'),
('BIG-REHBER', '3.6', 'Varlık grubu güvenlik tedbirleri', 'Fiziksel mekânların güvenliği', 360, '7.1,7.2,7.3,7.4,7.5,7.8,7.11', ''),
('BIG-REHBER', '4.1', 'Uygulama ve teknoloji alanları', 'Kişisel verilerin güvenliği', 410, '5.34,8.11,8.12', ''),
('BIG-REHBER', '4.2', 'Uygulama ve teknoloji alanları', 'Anlık mesajlaşma güvenliği', 420, '5.14,6.7', ''),
('BIG-REHBER', '4.3', 'Uygulama ve teknoloji alanları', 'Bulut bilişim güvenliği', 430, '5.23', ''),
('BIG-REHBER', '4.4', 'Uygulama ve teknoloji alanları', 'Kripto uygulamaları güvenliği', 440, '8.24', ''),
('BIG-REHBER', '4.5', 'Uygulama ve teknoloji alanları', 'Kritik altyapılar sektörel güvenlik', 450, '5.29,5.30,8.14', ''),
('BIG-REHBER', '4.6', 'Uygulama ve teknoloji alanları', 'Yeni gelişmeler ve teknolojiler', 460, '5.7', ''),
('BIG-REHBER', '5',   'Sıkılaştırma tedbirleri', 'İşletim sistemi, veritabanı ve sunucu sıkılaştırması', 500, '8.9,8.19', ''),
-- KVKK
('KVKK-TIT', 'İ-01', 'İdari tedbirler', 'Kişisel veri işleme envanterinin hazırlanması', 101, '5.9,5.12,5.34', ''),
('KVKK-TIT', 'İ-02', 'İdari tedbirler', 'Kurumsal politikalar (erişim, bilgi güvenliği, kullanım, saklama ve imha)', 102, '5.1,5.10,5.34', '5.2'),
('KVKK-TIT', 'İ-03', 'İdari tedbirler', 'Veri işleyenlerle sözleşme ve veri güvenliği hükümleri', 103, '5.19,5.20', ''),
('KVKK-TIT', 'İ-04', 'İdari tedbirler', 'Gizlilik taahhütnameleri', 104, '6.6', ''),
('KVKK-TIT', 'İ-05', 'İdari tedbirler', 'Çalışanlara eğitim ve farkındalık çalışmaları', 105, '6.3', '7.2,7.3'),
('KVKK-TIT', 'İ-06', 'İdari tedbirler', 'Kurum içi periyodik ve rastgele denetimler', 106, '5.35,5.36', '9.2'),
('KVKK-TIT', 'İ-07', 'İdari tedbirler', 'Risk analizleri', 107, '5.34', '6.1.2,8.2'),
('KVKK-TIT', 'İ-08', 'İdari tedbirler', 'Görev değişikliği ve işten ayrılmada yetkilerin kaldırılması', 108, '5.18,6.5', ''),
('KVKK-TIT', 'İ-09', 'İdari tedbirler', 'Disiplin düzenlemeleri', 109, '6.4', ''),
('KVKK-TIT', 'İ-10', 'İdari tedbirler', 'Veri ihlali müdahale ve 72 saatte bildirim süreci', 110, '5.5,5.24,5.26,6.8', ''),
('KVKK-TIT', 'İ-11', 'İdari tedbirler', 'Saklama ve imha süreleri', 111, '5.33,8.10', ''),
('KVKK-TIT', 'İ-12', 'İdari tedbirler', 'Veri sorumluları siciline (VERBİS) kayıt', 112, '5.31', ''),
('KVKK-TIT', 'T-01', 'Teknik tedbirler', 'Yetki matrisi ve erişim kontrolü', 201, '5.15,5.18,8.3', ''),
('KVKK-TIT', 'T-02', 'Teknik tedbirler', 'Kullanıcı hesap ve kimlik doğrulama yönetimi', 202, '5.16,5.17,8.5', ''),
('KVKK-TIT', 'T-03', 'Teknik tedbirler', 'Erişim ve işlem kayıtlarının (log) tutulması', 203, '8.15', ''),
('KVKK-TIT', 'T-04', 'Teknik tedbirler', 'Kayıtların düzenli izlenmesi ve olağan dışı erişimlerin tespiti', 204, '8.16', ''),
('KVKK-TIT', 'T-05', 'Teknik tedbirler', 'Ağ güvenliği ve güvenlik duvarı', 205, '8.20,8.21,8.22', ''),
('KVKK-TIT', 'T-06', 'Teknik tedbirler', 'Uygulama güvenliği', 206, '8.25,8.26,8.28', ''),
('KVKK-TIT', 'T-07', 'Teknik tedbirler', 'Şifreleme ve anahtar yönetimi', 207, '8.24', ''),
('KVKK-TIT', 'T-08', 'Teknik tedbirler', 'Sızma testi ve zafiyet taraması', 208, '8.8', ''),
('KVKK-TIT', 'T-09', 'Teknik tedbirler', 'Saldırı tespit ve önleme', 209, '8.16,8.20', ''),
('KVKK-TIT', 'T-10', 'Teknik tedbirler', 'Zararlı yazılımdan korunma', 210, '8.7', ''),
('KVKK-TIT', 'T-11', 'Teknik tedbirler', 'Veri maskeleme', 211, '8.11', ''),
('KVKK-TIT', 'T-12', 'Teknik tedbirler', 'Veri kaybı önleme', 212, '8.12', ''),
('KVKK-TIT', 'T-13', 'Teknik tedbirler', 'Yedekleme ve yedeklerin güvenliği', 213, '8.13', ''),
('KVKK-TIT', 'T-14', 'Teknik tedbirler', 'Güvenli silme, yok etme ve anonim hale getirme', 214, '7.14,8.10', ''),
('KVKK-TIT', 'T-15', 'Teknik tedbirler', 'Taşınabilir bellek ve uç nokta cihaz güvenliği', 215, '7.10,8.1', ''),
('KVKK-TIT', 'T-16', 'Teknik tedbirler', 'Fiziksel ortam güvenliği', 216, '7.1,7.2,7.3', ''),
('KVKK-TIT', 'T-17', 'Teknik tedbirler', 'Güncelleme ve yama yönetimi', 217, '8.8,8.19', ''),
('KVKK-TIT', 'T-18', 'Teknik tedbirler', 'Özel nitelikli kişisel veriler için ek tedbirler', 218, '5.12,5.34,8.24', ''),
('KVKK-TIT', 'T-19', 'Teknik tedbirler', 'Bulut ortamında saklanan verilerin güvenliği', 219, '5.23', ''),
-- NIST CSF 2.0
('NIST-CSF-2', 'GV.OC', 'Yönet (GV)', 'Kurumsal bağlam', 101, '5.31', '4.1,4.2'),
('NIST-CSF-2', 'GV.RM', 'Yönet (GV)', 'Risk yönetimi stratejisi', 102, '', '6.1.1,6.1.2,6.1.3'),
('NIST-CSF-2', 'GV.RR', 'Yönet (GV)', 'Roller, sorumluluklar ve yetkiler', 103, '5.2,5.3,5.4', '5.3'),
('NIST-CSF-2', 'GV.PO', 'Yönet (GV)', 'Politika', 104, '5.1', '5.2'),
('NIST-CSF-2', 'GV.OV', 'Yönet (GV)', 'Gözetim', 105, '5.35', '9.1,9.3'),
('NIST-CSF-2', 'GV.SC', 'Yönet (GV)', 'Siber güvenlik tedarik zinciri risk yönetimi', 106, '5.19,5.20,5.21,5.22,5.23', ''),
('NIST-CSF-2', 'ID.AM', 'Tanımla (ID)', 'Varlık yönetimi', 201, '5.9,5.10,5.11,5.12,5.13', ''),
('NIST-CSF-2', 'ID.RA', 'Tanımla (ID)', 'Risk değerlendirmesi', 202, '5.7,8.8', '6.1.2,8.2'),
('NIST-CSF-2', 'ID.IM', 'Tanımla (ID)', 'İyileştirme', 203, '5.27,5.35', '10.1,10.2'),
('NIST-CSF-2', 'PR.AA', 'Koru (PR)', 'Kimlik yönetimi, kimlik doğrulama ve erişim kontrolü', 301, '5.15,5.16,5.17,5.18,7.2,8.2,8.3,8.5', ''),
('NIST-CSF-2', 'PR.AT', 'Koru (PR)', 'Farkındalık ve eğitim', 302, '6.3', '7.2,7.3'),
('NIST-CSF-2', 'PR.DS', 'Koru (PR)', 'Veri güvenliği', 303, '5.14,8.10,8.11,8.12,8.13,8.24', ''),
('NIST-CSF-2', 'PR.PS', 'Koru (PR)', 'Platform güvenliği', 304, '8.7,8.8,8.9,8.15,8.19,8.25,8.28', ''),
('NIST-CSF-2', 'PR.IR', 'Koru (PR)', 'Teknoloji altyapısının dayanıklılığı', 305, '5.30,7.11,8.6,8.14,8.20,8.21,8.22', ''),
('NIST-CSF-2', 'DE.CM', 'Tespit et (DE)', 'Sürekli izleme', 401, '7.4,8.7,8.15,8.16', ''),
('NIST-CSF-2', 'DE.AE', 'Tespit et (DE)', 'Olumsuz olay analizi', 402, '5.25,6.8,8.16', ''),
('NIST-CSF-2', 'RS.MA', 'Müdahale et (RS)', 'Olay yönetimi', 501, '5.24,5.26', ''),
('NIST-CSF-2', 'RS.AN', 'Müdahale et (RS)', 'Olay analizi', 502, '5.25,5.27,5.28', ''),
('NIST-CSF-2', 'RS.CO', 'Müdahale et (RS)', 'Olay müdahalesinde raporlama ve iletişim', 503, '5.5,5.26,6.8', ''),
('NIST-CSF-2', 'RS.MI', 'Müdahale et (RS)', 'Olay etkisinin azaltılması', 504, '5.26', ''),
('NIST-CSF-2', 'RC.RP', 'Kurtar (RC)', 'Kurtarma planının yürütülmesi', 601, '5.29,5.30,8.13,8.14', ''),
('NIST-CSF-2', 'RC.CO', 'Kurtar (RC)', 'Kurtarma sürecinde iletişim', 602, '5.5,5.26', '');

INSERT INTO fw_requirements (framework_id, ref, grp, title, sort_key)
SELECT f.id, s.ref, s.grp, s.title, s.sort_key FROM fw_seed s JOIN frameworks f ON f.code = s.fw;

INSERT INTO fw_mappings (requirement_id, control_id)
SELECT r.id, c.id
  FROM fw_seed s
  JOIN frameworks f ON f.code = s.fw
  JOIN fw_requirements r ON r.framework_id = f.id AND r.ref = s.ref
  JOIN controls c ON FIND_IN_SET(c.code, s.codes) > 0;

INSERT INTO fw_clause_map (requirement_id, clause_id)
SELECT r.id, cl.id
  FROM fw_seed s
  JOIN frameworks f ON f.code = s.fw
  JOIN fw_requirements r ON r.framework_id = f.id AND r.ref = s.ref
  JOIN clauses cl ON FIND_IN_SET(cl.code, s.clauses) > 0;

DROP TABLE fw_seed;
