# Beyan

**ISO/IEC 27001:2022 BGYS uyum platformu.** Merkezinde Uygulanabilirlik Bildirgesi (SoA) var: 93 Ek A kontrolü için karar, gerekçe, uygulama durumu, sorumlu ve kanıt; sürümlü, onaylı ve **onaydan sonra değiştirilemeyen**. Etrafında belgelendirme denetiminin sorduğu her şey: 4–10. maddeler, kontrol etkinlik testleri, iç denetim ve bulgular, düzeltici faaliyetler, doküman kaydı, yönetimin gözden geçirmesi ve **denetime hazırlık skoru**.

PHP 8.3 + MariaDB ile yazıldı; framework, Composer bağımlılığı ya da CDN kullanmıyor. Ubuntu Server 24.04 LTS üzerinde tek komutla kurulur.

> RiskOps "neyden korkuyoruz?" sorusunu yanıtlar. Beyan ise "buna karşı ne yapıyoruz ve bunu kanıtlayabiliyor muyuz?" sorusunu.

---

## Bu araç ne değildir

| Değildir | Neden |
|---|---|
| Doküman editörü | Politikaların kaydını, sürümünü, onayını ve gözden geçirmesini tutar; içeriği yazmaz |
| Belgelendirme kuruluşu | İç denetimi ve bulguları kayda alır, denetçiye hazır dosya sunar; dış denetçinin yerine geçmez |
| Risk yönetim aracı | Risk [RiskOps](https://github.com/CodeByPinar/riskops)'ta yaşar; burada yalnızca o riske bağlantı tutulur |
| ISO standardının kopyası | Standart metni telifli; depoda yalnızca kontrol numaraları ve kısa başlıklar var ([aşağıda](#telif)) |

---

## Modüller

| Modül | Standart | Ne yapar |
|---|---|---|
| **Ek A kontrolleri ve SoA** | 6.1.3 d | 93 kontrol, sürümlü SoA, onay akışı, SHA-256 bütünlük özeti, sürüm farkı, yazdırılabilir belge |
| **Maddeler 4–10** | 4–10 | 25 zorunlu şart; durum, sorumlu, “nasıl karşılanıyor” açıklaması, kanıt ve doküman bağlantısı |
| **Kontrol testleri** | 9.1 | Test planı (sıklık, yöntem, test eden), yalnızca eklenebilir test kayıtları; “etkin değil” sonucu otomatik aksiyon açar |
| **İç denetimler** | 9.2 | Denetim programı, bulgular (büyük/küçük uygunsuzluk, gözlem, iyileştirme fırsatı), denetçi bağımsızlığı uyarısı, denetim raporu |
| **Aksiyonlar** | 10.1–10.2 | Düzeltici faaliyet: kök neden, termin, **etkinlik doğrulaması** (tamamlayandan farklı kişi); denetim, test, YGG ve risk kaynaklı |
| **Dokümanlar** | 7.5 | Politika/prosedür kaydı: sürüm, sınıf, sahibi, onay (sahibi onaylayamaz), periyodik gözden geçirme |
| **Yönetimin gözden geçirmesi** | 9.3 | 9.3.2 a–g girdileri (a ve d sistemden önceden doldurulur), kararlar, tutanak; kapandıktan sonra değiştirilemez |
| **Raporlar** | — | Hazırlık skoru, yönetici özeti, boşluk analizi, SoA CSV dışa/içe aktarma, aksiyon CSV |
| **Benim işlerim · Arama** | — | Kişiye atanmış kontrol, aksiyon, test, doküman ve onaylar; tüm modüllerde tek kutudan arama |
| **REST API · 2FA** | — | Salt okunur API (Bearer anahtar); TOTP iki aşamalı doğrulama, rol bazında zorunlu kılınabilir |

### Denetime hazırlık skoru

0–100 arası bir yönetim göstergesi (belgelendirme kararı değildir):

| Bileşen | Ağırlık | Ölçüt |
|---|---|---|
| Ek A kontrolleri | 35 | Uygulanabilir kontrollerde uygulandı = 1, kısmen = 0,5 |
| 4–10. maddeler | 25 | Karşılandı = 1, kısmen = 0,5 |
| Kontrol testleri | 15 | Test planı olan kontrollerde zamanında ve etkin = 1, kısmen etkin = 0,5 |
| Aksiyon takibi | 15 | Açık aksiyonlardan gecikmemiş olanların oranı |
| Dokümanlar | 10 | Yürürlükte ve gözden geçirme tarihi geçmemiş olanların oranı |

Ceza: açık her büyük uygunsuzluk −10 (en çok −30), her kritik tutarsızlık −5 (en çok −20). Ayrıca 1. aşama denetimini doğrudan durduracak **engelleyiciler** listelenir: onaylı SoA yok, son 12 ayda iç denetim ya da yönetim gözden geçirmesi yok, açık büyük uygunsuzluk, karşılanmamış madde, yürürlükte politika yok.

---

## Öne çıkanlar

**Onaylı SoA değiştirilemez — ve bu kural veritabanında**
- Onaylı ya da incelemedeki bir sürümün kayıtlarını değiştiren, silen ya da kayıt ekleyen her SQL ifadesi **tetikleyiciler tarafından reddedilir** ([`002_triggers.sql`](database/migrations/002_triggers.sql)).
- Uygulamanın veritabanı hesabının `TRIGGER`, `DROP`, `ALTER` yetkisi **yoktur**. Uygulama ele geçirilse bile tetikleyiciler kaldırılamaz ([`users.sql`](deploy/mariadb/users.sql)).
- Onay anında içeriğin kanonik JSON'undan **SHA-256 özeti** hesaplanır ve belgenin altına basılır. `Doğrula` sayfası özeti yeniden hesaplar. İndirilen JSON üzerinde `sha256sum` çalıştırarak doğrulama uygulamadan bağımsız da yapılabilir.

**İş kuralları veritabanı seviyesinde**
- Aynı anda yalnızca **bir** açık (taslak ya da incelemede) sürüm bulunabilir: `UNIQUE` kısıtı üretilmiş bir kolon üzerinde.
- Eksik kaydı olan sürüm onaylanamaz: karar, gerekçe ve uygulanabilir kontrollerde durum ile dahil etme gerekçesi zorunlu.
- **Görevler ayrılığı (Ek A 5.3):** Sürümü onaya sunan kişi aynı sürümü onaylayamaz.
- Hariç tutulan bir kontrolün uygulama durumu ya da dahil etme gerekçesi olamaz (`CHECK`).
- Denetim izi yalnızca eklenebilir; `UPDATE` ve `DELETE` tetikleyicilerle engelli.
- **Aksiyonun etkinliğini, aksiyonu tamamlayan kişi doğrulayamaz.** Doğrulanan ya da iptal edilen aksiyon değiştirilemez; aksiyonlar silinemez ([`005_isms_triggers.sql`](database/migrations/005_isms_triggers.sql)).
- **Uygunsuzluk, doğrulanmış bir düzeltici faaliyet olmadan kapatılamaz;** bekleyen aksiyonu varken de kapatılamaz. Kapanan bulgu değiştirilemez, bulgular silinemez.
- Tamamlanmış denetime bulgu eklenemez; tamamlanmış denetim değiştirilemez.
- Kontrol test kayıtları yalnızca eklenebilir. Kapatılmış yönetim gözden geçirmesi değiştirilemez; yedi girdi ve kararlar dolmadan kapatılamaz (`CHECK`).

**Tutarlılık denetimi**: denetçinin ilk soracakları
| Seviye | Bulgu |
|---|---|
| 🔴 Kritik | Kapsam dışı bırakılmış, ama açık bir riskin azaltımı bu kontrole dayanıyor · Kontrolde açık büyük uygunsuzluk var |
| 🟠 Yüksek | "Uygulandı" denmiş, ama geçerli kanıtı yok · "Uygulandı" denmiş, ama son testi "etkin değil" · Hedef tarihi geçmiş · Yüksek öncelikli aksiyon gecikmiş |
| 🟡 Orta | Bağlı kanıtın süresi dolmuş ya da dolmak üzere · Kontrol testi vadesi geçmiş · Doküman gözden geçirmesi gecikmiş |
| 🔵 Düşük | Sorumlu atanmamış · Tamamlanmamış, ama hedef tarihi yok |

**Diğer**
- "Risk" dahil etme gerekçesi elle seçilmez: kontrol açık bir riske bağlıysa otomatik işaretlenir.
- Sürüm karşılaştırma: iki sürüm arasında hangi kontrolün hangi alanı değişti.
- A4 yatay yazdırılabilir SoA; onaysız sürümlerde filigran.
- Kanıtlar web kökünün dışında, rastgele adlarla saklanır. Dosya içeriği uzantıyla eşleşmezse reddedilir. Her indirme denetim izine yazılır.
- Sıkı CSP (`default-src 'self'`); satır içi stil ya da betik yok. JavaScript kapalıyken de çalışır.
- Rol tabanlı yetki: Yönetici · Düzenleyici · Onaylayıcı · İzleyici.
- Arayüz: ikonlu gruplu kenar çubuğu, üst çubukta genel arama (`/` kısayolu), açık / koyu tema (seçilmezse sistem teması), dar ekranda çekmece menü. Yazı tipi ve ikonlar dahil hiçbir dış kaynak yüklenmez.

---

## Kurulum: Ubuntu Server 24.04 LTS

Temiz bir Ubuntu Server 24.04 sanal makinesinde (VirtualBox, Hyper-V, VMware ya da Proxmox):

```bash
sudo apt-get install -y git
git clone https://github.com/CodeByPinar/beyan.git
cd beyan
sudo ./deploy/install.sh --domain beyan.kurum.local --admin-email ben@kurum.local
```

Betik şunları yapar:

1. Nginx, PHP-FPM 8.3 ve MariaDB 10.11'i Ubuntu'nun resmî depolarından kurar.
2. Kodu `root` sahipliğinde `/opt/beyan`'a kopyalar; uygulama kendi kodunu değiştiremez.
3. Biri migration, biri uygulama için olmak üzere iki ayrı veritabanı hesabı açar; parolaları rastgele üretir ve `/etc/beyan/config.php` dosyasına (640) yazar.
4. `beyan` kullanıcısıyla çalışan ayrı bir PHP-FPM havuzu kurar (`open_basedir`, tehlikeli fonksiyonlar kapalı).
5. Nginx'te yalnızca `public/` klasörünü yayınlar; `index.php` dışındaki hiçbir `.php` dosyası çalıştırılamaz.
6. Kendinden imzalı TLS sertifikası üretir (alan adınız varsa `certbot --nginx` kullanın).
7. Üç systemd zamanlayıcısını etkinleştirir: kanıt süresi denetimi, gece yedeği ve RiskOps senkronu.
8. UFW'de yalnızca SSH ve HTTP/HTTPS'e izin verir.
9. İlk yöneticiyi açar; geçici parola ekrana **bir kez** yazılır.

Betik idempotenttir: güncelleme için `git pull && sudo ./deploy/install.sh` yeterli.

**Demo kurulum** (sunum için; yönetici yerine hayali "Örnek Lojistik A.Ş." verisini yükler):

```bash
sudo ./deploy/install.sh --domain localhost --demo
```

| Demo kullanıcısı | Rol |
|---|---|
| `admin@ornek-lojistik.test` | Yönetici |
| `ayse@ornek-lojistik.test` | Düzenleyici (v1'i onaya sunan) |
| `mehmet@ornek-lojistik.test` | Onaylayıcı |
| `zeynep@ornek-lojistik.test` | Düzenleyici (v2 taslağı) |
| `denetci@ornek-lojistik.test` | İzleyici |

Hepsinin parolası `demo-parola-2026`. Demo verisi boş olmayan bir veritabanına yüklenmez.

Demo; 25 maddenin değerlendirmesini, 6 dokümanı (biri taslak, birinin gözden geçirmesi gecikmiş), 5 test planını (biri “etkin değil”, biri hiç test edilmemiş), bulguları kapanmış ve açık kalmış bir iç denetimi, kapatılmış bir yönetim gözden geçirmesini ve her durumda aksiyonları içerir. Hazırlık skoru bu yüzden “Eksikler var” çıkar.

### Dizinler

| Yol | İçerik | Sahip / izin |
|---|---|---|
| `/opt/beyan` | Kod | `root`, uygulama yazamaz |
| `/opt/beyan/public` | Web'e açık tek klasör | |
| `/etc/beyan/config.php` | Veritabanı parolaları | `root:beyan` 640 |
| `/var/lib/beyan/evidence` | Kanıt dosyaları (web kökü dışında) | `beyan` 750 |
| `/var/backups/beyan` | Gece yedekleri (14 gün) | `root` 700 |

### Zamanlanmış işler

```bash
systemctl list-timers 'beyan-*'
journalctl -u beyan-evidence-check.service
```

| Zamanlayıcı | Ne zaman | Ne yapar |
|---|---|---|
| `beyan-evidence-check` | Her gün 08:00 | Süresi dolan kanıtları listeler; `notify_email` ayarlıysa e-posta atar |
| `beyan-backup` | Her gece 03:15 | `mariadb-dump --triggers` + kanıt arşivi + `SHA256SUMS` |
| `beyan-riskops-sync` | Her gece 02:30 | Bağlı risklerin başlık ve durumunu RiskOps'tan tazeler |

### Yedekten geri dönüş

```bash
cd /var/backups/beyan/<tarih>
sha256sum -c SHA256SUMS
gunzip -c beyan.sql.gz | sudo mariadb beyan
sudo tar -C /var/lib/beyan -xzf evidence.tar.gz
```

---

## RiskOps bağlantısı

İsteğe bağlıdır. `/etc/beyan/config.php` içinde:

```php
'riskops' => ['url' => 'https://riskops.kurum.local', 'token' => '...'],
```

Beyan, risk kodunu bağlarken `GET {url}/api/risks/{KOD}` uç noktasını çağırır ve şu yanıtı bekler:

```json
{ "code": "RISK-2026-0007", "title": "Araç takip verisinin şifresiz aktarımı", "status": "open" }
```

Yapılandırılmamışsa risk kodları (`RISK-YYYY-NNNN`) elle girilir ve açık kabul edilir.

---

## REST API (salt okunur)

**Ayarlar → API anahtarları** sayfasından anahtar üretilir. Anahtar `byn_` ile başlar ve yalnızca bir kez gösterilir; Beyan yalnızca SHA-256 özetini saklar.

```bash
curl -H "Authorization: Bearer byn_…" https://beyan.kurum.local/api/v1/readiness
```

| Uç nokta | Yanıt |
|---|---|
| `GET /api/v1/soa` | Yürürlükteki SoA kayıtları ve onay özeti |
| `GET /api/v1/readiness` | Hazırlık skoru, bileşenler, cezalar, engelleyiciler |
| `GET /api/v1/actions?status=open` | Aksiyonlar (`active` varsayılan) |
| `GET /api/v1/risks/{RISK-YYYY-NNNN}/controls` | Bir riske bağlı kontroller ve SoA durumları (RiskOps için) |

## İki aşamalı doğrulama

Her kullanıcı **Güvenlik** sayfasından (kenar çubuğunda adına tıklayın) TOTP'yi etkinleştirebilir; Microsoft/Google Authenticator, Aegis, 1Password gibi uygulamalarla çalışır. Uygulama RFC 6238'i bağımlılık olmadan kendisi gerçekler; aynı kod ikinci kez kabul edilmez. **Ayarlar**'da “Yönetici ve onaylayıcılar için 2FA zorunlu” açılırsa, 2FA'sı olmayan bu roller girişten sonra kurulum sayfasına yönlendirilir.

## Excel'deki SoA'yı içe aktarma

**SoA sürümleri → CSV içe aktar** (açık bir taslak gerekir). `;` ya da `,` ayraçlı, UTF-8 ya da Windows-1254 CSV kabul edilir; Excel'in “CSV (noktalı virgülle ayrılmış)” çıktısı doğrudan çalışır.

| Sütun | Değer |
|---|---|
| `kontrol` | `5.1` ya da `A.5.1` |
| `karar` | `evet` / `hayır` |
| `gerekce` | Serbest metin |
| `durum` | `uygulandı` / `kısmen` / `başlanmadı` |
| `sorumlu_eposta` | Beyan'da kayıtlı kullanıcı |
| `hedef_tarih` | `GG.AA.YYYY` ya da `YYYY-AA-GG` |
| `yasal`, `sozlesme`, `is` | `x` ya da `evet` |

Önce kuru çalıştırma yapılır; tek satırda hata varsa hiçbir satır yazılmaz. Her sürümün CSV dışa aktarımı aynı sütunları kullanır, yani dışa aktarılan dosya düzenlenip geri yüklenebilir. Dışa aktarımda `=`, `+`, `-`, `@` ile başlayan hücreler formül enjeksiyonuna karşı kaçışlanır.

---

## Veri modeli

```
controls ──< soa_entries >── soa_versions
   │                              (draft → in_review → approved → superseded)
   ├──< evidence_control >── evidence
   ├──< control_risk_links          (RiskOps risk kodları)
   ├──  control_test_plans ──< control_tests   (yalnızca eklenebilir)
   └──< document_control >── documents >── document_clause ──┐
clauses ── clause_status                                      │
   └──< evidence_clause >── evidence  ◄───────────────────────┘
audits ──< audit_findings ──< actions >── reviews
                                 (kaynak: boşluk · denetim · test · YGG · risk)
api_tokens · sequences (AKS-2026-0001, DEN-2026-01, BUL-…, YGG-…)
audit_log                           (yalnızca eklenebilir)
```

Bir SoA silinmez ya da üzerine yazılmaz; her değişiklik yeni bir sürümdür. Onaylı sürüm yerini yenisine bıraktığında `superseded` olur, içeriği ve özeti aynen kalır. Böylece "geçen yılki denetimde hangi kontrolü neden hariç tutmuştuk?" sorusu her zaman yanıtlanabilir.

---

## Geliştirme ve test

84 entegrasyon testi gerçek bir MariaDB'ye karşı, **uygulama hesabıyla** çalışır. Böylece kuralların yalnızca PHP kodunda değil, veritabanında da geçerli olduğu doğrulanır: testler doğrudan SQL ile onaylı kaydı değiştirmeyi, tetikleyiciyi silmeyi, denetim izini değiştirmeyi, doğrulanmış aksiyonu düzenlemeyi, uygunsuzluğu aksiyonsuz kapatmayı ve test kaydını silmeyi dener ve her birinin reddedildiğini kontrol eder. TOTP, RFC 6238'in resmî test vektörleriyle doğrulanır.

```bash
BEYAN_CONFIG=tests/config.test.php php tests/run.php
```

CI iki iş çalıştırır: MariaDB 10.11'e karşı testler, ve temiz bir `ubuntu-24.04` makinesinde `install.sh`'nin iki kez çalıştırılması ve ardından duman testi.

---

## Telif

ISO/IEC 27001 standardının metni ISO'nun telifindedir. Bu depoda **yalnızca kontrol numaraları ve projenin kendi yazdığı kısa Türkçe başlıklar** bulunur ([`003_controls.sql`](database/migrations/003_controls.sql)). Standardı satın almış bir kurum, resmî kontrol metnini kendi kurulumunda her kontrolün *Lisanslı kontrol metni* alanına girebilir; bu metin depoya girmez.

## Lisans

MIT
