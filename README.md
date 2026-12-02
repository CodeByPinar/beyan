# Beyan

**ISO/IEC 27001:2022 Uygulanabilirlik Bildirgesi (SoA) yöneticisi.** 93 Ek A kontrolü için uygulanabilirlik kararı, gerekçe, uygulama durumu, sorumlu ve kanıt takibi yapar. Sürümlü, onaylı ve **onaydan sonra değiştirilemeyen** bir SoA belgesi üretir.

PHP 8.3 + MariaDB ile yazıldı; framework, Composer bağımlılığı ya da CDN kullanmıyor. Ubuntu Server 24.04 LTS üzerinde tek komutla kurulur.

> RiskOps "neyden korkuyoruz?" sorusunu yanıtlar. Beyan ise "buna karşı ne yapıyoruz ve bunu kanıtlayabiliyor muyuz?" sorusunu.

---

## Bu araç ne değildir

| Değildir | Neden |
|---|---|
| Doküman yönetim sistemi | Politikaları barındırmaz; onları kanıt olarak bağlar |
| Denetim aracı | Denetçinin yerine geçmez, denetçiye hazır dosya sunar |
| Risk yönetim aracı | Risk [RiskOps](https://github.com/CodeByPinar/riskops)'ta yaşar; burada yalnızca o riske bağlantı tutulur |
| ISO standardının kopyası | Standart metni telifli; depoda yalnızca kontrol numaraları ve kısa başlıklar var ([aşağıda](#telif)) |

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

**Tutarlılık denetimi**: denetçinin ilk soracakları
| Seviye | Bulgu |
|---|---|
| 🔴 Kritik | Kapsam dışı bırakılmış, ama açık bir riskin azaltımı bu kontrole dayanıyor |
| 🟠 Yüksek | "Uygulandı" denmiş, ama geçerli kanıtı yok · Hedef tarihi geçmiş |
| 🟡 Orta | Bağlı kanıtın süresi dolmuş ya da dolmak üzere |
| 🔵 Düşük | Sorumlu atanmamış · Tamamlanmamış, ama hedef tarihi yok |

**Diğer**
- "Risk" dahil etme gerekçesi elle seçilmez: kontrol açık bir riske bağlıysa otomatik işaretlenir.
- Sürüm karşılaştırma: iki sürüm arasında hangi kontrolün hangi alanı değişti.
- A4 yatay yazdırılabilir SoA; onaysız sürümlerde filigran.
- Kanıtlar web kökünün dışında, rastgele adlarla saklanır. Dosya içeriği uzantıyla eşleşmezse reddedilir. Her indirme denetim izine yazılır.
- Sıkı CSP (`default-src 'self'`); satır içi stil ya da betik yok. JavaScript kapalıyken de çalışır.
- Rol tabanlı yetki: Yönetici · Düzenleyici · Onaylayıcı · İzleyici.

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

## Veri modeli

```
controls ──< soa_entries >── soa_versions
   │                              (draft → in_review → approved → superseded)
   ├──< evidence_control >── evidence
   └──< control_risk_links          (RiskOps risk kodları)
audit_log                           (yalnızca eklenebilir)
```

Bir SoA silinmez ya da üzerine yazılmaz; her değişiklik yeni bir sürümdür. Onaylı sürüm yerini yenisine bıraktığında `superseded` olur, içeriği ve özeti aynen kalır. Böylece "geçen yılki denetimde hangi kontrolü neden hariç tutmuştuk?" sorusu her zaman yanıtlanabilir.

---

## Geliştirme ve test

Entegrasyon testleri gerçek bir MariaDB'ye karşı, **uygulama hesabıyla** çalışır. Böylece kuralların yalnızca PHP kodunda değil, veritabanında da geçerli olduğu doğrulanır: testler doğrudan SQL ile onaylı kaydı değiştirmeyi, tetikleyiciyi silmeyi ve denetim izini değiştirmeyi dener ve her birinin reddedildiğini kontrol eder.

```bash
BEYAN_CONFIG=tests/config.test.php php tests/run.php
```

CI iki iş çalıştırır: MariaDB 10.11'e karşı testler, ve temiz bir `ubuntu-24.04` makinesinde `install.sh`'nin iki kez çalıştırılması ve ardından duman testi.

---

## Telif

ISO/IEC 27001 standardının metni ISO'nun telifindedir. Bu depoda **yalnızca kontrol numaraları ve projenin kendi yazdığı kısa Türkçe başlıklar** bulunur ([`003_controls.sql`](database/migrations/003_controls.sql)). Standardı satın almış bir kurum, resmî kontrol metnini kendi kurulumunda her kontrolün *Lisanslı kontrol metni* alanına girebilir; bu metin depoya girmez.

## Lisans

MIT
