<div align="center">

# Beyan

**ISO/IEC 27001:2022 Bilgi Güvenliği Yönetim Sistemi (BGYS) uyum platformu**

SoA · Risk · Varlık · Tedarikçi · Olay · Eğitim · Mevzuat eşleme · Denetçi paketi

[![CI](https://github.com/CodeByPinar/beyan/actions/workflows/ci.yml/badge.svg)](https://github.com/CodeByPinar/beyan/actions/workflows/ci.yml) ![Sürüm](https://img.shields.io/badge/s%C3%BCr%C3%BCm-0.3.0-3650d0) ![PHP](https://img.shields.io/badge/PHP-8.3-777bb4?logo=php&logoColor=white) ![MariaDB](https://img.shields.io/badge/MariaDB-10.11-003545?logo=mariadb&logoColor=white) ![Ubuntu](https://img.shields.io/badge/Ubuntu-24.04_LTS-e95420?logo=ubuntu&logoColor=white) [![Lisans](https://img.shields.io/badge/lisans-MIT-15803d)](LICENSE)

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/panel-dark.png">
  <img src="docs/screenshots/panel-light.png" alt="Beyan paneli: denetime hazırlık skoru, engelleyiciler, BGYS durumu, risk ısı haritası">
</picture>

<sub>Panel: denetime hazırlık skoru, belgelendirmeyi durduracak eksikler, risk ısı haritası ve operasyon özeti. Görüntüler GitHub temanıza göre açık ya da koyu gelir.</sub>

</div>

<br>

**ISO/IEC 27001:2022 BGYS uyum platformu.** Merkezinde Uygulanabilirlik Bildirgesi (SoA) var: 93 Ek A kontrolü için karar, gerekçe, uygulama durumu, sorumlu ve kanıt; sürümlü, onaylı ve **onaydan sonra değiştirilemeyen**. Etrafında belgelendirme denetiminin sorduğu her şey: 4–10. maddeler, **risk değerlendirmesi ve işleme**, **varlık envanteri**, **tedarikçi güvenliği**, **olay kaydı (KVKK 72 saat sayacıyla)**, **eğitim ve politika onayları**, kontrol etkinlik testleri, iç denetim ve bulgular, düzeltici faaliyetler, doküman kaydı, yönetimin gözden geçirmesi, **BİG Rehberi / KVKK / NIST CSF 2.0 eşlemesi**, **denetçi paketi (ZIP)** ve **denetime hazırlık skoru**. E-posta bildirimleri ve LDAP/Active Directory girişi yerleşiktir.

PHP 8.3 + MariaDB ile yazıldı; framework, Composer bağımlılığı ya da CDN kullanmıyor. Ubuntu Server 24.04 LTS üzerinde tek komutla kurulur.

> RiskOps "neyden korkuyoruz?" sorusunu yanıtlar. Beyan ise "buna karşı ne yapıyoruz ve bunu kanıtlayabiliyor muyuz?" sorusunu.

---

## Bu araç ne değildir

| Değildir | Neden |
|---|---|
| Doküman editörü | Politikaların kaydını, sürümünü, onayını ve gözden geçirmesini tutar; içeriği yazmaz |
| Belgelendirme kuruluşu | İç denetimi ve bulguları kayda alır, denetçiye hazır dosya sunar; dış denetçinin yerine geçmez |
| Kurumsal risk yönetim platformu | 27001'in istediği bilgi güvenliği risk kaydını (6.1.2–6.1.3, 8.2–8.3) tutar; kurumsal risk için [RiskOps](https://github.com/CodeByPinar/riskops) bağlanabilir |
| Hukuk danışmanı | KVKK, BİG Rehberi ve NIST eşlemeleri başlangıç noktasıdır; kurumun hukuk/uyum birimince gözden geçirilmelidir |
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
| **Risk değerlendirmesi ve işleme** | 6.1.2, 6.1.3, 8.2, 8.3 | 5×5 olasılık × etki, doğal ve kalan risk ısı haritası, risk iştahı; azalt/aktar/kaçın/kabul et kararı; azaltma Ek A kontrolü olmadan verilemez; kalan riski **yalnızca risk sahibi** kabul eder, iştahı aşanı yalnızca yönetici/onaylayıcı rolündeki sahip; değiştirilemez risk geçmişi |
| **Varlık envanteri** | 5.9–5.13, 7.14 | Bilgi, yazılım, donanım, hizmet, tesis; sınıflandırma, GBE değerleri ve otomatik kritiklik, kişisel/özel nitelikli veri işareti; silinmez, imha kaydıyla emekliye ayrılır |
| **Tedarikçi güvenliği** | 5.19–5.22 | 12 soruluk ağırlıklı değerlendirme (0–100), onay/koşullu/ret; profile göre zorunlu sözleşme maddeleri; değerlendirmesiz ya da DPA'sız (kişisel veri) tedarikçi **etkinleştirilemez**; ret çalışan tedarikçiyi askıya alır |
| **Olay kaydı** | 5.24–5.28, KVKK m.12/5 | Yeni → ön değerlendirme → kontrol altında → çözüldü → kapandı; kişisel veri ihlalinde **72 saatlik Kurul bildirim sayacı**; değiştirilemez zaman çizelgesi; kök neden ve ders olmadan kapanmaz; olaydan aksiyon |
| **Eğitim ve farkındalık** | 6.3, 7.2, 7.3 | Personel kaydı (CSV içe aktarma), zorunlu eğitimler, geçerlilik süresi ve geçme puanı, departman × eğitim matrisi; politikaların "okudum, anladım" onayı (her yeni sürümde yenilenir) |
| **Mevzuat eşleme** | — | BİG Rehberi, KVKK teknik/idari tedbirler, NIST CSF 2.0 gereksinimleri Ek A'ya eşli; kapsama SoA'dan hesaplanır; SoA'da hariç tutulan kontrole dayanan gereksinim **çelişki** olarak işaretlenir; CSV ile yeni çerçeve |
| **Raporlar** | — | Hazırlık skoru, yönetici özeti, boşluk analizi, SoA CSV dışa/içe aktarma, aksiyon/risk/varlık/olay CSV, **denetçi paketi (ZIP)** |
| **Bildirimler · Dizin** | — | Atama, onay bekleyen iş ve ihlal için anında e-posta; günlük hatırlatma, haftalık özet; LDAP/AD ile giriş ve gruptan rol eşleme |
| **Benim işlerim · Arama** | — | Kişiye atanmış kontrol, aksiyon, test, doküman ve onaylar; tüm modüllerde tek kutudan arama |
| **REST API · 2FA** | — | Salt okunur API (Bearer anahtar); TOTP iki aşamalı doğrulama, rol bazında zorunlu kılınabilir |

### Denetime hazırlık skoru

0–100 arası bir yönetim göstergesi (belgelendirme kararı değildir):

| Bileşen | Ağırlık | Ölçüt |
|---|---|---|
| Ek A kontrolleri | 30 | Uygulanabilir kontrollerde uygulandı = 1, kısmen = 0,5 |
| 4–10. maddeler | 20 | Karşılandı = 1, kısmen = 0,5 |
| Risk işleme | 15 | Kabul edilmiş ve gözden geçirmesi güncel = 1, planında = 0,75, gözden geçirmesi gecikmiş = 0,5, planı gecikmiş = 0,25, karar bekliyor = 0 |
| Kontrol testleri | 10 | Test planı olan kontrollerde zamanında ve etkin = 1, kısmen etkin = 0,5 |
| Aksiyon takibi | 10 | Açık aksiyonlardan gecikmemiş olanların oranı |
| Dokümanlar | 5 | Yürürlükte ve gözden geçirme tarihi geçmemiş olanların oranı |
| Eğitim ve farkındalık | 5 | Zorunlu eğitim uyumu ile politika onay oranının ortalaması |
| Tedarikçiler | 5 | Etkin tedarikçilerde güncel değerlendirme ve eksiksiz sözleşme maddeleri |

Ceza: açık her büyük uygunsuzluk −10 (en çok −30), her kritik tutarsızlık −5 (en çok −20). Ayrıca 1. aşama denetimini doğrudan durduracak **engelleyiciler** listelenir: onaylı SoA yok, son 12 ayda iç denetim ya da yönetim gözden geçirmesi yok, açık büyük uygunsuzluk, karşılanmamış madde, yürürlükte politika yok, risk değerlendirmesi yok, iştahı aşıp kararı verilmemiş ya da planı gecikmiş risk, 72 saati geçmiş bildirilmemiş kişisel veri ihlali.

---

## Ekran görüntüleri

<table>
<tr>
<td width="50%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/riskler-dark.png">
  <img src="docs/screenshots/riskler-light.png" alt="Risk kaydı ve ısı haritası">
</picture>

**Risk kaydı ve ısı haritası**<br>
<sub>5×5 olasılık × etki, doğal ve kalan risk görünümü, risk iştahının üzerindeki hücreler kalın çerçeveli.</sub>

</td>
<td width="50%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/risk-dark.png">
  <img src="docs/screenshots/risk-light.png" alt="Risk ayrıntısı">
</picture>

**Risk ayrıntısı**<br>
<sub>İşleme kararı, azaltan Ek A kontrolleri ve SoA'daki ilerlemesi, kabul akışı ve değiştirilemez geçmiş.</sub>

</td>
</tr>
<tr>
<td width="50%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/olay-dark.png">
  <img src="docs/screenshots/olay-light.png" alt="Olay kaydı ve KVKK sayacı">
</picture>

**Olay kaydı ve KVKK sayacı**<br>
<sub>Kişisel veri ihlalinde Kurul bildirimine kalan süre, etkilenen varlık ve kontroller, zaman çizelgesi.</sub>

</td>
<td width="50%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/tedarikci-dark.png">
  <img src="docs/screenshots/tedarikci-light.png" alt="Tedarikçi güvenliği">
</picture>

**Tedarikçi güvenliği**<br>
<sub>Profile göre zorunlu sözleşme maddeleri, eksikler, değerlendirme takvimi ve bağlı olaylar.</sub>

</td>
</tr>
<tr>
<td width="50%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/egitim-dark.png">
  <img src="docs/screenshots/egitim-light.png" alt="Eğitim matrisi">
</picture>

**Eğitim matrisi**<br>
<sub>Departman bazında uyum, personel × eğitim hücreleri, politika onay oranı ve hedefe uzaklık.</sub>

</td>
<td width="50%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/mevzuat-dark.png">
  <img src="docs/screenshots/mevzuat-light.png" alt="Mevzuat eşleme: KVKK">
</picture>

**Mevzuat eşleme: KVKK**<br>
<sub>Gereksinim bazında kapsama SoA'dan hesaplanır; hariç tutulan kontrole dayananlar çelişki olarak işaretlenir.</sub>

</td>
</tr>
<tr>
<td width="50%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/kontrol-dark.png">
  <img src="docs/screenshots/kontrol-light.png" alt="Ek A kontrolü">
</picture>

**Ek A kontrolü**<br>
<sub>SoA kaydı, bu kontrolle azaltılan riskler, bağlı BİG/KVKK/NIST gereksinimleri ve kanıtlar tek sayfada.</sub>

</td>
<td width="50%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/denetci-paketi-dark.png">
  <img src="docs/screenshots/denetci-paketi-light.png" alt="Denetçi paketi">
</picture>

**Denetçi paketi**<br>
<sub>Tek tıkla ZIP: SoA, kayıtlar, eğitim, mevzuat, kanıt ve denetim izi; her paketin SHA-256 özeti kayıtlı.</sub>

</td>
</tr>
</table>

### Adım adım formlar

Uzun formlar kısa adımlara bölünmüştür; her adımda yalnızca o adımın soruları görünür, son adımda girilenlerin özeti gelir. Seçenekler kısa açıklamalı kartlardır. JavaScript kapalıysa form tek sayfa olarak çalışır.

<table>
<tr>
<td width="50%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/kurulum-dark.png">
  <img src="docs/screenshots/kurulum-light.png" alt="Kurulum sihirbazı">
</picture>

**Kurulum sihirbazı**<br>
<sub>İlk girişte: kurum adı, risk iştahı (Temkinli / Dengeli / Esnek ya da özel), takip süreleri ve iki adımlı doğrulama.</sub>

</td>
<td width="50%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/risk-ekle-dark.png">
  <img src="docs/screenshots/risk-ekle-light.png" alt="Yeni risk formu">
</picture>

**Yeni risk**<br>
<sub>Ne olabilir, ne kadar olası ve zararlı, hangi varlıkları etkiler. Puan ve seviye seçim yapılırken hesaplanır.</sub>

</td>
</tr>
<tr>
<td width="50%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/olay-bildir-dark.png">
  <img src="docs/screenshots/olay-bildir-light.png" alt="Olay bildirme formu">
</picture>

**Olay bildir**<br>
<sub>Her çalışan bildirebilir. Kişisel veri ihlali işaretlenince KVKK 72 saat uyarısı ve etkilenen kayıt sayısı sorulur.</sub>

</td>
<td width="50%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/tedarikci-ekle-dark.png">
  <img src="docs/screenshots/tedarikci-ekle-light.png" alt="Yeni tedarikçi formu">
</picture>

**Yeni tedarikçi**<br>
<sub>Önem, veri erişimi, yurt dışı aktarım ve sözleşmedeki güvenlik maddeleri ayrı adımlarda.</sub>

</td>
</tr>
<tr>
<td width="50%" valign="top">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/varlik-ekle-dark.png">
  <img src="docs/screenshots/varlik-ekle-light.png" alt="Yeni varlık formu">
</picture>

**Yeni varlık**<br>
<sub>Sınıflandırma ve gizlilik / bütünlük / erişilebilirlik düzeyi sade açıklamalarla; kişisel veri varsa özel nitelikli olup olmadığı sorulur.</sub>

</td>
<td width="50%" valign="top"></td>
</tr>
</table>

<sub>Görüntüler demo verisiyle (hayali "Örnek Lojistik A.Ş.") alınmıştır: <code>sudo ./deploy/install.sh --demo</code>.</sub>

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

## Kurulum

Beyan tek bir Ubuntu Server 24.04 LTS sunucusuna, tek bir betikle kurulur. Aşağıdaki adımlar boş bir sanal makineden çalışan bir kuruluma kadar her şeyi anlatır; yaklaşık 20–30 dakika sürer (çoğu Ubuntu kurulumu).

**İçindekiler:** [Gereksinimler](#gereksinimler) · [1. Sunucuyu hazırlama](#1-sunucuyu-hazırlama) · [2. Beyan'ı kurma](#2-beyanı-kurma) · [3. İlk giriş](#3-i%CC%87lk-giri%C5%9F) · [4. Kuruma özel ayarlar](#4-kuruma-özel-ayarlar) · [5. Gerçek TLS sertifikası](#5-gerçek-tls-sertifikası) · [6. Kurulumu doğrulama](#6-kurulumu-doğrulama) · [Güncelleme](#güncelleme) · [Demo kurulum](#demo-kurulum) · [Sorun giderme](#sorun-giderme)

### Gereksinimler

| | En az | Önerilen |
|---|---|---|
| İşletim sistemi | Ubuntu Server 24.04 LTS (64 bit) | Aynı, güncel yamalarla |
| İşlemci | 1 vCPU | 2 vCPU |
| Bellek | 2 GB | 4 GB |
| Disk | 10 GB | 25 GB + kanıt dosyaları için pay |
| Ağ | İnternet (paket kurulumu için) | Sabit IP ya da DNS kaydı |
| Erişim | `sudo` yetkili bir kullanıcı | SSH anahtarıyla giriş |

Beyan; Nginx, PHP-FPM 8.3 ve MariaDB 10.11'i **yalnızca Ubuntu'nun resmî depolarından** kurar. Ek PPA, Docker, Composer ya da CDN gerekmez. Sunucu başka bir web uygulaması çalıştırmıyorsa en sorunsuz sonuç alınır (betik Nginx'in varsayılan sitesini kapatır).

> Demo kurulumda boşta yaklaşık 600 MB bellek ve 3,5 GB disk kullanılır.

### 1. Sunucuyu hazırlama

<details open>
<summary><b>a) Sanal makineyi oluşturun</b> (VirtualBox, Hyper-V, VMware ya da Proxmox)</summary>

<br>

1. Ubuntu Server 24.04 LTS ISO'sunu [ubuntu.com/download/server](https://ubuntu.com/download/server) adresinden indirin.
2. Yeni bir sanal makine açın: **Linux / Ubuntu (64-bit)**, 2 vCPU, 4 GB bellek, 25 GB disk.
3. Ağ bağdaştırıcısını seçin:
   - **Köprü (Bridged):** Sunucu yerel ağdan bir IP alır; aynı ağdaki herkes erişebilir. Kurum içi kullanım için önerilir.
   - **NAT + port yönlendirme:** Sunucuya yalnızca kendi bilgisayarınızdan erişilir. Deneme için uygundur.

VirtualBox'ta NAT ile çalışıyorsanız, makine kapalıyken şu yönlendirmeleri ekleyin (`Beyan-Server` yerine makinenizin adını yazın):

```powershell
VBoxManage modifyvm "Beyan-Server" --natpf1 "https,tcp,127.0.0.1,8443,,443"
VBoxManage modifyvm "Beyan-Server" --natpf1 "ssh,tcp,127.0.0.1,2222,,22"
```

Bu durumda Beyan `https://localhost:8443`, SSH ise `ssh -p 2222 kullanici@127.0.0.1` ile açılır.

</details>

<details open>
<summary><b>b) Ubuntu Server'ı kurun</b></summary>

<br>

Kurulum sihirbazında varsayılanlar uygundur; yalnızca şunlara dikkat edin:

| Ekran | Seçim |
|---|---|
| Kurulum türü | **Ubuntu Server** (minimized değil) |
| Ağ | DHCP ya da sabit IP; kurum içinde sabit IP önerilir |
| Disk | Tüm diski kullan; LVM varsayılanı uygundur |
| Profil | Sunucu adı (ör. `beyan`) ve `sudo` yetkili kullanıcınız |
| SSH | **Install OpenSSH server** işaretli |
| Ek paketler (snap) | Hiçbiri seçilmesin |

Kurulum bitince sunucuya bağlanın ve sistemi güncelleyin:

```bash
ssh kullanici@SUNUCU_IP
sudo apt-get update && sudo apt-get -y upgrade
sudo reboot
```

Saat dilimini değiştirmeniz gerekmez: uygulama, veritabanı oturumu ve zamanlayıcılar Türkiye saatine (Europe/Istanbul) sabitlenmiştir; KVKK 72 saat sayacı ve gece yedeği sunucunun saat diliminden etkilenmez. Saatin doğru olması (NTP) ise önemlidir: `timedatectl` çıktısında `System clock synchronized: yes` görünmelidir.

</details>

### 2. Beyan'ı kurma

Sunucuya yeniden bağlanın, kodu indirin ve kurulum betiğini çalıştırın:

```bash
sudo apt-get install -y git
git clone https://github.com/CodeByPinar/beyan.git
cd beyan
sudo ./deploy/install.sh --domain beyan.kurum.local --admin-email ben@kurum.local --admin-name "Ad Soyad"
```

`--domain` için kullanıcıların tarayıcıya yazacağı adı verin. DNS kaydınız yoksa sunucunun IP adresini de yazabilirsiniz.

**Betik seçenekleri**

| Seçenek | Açıklama |
|---|---|
| `--domain AD` | Nginx'in yanıt vereceği ad ve sertifikadaki ad. Varsayılan: sunucunun adı |
| `--admin-email E` | İlk yöneticinin e-postası (yalnızca ilk kurulumda kullanılır) |
| `--admin-name "AD"` | İlk yöneticinin adı. Varsayılan: `Yönetici` |
| `--demo` | Yönetici yerine hayali "Örnek Lojistik A.Ş." verisini yükler ([aşağıda](#demo-kurulum)) |
| `--no-tls` | Kendinden imzalı sertifika üretmez, yalnızca HTTP. Önünde TLS sonlandıran bir yük dengeleyici varsa kullanın |
| `--no-firewall` | UFW'ye dokunmaz. Güvenlik duvarını kendiniz yönetiyorsanız kullanın |
| `-h`, `--help` | Yardımı gösterir |

**Betiğin yaptıkları**

1. Nginx, PHP-FPM 8.3 (`mysql`, `mbstring`, `intl`, `xml`, `zip`, `ldap` eklentileriyle) ve MariaDB 10.11'i kurar.
2. `beyan` sistem kullanıcısını açar; kodu `root` sahipliğinde `/opt/beyan`'a kopyalar. Uygulama kendi kodunu değiştiremez.
3. Biri migration, biri uygulama için iki ayrı veritabanı hesabı açar. Parolaları rastgele üretir ve `/etc/beyan/config.php` dosyasına (`root:beyan`, 640) yazar. Uygulama hesabının `TRIGGER`, `DROP`, `ALTER` yetkisi yoktur.
4. Bekleyen migration'ları uygular (tablolar, koruma tetikleyicileri, 93 Ek A kontrolü, BİG/KVKK/NIST çerçeveleri).
5. `beyan` kullanıcısıyla çalışan ayrı bir PHP-FPM havuzu kurar: `open_basedir`, tehlikeli fonksiyonlar kapalı, 20 MB yükleme sınırı.
6. Nginx'te yalnızca `public/` klasörünü yayınlar; `index.php` dışındaki hiçbir `.php` dosyası çalıştırılamaz. HTTP isteklerini HTTPS'e yönlendirir.
7. `--domain` adına kendinden imzalı bir TLS sertifikası üretir (`/etc/ssl/beyan/`).
8. Beş systemd zamanlayıcısını etkinleştirir ([aşağıda](#zamanlanmış-işler)).
9. UFW'de yalnızca SSH, HTTP ve HTTPS'e izin verir.
10. İlk yöneticiyi açar ve geçici parolasını ekrana **bir kez** yazar.

Betik bittiğinde şuna benzer bir çıktı görürsünüz:

```text
==> İlk yönetici
Kullanıcı oluşturuldu: ben@kurum.local (admin)
Geçici parola: ••••••••••••••••
Bu parola bir daha gösterilmeyecek.

==> Kurulum tamam
    Adres:  https://beyan.kurum.local/   (ya da https://192.168.1.50/)
    Ayarlar: /etc/beyan/config.php · Kanıtlar: /var/lib/beyan/evidence · Yedekler: /var/backups/beyan
```

> Geçici parolayı hemen bir parola yöneticisine kaydedin. Kaybederseniz [Sorun giderme](#sorun-giderme) bölümüne bakın.

### 3. İlk giriş

1. **Adı çözümleyin.** DNS kaydı yoksa, Beyan'ı açacağınız bilgisayarın `hosts` dosyasına sunucuyu ekleyin:
   - Windows: `C:\Windows\System32\drivers\etc\hosts` (Not Defteri'ni yönetici olarak açın)
   - macOS / Linux: `/etc/hosts`

   ```text
   192.168.1.50   beyan.kurum.local
   ```

2. **Tarayıcıda açın:** `https://beyan.kurum.local`. Sertifika kendinden imzalı olduğu için tarayıcı bir uyarı gösterir; bu beklenen durumdur. Gerçek sertifika için [5. adım](#5-gerçek-tls-sertifikası).
3. **Giriş yapın** ve hemen **Hesabım → Güvenlik** sayfasından:
   - geçici parolayı değiştirin,
   - iki aşamalı doğrulamayı (TOTP) açın.
4. Panelde çıkan **Kuruluma başlayın** kartından kurulum sihirbazını açın: kurum adı, risk iştahı, kanıt uyarı süresi, eğitim hedefi ve iki adımlı doğrulama zorunluluğu. Sihirbaz bitince Ek A kontrollerine yönlendirilirsiniz. Bu değerler sonradan **Ayarlar** sayfasından değiştirilebilir.
5. **Kullanıcılar** sayfasından ekibinizi ekleyin. Roller:

| Rol | Yapabilecekleri |
|---|---|
| İzleyici | Her şeyi görür; olay bildirir, politikaları onaylar |
| Düzenleyici | SoA, risk, varlık, tedarikçi, olay, eğitim ve aksiyon kayıtlarını düzenler |
| Onaylayıcı | Düzenleyicinin yaptıkları + SoA ve doküman onayı, denetçi paketi |
| Yönetici | Hepsi + kullanıcılar, ayarlar, API anahtarları, e-posta ve dizin |

**Ayarlar** sayfasında 2FA'yı zorunlu kılarsanız, iki aşamalı doğrulaması olmayan yönetici ve onaylayıcılar girişten sonra doğrudan kurulum sayfasına yönlendirilir.

### 4. Kuruma özel ayarlar

Tüm ayarlar tek dosyadadır: `/etc/beyan/config.php`. Düzenledikten sonra PHP'nin değişikliği görmesi için havuzu yeniden yükleyin:

```bash
sudo nano /etc/beyan/config.php
sudo php -l /etc/beyan/config.php          # sözdizimi denetimi
sudo systemctl reload php8.3-fpm
```

| Anahtar | Ne için | Ayrıntı |
|---|---|---|
| `app_url` | E-postalardaki bağlantılar | Kullanıcıların açtığı tam adres, ör. `https://beyan.kurum.local` |
| `mail` | E-posta bildirimleri | [E-posta bildirimleri](#e-posta-bildirimleri) |
| `ldap` | Active Directory / LDAP girişi | [LDAP / Active Directory](#ldap--active-directory) |
| `riskops` | RiskOps bağlantısı (isteğe bağlı) | [RiskOps bağlantısı](#riskops-bağlantısı) |
| `notify_email` | Süresi dolan kanıt uyarılarının gideceği adres | Boşsa yalnızca günlüğe yazılır |
| `max_upload_bytes` | Kanıt dosyası üst sınırı | Varsayılan 20 MB; artırırsanız Nginx ve PHP-FPM sınırlarını da yükseltin |

> `db` ve `db_migrate` bloklarındaki parolaları değiştirmeyin; betik bunları MariaDB hesaplarıyla eşleşecek şekilde üretmiştir.

Sonra uygulama içinden:
- **Yönetim → E-posta → Deneme iletisi gönder** ile SMTP ayarını sınayın.
- **Yönetim → Dizin (LDAP) → Servis hesabı bağlantısını sına** ile dizin ayarını sınayın.

### 5. Gerçek TLS sertifikası

Sunucunuzun internetten erişilebilen bir alan adı varsa Let's Encrypt kullanın:

```bash
sudo apt-get install -y certbot python3-certbot-nginx
sudo certbot --nginx -d beyan.kurum.com.tr
```

Kurum içi sertifika otoriteniz varsa, sertifikayı ve anahtarı Nginx'in kullandığı yollara koyun:

```bash
sudo cp beyan.crt /etc/ssl/beyan/beyan.crt          # sunucu + ara sertifikalar (fullchain)
sudo cp beyan.key /etc/ssl/beyan/beyan.key
sudo chmod 600 /etc/ssl/beyan/beyan.key
sudo nginx -t && sudo systemctl reload nginx
```

### 6. Kurulumu doğrulama

```bash
# Servisler ayakta mı?
systemctl is-active nginx php8.3-fpm mariadb

# Uygulama yanıt veriyor mu? (giriş sayfası 200, korumalı sayfa 303)
curl -sk -o /dev/null -w '%{http_code}\n' https://localhost/login
curl -sk -o /dev/null -w '%{http_code}\n' https://localhost/risks

# Kaynak kodu dışarıdan okunamıyor mu? (404 beklenir)
curl -sk -o /dev/null -w '%{http_code}\n' https://localhost/bootstrap.php

# Zamanlayıcılar kurulu mu? (5 satır beklenir)
systemctl list-timers 'beyan-*' --no-pager

# İlk yedeği hemen alıp doğrulayın
sudo systemctl start beyan-backup.service
sudo sh -c 'cd /var/backups/beyan/$(ls -t /var/backups/beyan | head -1) && sha256sum -c SHA256SUMS'
```

Panelde **Denetime hazırlık** kartı görünüyorsa kurulum tamamdır. Yeni bir kurulumda skor düşük ve engelleyiciler listesi uzun olur; bu, henüz SoA ve kayıt girilmediği içindir.

### Güncelleme

Betik idempotenttir: tekrar çalıştırmak verilere dokunmaz, yalnızca kodu günceller ve bekleyen migration'ları uygular. Mevcut `config.php` korunur, yeni sürümün eklediği ayar anahtarları varsayılan değerleriyle eklenir.

```bash
sudo systemctl start beyan-backup.service      # önce yedek
cd ~/beyan
git pull
sudo ./deploy/install.sh --domain beyan.kurum.local
```

Güncellemeden sonra sürüm numarası sayfa altbilgisinde görünür.

### Demo kurulum

Sunum ya da deneme için, yönetici yerine hayali "Örnek Lojistik A.Ş." verisini yükler:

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

Hepsinin parolası `demo-parola-2026`. Demo verisi boş olmayan bir veritabanına yüklenmez. **Demo kurulumu gerçek veriyle kullanmayın**: parolalar herkesçe bilinir.

Demo; 25 maddenin değerlendirmesini, 6 dokümanı (biri taslak, birinin gözden geçirmesi gecikmiş), 5 test planını, bulguları kapanmış ve açık kalmış bir iç denetimi, kapatılmış bir yönetim gözden geçirmesini, her durumda aksiyonları, 8 varlığı, 6 riski, 4 tedarikçiyi, KVKK sayacı işleyen bir ihlal dahil 3 olayı, 12 personeli ve 4 eğitimi içerir. Hazırlık skoru bu yüzden "Eksikler var" çıkar.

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
| `beyan-notify` | Her gün 07:30 | Günlük hatırlatmalar; pazartesi haftalık özet (`bin/notify.php`) |
| `beyan-mail` | 2 dakikada bir | E-posta kuyruğunu gönderir (yeniden deneme ve hata kaydıyla) |

### Yedekten geri dönüş

```bash
cd /var/backups/beyan/<tarih>
sha256sum -c SHA256SUMS
gunzip -c beyan.sql.gz | sudo mariadb beyan
sudo tar -C /var/lib/beyan -xzf evidence.tar.gz
```

### Sorun giderme

| Belirti | Olası neden | Çözüm |
|---|---|---|
| Tarayıcı "bağlantı reddedildi" diyor | Ad çözümlenmiyor ya da güvenlik duvarı | `hosts` kaydını ve `sudo ufw status` çıktısını denetleyin; NAT'ta port yönlendirmesini kontrol edin |
| `502 Bad Gateway` | PHP-FPM çalışmıyor | `sudo systemctl status php8.3-fpm` ve `sudo journalctl -u php8.3-fpm -n 50` |
| "Yapılandırma bulunamadı" | `/etc/beyan/config.php` yok ya da okunamıyor | Betiği yeniden çalıştırın; izin `root:beyan 640` olmalı |
| "Veritabanına bağlanılamadı" | MariaDB kapalı | `sudo systemctl status mariadb` |
| Kanıt yüklenirken `413` | Dosya 20 MB'tan büyük | `max_upload_bytes`, Nginx `client_max_body_size` ve PHP-FPM `upload_max_filesize` birlikte artırılmalı |
| E-posta gitmiyor | `mail.transport = off` ya da SMTP hatası | **Yönetim → E-posta** sayfasındaki hata mesajına bakın; `sudo journalctl -u beyan-mail.service -n 50` |
| LDAP kullanıcısı giremiyor | Grup eşlemesi yok, e-posta yok ya da aynı e-postalı yerel hesap var | **Yönetim → Dizin (LDAP) → Dene**; reddin nedeni **Denetim izi** sayfasında `ldap.denied` olarak yazılır |
| Yönetici parolası unutuldu | — | Yeni bir yönetici açın, onunla girip eski hesabın parolasını **Kullanıcılar** sayfasından sıfırlayın |

Yeni yönetici açmak için:

```bash
sudo -u beyan php /opt/beyan/bin/create-user.php yeni@kurum.local "Ad Soyad" admin
```

Günlükler:

```bash
sudo tail -f /var/log/nginx/error.log                 # web sunucusu
sudo journalctl -u php8.3-fpm -f                       # PHP hataları
systemctl list-timers 'beyan-*' --no-pager             # zamanlayıcılar
sudo journalctl -u 'beyan-*' --since today             # zamanlanmış işlerin çıktısı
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

## E-posta bildirimleri

İletiler önce `mail_queue` tablosuna yazılır, `beyan-mail` zamanlayıcısı gönderir; SMTP hatası isteği bozmaz. Aynı olay için ikinci ileti üretilmez (tekilleştirme anahtarı). Kullanıcılar **Hesabım → Güvenlik** sayfasından anında / günlük / haftalık tercihlerini seçer. **Yönetim → E-posta** sayfası kuyruğu, test iletisini ve yeniden denemeyi gösterir.

```php
'app_url' => 'https://beyan.kurum.local',
'mail' => ['transport' => 'smtp', 'host' => 'smtp.kurum.local', 'port' => 587, 'encryption' => 'starttls',
           'username' => 'beyan', 'password' => '...', 'from' => 'beyan@kurum.local', 'from_name' => 'Beyan BGYS',
           'verify_peer' => true],
```

`transport` `off` iken iletiler kuyrukta bekler; `log` yalnızca günlüğe yazar.

## LDAP / Active Directory

Yerel hesap önce denenir; yoksa ve dizin açıksa kullanıcı dizinde doğrulanır, ilk girişte hesabı açılır ve her girişte rolü gruplardan yeniden hesaplanır (en yetkili eşleşme). Hiçbir grubu eşlenmeyen, e-postası olmayan ya da **aynı e-postalı yerel hesabı olan** dizin kullanıcısı reddedilir. Bağlantı yalnızca `ldaps://` ya da StartTLS ile, sertifika doğrulanarak kurulur; filtreler `ldap_escape` ile kaçışlanır; iç içe gruplar (AD `1.2.840.113556.1.4.1941`) desteklenir. Dizin hesaplarının parolası ve rolü Beyan'da değiştirilemez.

```php
'ldap' => ['enabled' => true, 'uri' => 'ldaps://dc01.kurum.local', 'starttls' => false, 'ca_file' => '',
           'base_dn' => 'DC=kurum,DC=local', 'bind_dn' => 'CN=svc-beyan,OU=Servis,DC=kurum,DC=local', 'bind_password' => '...',
           'nested_groups' => true,
           'role_map' => ['CN=Beyan-Yonetici,OU=Gruplar,DC=kurum,DC=local' => 'admin',
                          'CN=Beyan-Onay,OU=Gruplar,DC=kurum,DC=local'     => 'approver',
                          'CN=BGYS-Ekip,OU=Gruplar,DC=kurum,DC=local'      => 'editor',
                          'CN=Domain Users,CN=Users,DC=kurum,DC=local'     => 'viewer']],
```

**Yönetim → Dizin (LDAP)** sayfası bağlantıyı sınar ve bir hesabı hesap açmadan dener.

## Denetçi paketi

**Raporlar → Denetçi paketi** (yönetici ve onaylayıcı) tek bir ZIP üretir: onaylı SoA (JSON, CSV ve yazdırılabilir HTML), kayıtlar (risk, varlık, tedarikçi, olay, aksiyon, bulgu, test, doküman), eğitim matrisi ve onaylar, mevzuat kapsaması, kanıt dosyaları (`index.csv` ile özet doğrulaması), seçilen dönemin denetim izi, `manifest.json` ve `SHA256SUMS`. Her paketin özeti ve kim tarafından üretildiği değiştirilemez biçimde kaydedilir.

```bash
unzip beyan-denetci-paketi-*.zip -d paket && cd paket && sha256sum -c SHA256SUMS
```

## REST API (salt okunur)

Beyan, panelde görünen verinin çoğunu salt okunur bir JSON API ile dışarı verir: CI hattında hazırlık skoruna göre kapı koymak, SIEM ya da BT varlık yönetimine envanter aktarmak, KVKK bildirim sürelerini başka bir panoda izlemek ve RiskOps gibi araçlarla risk–kontrol bağını kurmak için. API yalnızca `GET` kabul eder; Beyan'da hiçbir kaydı değiştiremez.

- [Anahtar üretme](#anahtar-üretme)
- [Uç noktalar](#uç-noktalar)
- [Hatalar](#hatalar)
- [curl, PowerShell ve Python ile çağırma](#curl-powershell-ve-python-ile-çağırma)
- [Örnek yanıtlar](#örnek-yanıtlar)
- [Kullanım tarifleri](#kullanım-tarifleri)

### Anahtar üretme

1. Yönetici hesabıyla **Ayarlar → API anahtarları** sayfasını açın.
2. Anahtara nerede kullanılacağını anlatan bir ad verin (`ci-hazirlik-kapisi`, `siem-envanter` gibi) ve **Anahtar üret**'e basın.
3. `byn_` ile başlayan 52 karakterlik anahtar **yalnızca bir kez** gösterilir; hemen bir parola kasasına ya da CI gizli değişkenine kaydedin. Beyan veritabanında yalnızca SHA-256 özetini ve ilk 8 karakterini tutar.
4. Aynı sayfada her anahtarın son kullanım zamanı görünür. Kullanılmayan ya da sızdığından şüphelenilen anahtarı **İptal et** ile kapatın; iptal anında geçerlidir.

Anahtar oluşturma ve iptal işlemleri **Denetim izi** sayfasına `api.token_create` / `api.token_revoke` olarak yazılır. Her entegrasyon için ayrı anahtar açmak, sızıntıda yalnızca o anahtarı iptal edebilmenizi sağlar.

Aşağıdaki örneklerde anahtar ortam değişkeninden okunur:

```bash
export BEYAN_URL=https://beyan.kurum.local
export BEYAN_TOKEN=byn_…        # kabuk geçmişine düşmemesi için `read -s BEYAN_TOKEN` da kullanılabilir
```

### Uç noktalar

Tüm yanıtlar `application/json; charset=utf-8`, `Cache-Control: no-store` ile döner. Tarihler `YYYY-MM-DD`, zaman damgaları Europe/Istanbul saatiyle `YYYY-MM-DD HH:MM:SS` biçimindedir.

| Uç nokta | Yanıt | `status` filtresi |
|---|---|---|
| `GET /api/v1/readiness` | Hazırlık skoru (0–100), not, 8 bileşen, cezalar, engelleyiciler | — |
| `GET /api/v1/soa` | Onaylı son SoA sürümü: sürüm no, onay zamanı, içerik SHA-256, 93 kontrol | — |
| `GET /api/v1/actions` | Aksiyonlar: kaynak, öncelik, kontrol/madde, sahip, termin, gecikme | `active` (varsayılan: açık + sürüyor + tamamlandı), `open`, `in_progress`, `done`, `verified`, `cancelled`, `all` |
| `GET /api/v1/risks` | Risk iştahı ve risk kaydı: olasılık, etki, doğal/kalan puan, işleme, varlıklar | `active` (varsayılan: kapalı olmayanlar), `open`, `treating`, `accepted`, `closed`, `all` |
| `GET /api/v1/risks/{kod}/controls` | Riske bağlı Ek A kontrolleri ve SoA durumları. Kod iç kayıttan (`RSK-…`) ya da RiskOps'tan (`RISK-…`) olabilir | — |
| `GET /api/v1/assets` | Varlık envanteri: tür, sınıf, GBE (C-I-A) puanları, kritiklik, kişisel veri, açık risk sayısı | `active` (varsayılan), `retired`, `all` |
| `GET /api/v1/suppliers` | Tedarikçiler: kategori, kritiklik, veri erişimi, son değerlendirme, eksik sözleşme maddeleri | `current` (varsayılan: sonlandırılmamış), `candidate`, `active`, `suspended`, `terminated`, `all` |
| `GET /api/v1/incidents` | Olaylar: kategori, önem, tespit zamanı, KVKK ihlali, Kurul bildirim son zamanı | `open` (varsayılan: kapanmamış), `new`, `triage`, `contained`, `resolved`, `closed`, `all` |
| `GET /api/v1/compliance/{KOD}` | Bir mevzuat çerçevesinin özeti ve gereksinim bazında kapsaması. Kodlar: `BIG-REHBER`, `KVKK-TIT`, `NIST-CSF-2` | — |

### Hatalar

| HTTP | Gövde | Ne zaman |
|---|---|---|
| `401` | `{"error": "unauthorized", "message": "Authorization: Bearer <anahtar> gerekli."}` | Başlık yok ya da biçim yanlış (`Bearer byn_` + 48 onaltılık karakter beklenir) |
| `401` | `{"error": "unauthorized", "message": "Geçersiz ya da iptal edilmiş anahtar."}` | Anahtar bilinmiyor ya da iptal edilmiş |
| `404` | `{"error": "not_found"}` | Tanımsız mevzuat çerçevesi kodu |
| `404` | Uygulamanın HTML 404 sayfası | Tanımsız yol ya da desene uymayan risk kodu |

Anahtar URL'de (`?token=`) kabul edilmez; yalnızca `Authorization` başlığıyla gönderilir, böylece Nginx erişim günlüklerine düşmez.

### curl, PowerShell ve Python ile çağırma

**curl**

```bash
curl -fsS -H "Authorization: Bearer $BEYAN_TOKEN" "$BEYAN_URL/api/v1/readiness"

# Filtre: yalnızca karar bekleyen riskler
curl -fsS -H "Authorization: Bearer $BEYAN_TOKEN" "$BEYAN_URL/api/v1/risks?status=open"

# Kurum içi CA ile imzalı sertifika: CA dosyasını gösterin (-k kullanmayın)
curl -fsS --cacert /etc/ssl/certs/kurum-ca.pem -H "Authorization: Bearer $BEYAN_TOKEN" "$BEYAN_URL/api/v1/soa"
```

**PowerShell**

```powershell
$h = @{ Authorization = "Bearer $env:BEYAN_TOKEN" }
$r = Invoke-RestMethod -Uri "$env:BEYAN_URL/api/v1/readiness" -Headers $h
"Hazırlık: $($r.score) ($($r.grade))"
$r.blockers | ForEach-Object { " - $_" }

# Geciken aksiyonlar tablo olarak
Invoke-RestMethod "$env:BEYAN_URL/api/v1/actions?status=open" -Headers $h |
  Where-Object overdue | Format-Table code, title, owner, due_date
```

**Python** (`requests`)

```python
import os, requests

s = requests.Session()
s.headers["Authorization"] = f"Bearer {os.environ['BEYAN_TOKEN']}"
base = os.environ["BEYAN_URL"] + "/api/v1"

r = s.get(f"{base}/readiness", timeout=10)
r.raise_for_status()
data = r.json()
print(data["score"], data["grade"])
for name, part in data["parts"].items():
    print(f"  {part['label']:<24} %{part['pct']:>3}  {part['detail']}")
```

### Örnek yanıtlar

Aşağıdaki yanıtlar demo verisinden (`install.sh --demo`) alınmış, uzun diziler kısaltılmıştır.

<details>
<summary><code>GET /api/v1/readiness</code></summary>

```json
{
    "score": 54,
    "grade": "Eksikler var",
    "parts": {
        "annex":     { "label": "Ek A kontrolleri", "pct": 94, "detail": "75 uygulandı, 6 kısmen / 83 uygulanabilir" },
        "clauses":   { "label": "4–10. maddeler", "pct": 90, "detail": "21 karşılandı, 3 kısmen / 25" },
        "tests":     { "label": "Kontrol testleri", "pct": 30, "detail": "5 test planı, 2 gecikmiş ya da hiç test edilmemiş" },
        "actions":   { "label": "Aksiyon takibi", "pct": 83, "detail": "6 açık aksiyonun 1 tanesi gecikmiş" },
        "documents": { "label": "Dokümanlar", "pct": 67, "detail": "4 güncel / 6 doküman" },
        "risks":     { "label": "Risk işleme", "pct": 50, "detail": "6 risk: 2 kabul edildi, 1 planında, 1 gecikmiş, 2 karar bekliyor" },
        "people":    { "label": "Eğitim ve farkındalık", "pct": 54, "detail": "eğitim uyumu %66, politika onayı %42" },
        "suppliers": { "label": "Tedarikçiler", "pct": 67, "detail": "3 etkin tedarikçi, 1 tanesinde eksik" }
    },
    "penalties": [
        { "label": "1 açık büyük uygunsuzluk", "points": 10 },
        { "label": "2 kritik tutarsızlık", "points": 10 }
    ],
    "blockers": [
        "1 büyük uygunsuzluk açık (10.2).",
        "Madde 6.3 Değişikliklerin planlanması karşılanmamış.",
        "Risk iştahını aşan 1 risk için işleme kararı verilmemiş (6.1.3)."
    ]
}
```

</details>

<details>
<summary><code>GET /api/v1/soa</code></summary>

```json
{
    "version": 1,
    "approved_at": "2026-12-03 12:08:24",
    "sha256": "768c187a6dc6658a28cc0ed5fea42891e560ae0d02500982799e9014c0058825",
    "entries": [
        { "control": "5.1", "title": "Bilgi güvenliği politikaları", "applicable": true, "impl_status": "implemented", "owner": "Deniz Yılmaz", "target_date": null },
        { "control": "5.7", "title": "Tehdit istihbaratı", "applicable": true, "impl_status": "partial", "owner": "Zeynep Arslan", "target_date": "2027-02-07" },
        "… 93 kontrol"
    ]
}
```

`impl_status`: `implemented`, `partial`, `not_started` ya da uygulanamaz kontrollerde `null`. Onaylı sürüm yoksa `{"version": null, "entries": []}` döner.

</details>

<details>
<summary><code>GET /api/v1/risks</code></summary>

```json
{
    "appetite": 9,
    "risks": [
        {
            "code": "RSK-2026-0001",
            "title": "Fidye yazılımı ile WMS verisinin şifrelenmesi",
            "owner": "Mehmet Demir",
            "status": "treating",
            "consequence": "availability",
            "likelihood": 4,
            "impact": 5,
            "inherent": 20,
            "treatment": "reduce",
            "residual": 8,
            "target_date": "2027-01-17",
            "next_review": "2027-12-03",
            "controls": 3,
            "assets": ["VRL-2026-0001", "VRL-2026-0004"]
        }
    ]
}
```

`treatment`: `reduce`, `accept`, `transfer`, `avoid` ya da karar verilmemişse `null`. `residual` işleme kararı verilene kadar `null` kalır.

</details>

<details>
<summary><code>GET /api/v1/risks/RSK-2026-0001/controls</code></summary>

```json
{
    "risk": "RSK-2026-0001",
    "controls": [
        { "code": "8.7",  "title": "Kötü amaçlı yazılımlara karşı koruma", "applicable": 1, "impl_status": "implemented" },
        { "code": "8.13", "title": "Bilgi yedekleme", "applicable": 1, "impl_status": "implemented" },
        { "code": "8.20", "title": "Ağ güvenliği", "applicable": 1, "impl_status": "implemented" }
    ]
}
```

Bu uç noktada `applicable` çalışma sürümündeki SoA'dan `1` / `0` olarak gelir; kontrol SoA'da henüz değerlendirilmemişse `applicable` ve `impl_status` `null` olur. Bağlı kontrol yoksa `controls` boş dizidir.

</details>

<details>
<summary><code>GET /api/v1/incidents</code></summary>

```json
[
    {
        "code": "OLY-2026-0001",
        "title": "Sürücü uygulamasında yanlış yapılandırılmış paylaşım bağlantısı",
        "category": "misconfiguration",
        "severity": "high",
        "status": "contained",
        "detected_at": "2026-12-02 06:08:00",
        "personal_data_breach": true,
        "notify_deadline": "2026-12-05 06:08:00",
        "authority_notified_at": null
    }
]
```

`notify_deadline` kişisel veri ihlallerinde tespitten 72 saat sonrasıdır; Kurul'a bildirim kaydedilince `authority_notified_at` dolar.

</details>

<details>
<summary><code>GET /api/v1/suppliers</code></summary>

```json
[
    {
        "code": "TED-2026-0002",
        "name": "Filo Telematik Ltd.",
        "category": "software",
        "criticality": "high",
        "data_access": "personal",
        "status": "active",
        "last_score": 77,
        "last_result": "conditional",
        "next_review": "2026-10-29",
        "review_due": true,
        "missing_clauses": ["cl_sla"]
    }
]
```

</details>

<details>
<summary><code>GET /api/v1/assets</code></summary>

```json
[
    {
        "code": "VRL-2026-0002",
        "name": "Sürücü ve alıcı kişisel verileri",
        "type": "information",
        "owner": "Deniz Yılmaz",
        "classification": "restricted",
        "cia": [3, 2, 2],
        "criticality": 3,
        "personal_data": true,
        "status": "active",
        "open_risks": 2
    }
]
```

`cia` sırasıyla gizlilik, bütünlük, erişilebilirlik puanıdır (1–3).

</details>

<details>
<summary><code>GET /api/v1/compliance/KVKK-TIT</code></summary>

```json
{
    "framework": {
        "code": "KVKK-TIT",
        "name": "KVKK teknik ve idari tedbirler",
        "issuer": "Kişisel Verileri Koruma Kurumu",
        "version": "Kişisel Veri Güvenliği Rehberi esas alınarak"
    },
    "summary": { "met": 24, "partial": 5, "gap": 2, "unmapped": 0, "na": 0, "total": 31, "pct": 87, "conflicts": 4 },
    "requirements": [
        {
            "ref": "İ-05",
            "group": "İdari tedbirler",
            "title": "Çalışanlara eğitim ve farkındalık çalışmaları",
            "state": "partial",
            "pct": 83,
            "controls": ["6.3"],
            "clauses": ["7.2", "7.3"],
            "conflicts": []
        }
    ]
}
```

`state`: `met`, `partial`, `gap`, `unmapped`, `na`. `conflicts`, gereksinimin dayandığı ama SoA'da hariç tutulmuş kontrolleri listeler.

</details>

### Kullanım tarifleri

**CI'da hazırlık kapısı.** Belgelendirme denetiminden önceki sürümlerde skor eşiğin altındaysa ya da engelleyici varsa hattı durdurun:

```bash
#!/usr/bin/env bash
set -euo pipefail
r=$(curl -fsS -H "Authorization: Bearer $BEYAN_TOKEN" "$BEYAN_URL/api/v1/readiness")
score=$(jq -r .score <<<"$r")
echo "BGYS hazırlık skoru: $score"
jq -r '.blockers[] | "::warning::" + .' <<<"$r"
if (( score < 80 )) || [[ $(jq '.blockers | length' <<<"$r") -gt 0 ]]; then
  echo "::error::Hazırlık skoru 80'in altında ya da engelleyici var"; exit 1
fi
```

GitHub Actions'ta `BEYAN_URL` ve `BEYAN_TOKEN` değerlerini depo gizli değişkeni olarak tanımlayın; çalıştırıcının Beyan sunucusuna ağ erişimi olmalıdır (genellikle kurum içi, kendi barındırdığınız bir runner).

**Süresi yaklaşan KVKK bildirimleri.** Kurul'a henüz bildirilmemiş kişisel veri ihlallerini kalan süreyle listeler; izleme sistemine ya da bir sohbet kanalına bağlanabilir:

```bash
curl -fsS -H "Authorization: Bearer $BEYAN_TOKEN" "$BEYAN_URL/api/v1/incidents" | jq -r '
  .[] | select(.personal_data_breach and .authority_notified_at == null)
      | "\(.code)\tson: \(.notify_deadline)\t\(.title)"'
```

**Risk kaydını CSV olarak dışa aktarma** (Excel, Power BI vb. için):

```bash
curl -fsS -H "Authorization: Bearer $BEYAN_TOKEN" "$BEYAN_URL/api/v1/risks?status=all" | jq -r '
  ["kod","başlık","sahip","durum","olasılık","etki","doğal","işleme","kalan","termin"],
  (.risks[] | [.code,.title,.owner,.status,.likelihood,.impact,.inherent,.treatment,.residual,.target_date])
  | @csv' > riskler.csv
```

**İştahı aşan, kararı verilmemiş riskler** (Python):

```python
d = s.get(f"{base}/risks", params={"status": "open"}, timeout=10).json()
for r in d["risks"]:
    if r["inherent"] > d["appetite"] and r["treatment"] is None:
        print(f"{r['code']}  {r['inherent']:>2} puan  {r['owner']:<15} {r['title']}")
```

**SoA bütünlüğünü doğrulama.** Denetçiye verilen SoA'nın, sistemdeki onaylı sürümle aynı olduğunu `sha256` alanıyla karşılaştırın. Aynı özet denetçi paketinde `manifest.json` içindeki `content_sha256` alanında ve `SHA256SUMS` dosyasında `01-soa/soa-v….json` satırında da görünür:

```bash
curl -fsS -H "Authorization: Bearer $BEYAN_TOKEN" "$BEYAN_URL/api/v1/soa" | jq -r '"Sürüm \(.version)  \(.approved_at)  \(.sha256)"'
```

**SIEM / CMDB'ye envanter aktarımı.** Kişisel veri içeren ve kritikliği en yüksek varlıkları düzenli olarak çekip etiketleyin:

```powershell
Invoke-RestMethod "$env:BEYAN_URL/api/v1/assets" -Headers $h |
  Where-Object { $_.personal_data -and $_.criticality -eq 3 } |
  Select-Object code, name, type, owner, classification, @{n='CIA';e={$_.cia -join '-'}} |
  Export-Csv kritik-varliklar.csv -NoTypeInformation -Encoding UTF8
```

**RiskOps'tan kontrol durumunu sorma.** RiskOps'taki bir riskin (`RISK-…`) hangi Ek A kontrolleriyle azaltıldığını ve bu kontrollerin SoA'da ne durumda olduğunu getirir. Ayrıntı için [RiskOps bağlantısı](#riskops-bağlantısı):

```bash
curl -fsS -H "Authorization: Bearer $BEYAN_TOKEN" "$BEYAN_URL/api/v1/risks/RISK-2026-0007/controls" \
  | jq -r '.controls[] | "\(.code)\t\(.impl_status // "değerlendirilmedi")\t\(.title)"'
```

**Mevzuat açıklarını raporlama.** Bir çerçevede karşılanmayan ya da çelişkili gereksinimler:

```bash
curl -fsS -H "Authorization: Bearer $BEYAN_TOKEN" "$BEYAN_URL/api/v1/compliance/KVKK-TIT" | jq -r '
  "Kapsama: %\(.summary.pct)",
  (.requirements[] | select(.state == "gap" or (.conflicts | length) > 0)
     | "\(.ref)\t\(.state)\t\(.title)")'
```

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
assets ──< risk_assets >── risks ──< risk_controls >── controls
   │                         └──< risk_history         (yalnızca eklenebilir)
suppliers ──< supplier_assessments                      (yalnızca eklenebilir)
incidents ──< incident_events · incident_assets · incident_controls
personnel ──< training_records >── trainings ;  personnel ──< document_acks >── documents
frameworks ──< fw_requirements ──< fw_mappings >── controls
mail_queue · notification_prefs · audit_packs
api_tokens · sequences (AKS-, DEN-, BUL-, YGG-, RSK-, VRL-, TED-, OLY-, EGT-)
audit_log                           (yalnızca eklenebilir)
```

Bir SoA silinmez ya da üzerine yazılmaz; her değişiklik yeni bir sürümdür. Onaylı sürüm yerini yenisine bıraktığında `superseded` olur, içeriği ve özeti aynen kalır. Böylece "geçen yılki denetimde hangi kontrolü neden hariç tutmuştuk?" sorusu her zaman yanıtlanabilir.

---

## Geliştirme ve test

157 entegrasyon testi gerçek bir MariaDB'ye karşı, **uygulama hesabıyla** çalışır. Böylece kuralların yalnızca PHP kodunda değil, veritabanında da geçerli olduğu doğrulanır: testler doğrudan SQL ile onaylı kaydı değiştirmeyi, tetikleyiciyi silmeyi, denetim izini değiştirmeyi, doğrulanmış aksiyonu düzenlemeyi, uygunsuzluğu aksiyonsuz kapatmayı, test kaydını silmeyi, risk sahibi olmayan birinin kalan riski kabul etmesini, değerlendirmesiz tedarikçiyi etkinleştirmeyi, olayı kök nedensiz kapatmayı ve eğitim kaydını değiştirmeyi dener ve her birinin reddedildiğini kontrol eder. LDAP girişi sahte dizinle, denetçi paketi ZIP içeriği ve özetleriyle sınanır. TOTP, RFC 6238'in resmî test vektörleriyle doğrulanır. Ana sayfalar ve adım adım formlar duman testinden geçer; rol kısıtları (izleyici kurulum sihirbazını açamaz, olay bildirirken ekip adımını görmez) ayrıca sınanır.

```bash
BEYAN_CONFIG=tests/config.test.php php tests/run.php
```

CI iki iş çalıştırır: MariaDB 10.11'e karşı testler, ve temiz bir `ubuntu-24.04` makinesinde `install.sh`'nin iki kez çalıştırılması ve ardından duman testi.

---

## Telif

ISO/IEC 27001 standardının metni ISO'nun telifindedir. Bu depoda **yalnızca kontrol numaraları ve projenin kendi yazdığı kısa Türkçe başlıklar** bulunur ([`003_controls.sql`](database/migrations/003_controls.sql)). Standardı satın almış bir kurum, resmî kontrol metnini kendi kurulumunda her kontrolün *Lisanslı kontrol metni* alanına girebilir; bu metin depoya girmez.

## Lisans

MIT
