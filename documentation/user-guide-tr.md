---
title: "ERT Appointment Booking — Kullanım Kılavuzu"
subtitle: "Sürüm 1.1.0 · ücretsiz eklenti"
lang: tr
---

# Bu kılavuz hakkında

Bu kılavuz, WordPress için ücretsiz randevu eklentisi **ERT Appointment Booking**'in kurulumunu ve kullanımını anlatır. 1.1.0 sürümünü kapsar.

Ücretsiz eklenti tek bir randevu takvimi sunar. Personel, bölümler ve entegrasyonlar ayrı satılan **ERT Appointment Pro** eklentisiyle gelir; onun ayrı bir kılavuzu vardır.

Geliştirici bilgileri (hook'lar, betiklerin derlenmesi) eklentinin WordPress.org sayfasındaki SSS bölümünde ve eklentideki `readme.txt` dosyasındadır.

# Gereksinimler

| | En az |
|---|---|
| WordPress | 6.2 |
| PHP | 8.1 |
| MySQL / MariaDB | 5.7 / 10.3 |

Eklenti harici bir hesap istemez ve hiçbir veriyi dış servislere göndermez. E-postalar WordPress'in kendi e-posta işleviyle gönderilir.

# Kurulum

1. WordPress yönetim panelinde **Eklentiler → Yeni Ekle**'ye gidin.
2. **ERT Appointment Booking**'i arayın, **Şimdi Kur**'a ve ardından **Etkinleştir**'e tıklayın.
3. Yönetim menüsünde **ERT Randevular** menüsü görünür.

ZIP dosyasından kurmak için **Eklentiler → Yeni Ekle → Eklenti Yükle**'yi kullanın.

## Kurulumu kontrol etme

**ERT Randevular → Ayarlar**'ı açın. Sayfanın üstündeki **Kurulum Kontrol Listesi**, eklentinin veritabanı tablolarının, rollerinin ve yetkilerinin var olup olmadığını gösterir.

- Tümü hazırsa her satırda **Hazır** yazar.
- **Eksik** görünen bir satır varsa **Şimdi Onar**'a, ardından **Yeniden Kontrol Et**'e tıklayın.

# Hızlı başlangıç

İlk randevuyu almak için:

1. **Çalışma Saatleri**: randevu kabul ettiğiniz gün ve saatleri girin.
2. **Ayarlar**: randevu süresini, randevular arası bekleme süresini ve randevuların otomatik onaylanıp onaylanmayacağını seçin.
3. **Formlar**: varsayılan formu (ad, e-posta, telefon) kontrol edin, gerekirse alan ekleyin.
4. **Bildirimler**: e-posta metinlerini gözden geçirin.
5. Randevu formunu bir sayfaya ekleyin (bkz. *Randevu formunu gösterme*).
6. Sayfayı ziyaretçi olarak açıp deneme randevusu alın.

# Yönetim paneli

Tüm ekranlar yönetim menüsündeki **ERT Randevular** altındadır. Panel gösterge paneliyle açılır; ekranlar arasında panelin kendi kenar çubuğuyla geçilir.

## Gösterge Paneli

Gösterge paneli randevularınızı özetler:

- **Bugünkü Randevular**
- **Onay Bekleyenler**: onayınızı bekleyen randevular
- **Yaklaşan Randevular**
- **Bu Ay**: bu ayki randevu sayısı
- **Son Alınan Randevular**: randevu tarihine ya da alınma tarihine göre sıralanabilir

Bekleyen randevular doğrudan gösterge panelinden onaylanabilir veya iptal edilebilir.

## Randevular

Randevu listesi her randevuyu müşteri, tarih ve saat, süre ve durum bilgisiyle gösterir.

**Randevu bulma**

- **Müşteri ara…**: müşteri adına veya e-postasına göre arama
- Durum filtresi (Beklemede, Onaylandı, İptal Edildi, Tamamlandı, Yeniden Planlandı, Gelmedi)
- Tarih aralığı (başlangıç / bitiş)

**Tek randevu üzerindeki işlemler**

| İşlem | Sonuç |
|---|---|
| **Onayla** | Durum *Onaylandı* olur; müşteriye "Rezervasyon Onaylandı" e-postası gider. |
| **Onayı Geri Al** | Onaylı randevuyu yeniden *Beklemede* durumuna alır. |
| **Tamamlandı olarak işaretle** / **Müşteri gelmedi** | Onaylı randevunun saati başladıktan sonra görünür. Son durumu belirler ve şablonu varsa ilgili e-postayı gönderir. |
| **Randevuyu İptal Et** | İsteğe bağlı bir iptal nedeni sorar, saati yeniden boşaltır ve "Rezervasyon İptal Edildi" e-postasını gönderir. Neden, `{{cancellation_reason}}` olarak kullanılabilir. |
| **Sil** | Randevuyu kalıcı olarak siler. |

**Toplu işlemler**: birden çok randevuyu seçip **Toplu Onay**, **Toplu Ret** veya **Toplu Sil**'i kullanın.

### Randevu durumları

| Durum | Anlamı |
|---|---|
| Beklemede | Randevu alındı, onay bekliyor (otomatik onay kapalıyken). |
| Onaylandı | Kabul edildi. Hatırlatma e-postaları yalnızca onaylı randevular için gider. |
| İptal Edildi | Sizin ya da müşterinin iptal ettiği randevu. Saat yeniden alınabilir. |
| Yeniden Planlandı | Taşınan randevunun eski kaydı; yeni saat ayrı bir kayıttır. |
| Tamamlandı / Gelmedi | Geçmiş randevuların son durumları. |

## Çalışma Saatleri

Bu ekran randevu alınabilecek zamanları belirler.

- **Haftalık saatler**: her gün için açılış ve kapanış saatini girin veya günü **Kapalı** olarak işaretleyin.
- **Molalar**: çalışma saatleri içinde öğle arası gibi zamanları kapatır. Mola tek bir güne ya da **Her Gün**'e uygulanabilir.
- **Özel Günler**: tek bir tarihi değiştirir. Tarihi **Kapalı** (ör. resmî tatil) yapabilir veya **Özel Saatler** verebilirsiniz.

Randevu saatleri bu saatlerden ve **Ayarlar**'daki süre ile bekleme süresinden üretilir. Bir saat alındığı anda listeden kalkar.

## Formlar

Form oluşturucu, müşterinin saat seçtikten sonra dolduracağı alanları belirler.

**Form oluşturma veya düzenleme**

1. **Yeni Form**'a ya da mevcut bir formda **Düzenle**'ye tıklayın.
2. **Form Adı** girin.
3. **Alan Ekle** ile alan ekleyin. Alan türleri: metin (Text), e-posta (Email), telefon (Phone), sayı (Number), tarih (Date), çok satırlı metin (Textarea), açılır liste (Dropdown) ve onay kutusu (Checkbox).
4. Her alan için **Alan Etiketi**, **Yer Tutucu**, **Yardım Metni** ve **Zorunlu** seçeneğini ayarlayın. Açılır listelerde **Seçenekler** (etiket ve değer) de girilir.
5. İsterseniz gönder butonunun yazısını **Randevu Butonu Metni** ile değiştirin.
6. **Önizleme**'yi kontrol edip **Kaydet**'e tıklayın.

Ad ve e-posta alanlarını silmeyin: onay e-postası için e-posta adresi gerekir.

**Ön Yüz Stili**

Formlar ekranındaki **Ön Yüz Stili** paneli, randevu formunun renklerini, köşelerini, yazı boyutlarını ve saat düğmelerinin kenarlığını temanıza uydurmanızı sağlar. Altındaki önizleme her adımdaki sonucu gösterir.

## Bildirimler

Bildirimler ekranı e-posta şablonlarını listeler. Her şablonun bir olayı, alıcısı (müşteri veya yönetici), konusu ve metni vardır.

| Olay | Ne zaman gönderilir |
|---|---|
| Yeni Rezervasyon (Beklemede) | Randevu alınıp onay beklediğinde |
| Rezervasyon Onaylandı | Randevu (otomatik ya da sizin tarafınızdan) onaylandığında |
| Rezervasyon İptal Edildi | Randevu iptal edildiğinde |
| Rezervasyon Yeniden Planlandı | Randevu başka bir saate taşındığında |
| Randevu Tamamlandı | Randevu tamamlandı olarak işaretlendiğinde |
| Gelmedi Olarak İşaretlendi | Müşteri gelmedi olarak işaretlendiğinde |
| 24 Saat Hatırlatma / 1 Saat Hatırlatma | Onaylı randevudan 24 saat ve 1 saat önce |

- Şablonu değiştirmek için **Düzenle**'ye tıklayın; **Aktif** anahtarıyla açıp kapatın.
- **Hızlı Şablon Kombinasyonları → Kullanıcı + Yönetici E-postası Oluştur**, bir olay için müşteri ve yönetici şablonunu tek adımda oluşturur.
- **Kullanılabilir Yer Tutucular** listesi kullanabileceğiniz değişkenleri gösterir; tıklayınca metne eklenir.

**Yer tutucular**

| Yer tutucu | İçerik |
|---|---|
| `{{customer_name}}`, `{{customer_email}}`, `{{customer_phone}}` | Müşteri bilgileri |
| `{{appointment_date}}`, `{{appointment_time}}` | Randevu tarihi ve saati |
| `{{appointment_location}}` | Ayarlar'daki **Randevu Lokasyonu** |
| `{{arrival_buffer}}`, `{{arrival_instructions}}` | Erken geliş süresi ve metni |
| `{{post_booking_instructions}}` | Ayarlar'daki **Randevu Sonrası Talimatlar** |
| `{{notes}}` | Müşterinin notu |
| `{{cancellation_reason}}` | İptal sırasında girilen neden |
| `{{manage_url}}` | Müşterinin bu randevuyu giriş yapmadan görüp iptal edebileceği veya yeniden planlayabileceği kişisel, güvenli bağlantı |
| `{{booking_url}}` | Randevu formunuzun bulunduğu sayfa |
| `{{admin_url}}` | Yönetim panelindeki randevu listesi (yönetici e-postaları için) |
| `{{site_name}}`, `{{site_url}}` | Siteniz |

### Hatırlatmalar ve WP-Cron

Hatırlatmalar saatte bir çalışan bir WP-Cron göreviyle gönderilir. WP-Cron siteye biri girdiğinde çalışır; az ziyaret alan sitelerde hatırlatmalar gecikebilir. Saatin tam tutması için barındırma firmanızdan `wp-cron.php`'yi birkaç dakikada bir gerçek bir sunucu cron'u ile çalıştırmasını isteyin.

### Gönderen ve teslim

Göndereni **Ayarlar → E-posta gönderen** bölümünden belirleyin: **Gönderen adı**, **Gönderen e-postası** ve **Yönetici bildirim e-postası** ("yeni randevu" gibi yönetici e-postalarının gideceği adres). E-postaların spam olarak işaretlenmemesi için kendi alan adınızdaki bir gönderen adresi kullanın. Boş alanlarda site adı ve sitenin yönetim e-posta adresi kullanılır. E-postalar ulaşmıyorsa bir SMTP eklentisi kurun; SMTP eklentisinin göndereni değiştirebileceğini unutmayın.

## Ayarlar

| Ayar | Ne işe yarar |
|---|---|
| Randevu Süresi (dakika) | Her randevu saatinin uzunluğu. |
| Randevular Arası Bekleme Süresi (dakika) | Her randevudan sonra boş bırakılan süre. |
| Erken Geliş Süresi (dakika) | Müşterinin ne kadar erken gelmesi gerektiği. E-postalarda kullanılır; **Erken Geliş Hatırlatması** açıksa müşteriye hatırlatılır. |
| Rezervasyon Kapanış Süresi (saat) | Randevudan kaç saat önce randevu alımının kapanacağı. |
| Maks. İleri Tarih (gün) | Müşterilerin kaç gün sonrasına kadar randevu alabileceği. |
| Randevuları otomatik onayla | Açık: randevular hemen onaylanır. Kapalı: siz onaylayana kadar *Beklemede* kalır. |
| Randevu Başlangıç Tarihi / Randevu Bitiş Tarihi | İsteğe bağlı: bu aralık dışında randevu alınmaz (ör. sezon). |
| Tarih Giriş Biçimi | Tarih seçicilerin biçimi: otomatik (site dili), gün/ay/yıl, ay/gün/yıl veya yıl/ay/gün. |
| Randevu Lokasyonu | Randevunun adresi veya yeri; e-postalarda kullanılabilir. |
| Randevu Formu Giriş Metni | Formun üstünde gösterilen metin ve kutu rengi. |
| Randevu Sonrası Talimatlar | Randevudan sonra gösterilen ve e-postalarda kullanılabilen metin ve kutu rengi. |
| Müşteriler çevrim içi iptal edebilir | Kapalı: **İptal** butonu müşterilere gösterilmez; sizinle iletişime geçmeleri gerekir. |
| Müşteriler çevrim içi yeniden planlayabilir | Kapalı: **Yeniden Planla** butonu müşterilere gösterilmez. |
| Değişiklik süresi (saat önce) | Müşteriler randevuya bu kadar saat kala iptal veya yeniden planlama yapamaz. `0` = randevu başlayana kadar. |
| Gönderen adı / Gönderen e-postası / Yönetici bildirim e-postası | Bkz. *Gönderen ve teslim*. |
| Eklenti silindiğinde tüm verileri sil | Bkz. *Kaldırma*. |

İptal kuralları yalnızca müşterilere uygulanır. Siz randevuyu yönetim panelinden her zaman iptal edebilirsiniz.

**Randevuları otomatik onayla** kapalıyken müşterinin başka bir saate taşıdığı onaylı randevu yeniden *Beklemede* durumuna döner ve onayınızı bekler.

# Randevu formunu gösterme

## Blok

Blok düzenleyicide sayfaya **ERT Randevu Formu** bloğunu ekleyin. Kenar çubuğundaki ayarlardan form seçebilirsiniz.

## Kısa kod

| Kısa kod | Amaç |
|---|---|
| `[erta_booking]` | Varsayılan formla randevu formu |
| `[erta_booking form="ID"]` | Belirli bir formla randevu formu (ID, Formlar ekranında görünür) |
| `[erta_my_appointments]` | Müşteri sayfası: e-posta bağlantısındaki randevu veya müşterinin giriş yapmışken aldığı randevular |

# Müşteri tarafı

## Randevu alma

1. Müşteri takvimden bir gün seçer. Kapalı günler seçilemez. Açık olup tüm saatleri dolmuş günler **Dolu** olarak işaretlenir; böyle bir gün seçildiğinde başka bir gün seçmesini isteyen bir not görünür.
2. Uygun bir saat seçer.
3. Formu doldurup randevu butonuna tıklar.
4. **Randevu Sonrası Talimatlar**'ı içeren bir onay ekranı görür ve e-posta gönderilir.

İki müşteri aynı saati seçerse yalnızca ilk randevu kaydedilir; ikinci müşteriden başka bir saat seçmesi istenir.

## Randevuları yönetme

Müşteriler randevularını hesapları olsun ya da olmasın kendileri yönetir:

1. İçinde `[erta_my_appointments]` bulunan bir sayfa oluşturun (örneğin kısa adı `my-appointments`). Eklenti bu sayfayı kendiliğinden bulur.
2. Her onay e-postasında kişisel bir bağlantı bulunur (`{{manage_url}}` yer tutucusu). Bu bağlantı o sayfayı açar ve randevuyu giriş yapmadan gösterir. Bağlantı imzalıdır ve yalnızca o randevu için geçerlidir.
3. **İptal** isteğe bağlı bir neden sorar ve saati boşaltır.
4. **Yeniden Planla** yeni bir tarih sorar, ardından o gündeki yalnızca boş saatleri gösterir. Onaylandığında müşteriye yeni bağlantıyı içeren bir e-posta gider.
5. Sayfayı doğrudan açan müşteriler, giriş yapmışken aldıkları **Yaklaşan** ve **Geçmiş** randevuları görür.

Butonların görünüp görünmeyeceği **Ayarlar → Müşteri iptali ve yeniden planlama** bölümüne bağlıdır. Süre dolduysa müşteri, sizinle iletişime geçmesini isteyen bir not görür.

# Diller

Eklenti ön yüzde site dilini (**Ayarlar → Genel → Site Dili**), yönetim panelinde kullanıcının profil dilini kullanır. Çeviriler [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/ert-appointment/) üzerinden gelir; diliniz için hazır olduğunda WordPress kendiliğinden kurar. Çevirilere herkes katkı verebilir.

# Gizlilik

Müşteri adları, e-posta adresleri, telefonlar ve form yanıtları yalnızca WordPress veritabanınızda tutulur. Kişisel veri toplayan her formda olduğu gibi randevu formunu da gizlilik politikanızda belirtin.

# Kaldırma

- Eklentiyi **devre dışı bırakmak** verileri korur.
- Eklentiyi **silmek** varsayılan olarak randevuları ve ayarları korur; yeniden kurulumda kaldığınız yerden devam edersiniz.
- Her şeyi kaldırmak için önce **Ayarlar → Eklenti silindiğinde tüm verileri sil**'i açın, ardından eklentiyi Eklentiler ekranından silin. Randevular, formlar, ayarlar ve eklentinin veritabanı tabloları kalıcı olarak silinir.

Zamanlanmış görevler ve geçici veriler eklenti silindiğinde her durumda kaldırılır.

# Sorun giderme

| Sorun | Kontrol edin |
|---|---|
| Hiç saat görünmüyor | O günün çalışma saatleri, özel günler, **Rezervasyon Kapanış Süresi**, **Maks. İleri Tarih**, randevu başlangıç ve bitiş tarihleri. |
| E-postalar gelmiyor | Şablonun **Aktif** olması; sitenin e-posta gönderebilmesi (SMTP eklentisi kurun); spam klasörü. |
| Hatırlatmalar geç geliyor | WP-Cron ziyarete bağlıdır; sunucu cron'u kurun. |
| Panelde "erişim izni yok" hatası | **Ayarlar → Kurulum Kontrol Listesi**'nde **Şimdi Onar**'a tıklayın. |
| Müşteri iptal edemiyor | Yayımlanmış bir sayfada `[erta_my_appointments]` bulunmalı; **Ayarlar**'daki iptal kurallarını ve süreyi kontrol edin; e-posta şablonunda `{{manage_url}}` yer tutucusu olmalı. |

# ERT Appointment Pro

İsteğe bağlı Pro eklentisi ücretsiz eklentiye şunları ekler:

- kendi çalışma saatleri ve ayarları olan personel ve bölümler, personel paneli;
- bölüm veya personel seçimli randevu akışları, sayfa bazında ön seçili veya kilitli seçimler;
- çevrim içi ödeme (PayTR, iyzico, Stripe, PayPal): Pro 1.2.0'da yok, sonraki bir sürüm için planlanıyor;
- Google Takvim eşitleme, Zoom toplantıları, SMS (Twilio, NetGSM) ve WhatsApp bildirimleri;
- dolu günlerde bekleme listesi;
- bölüm sorumluları: herhangi bir kullanıcıya bir bölümün takvimini ve randevularını ayrı ayrı yetkilerle yönetme imkânı;
- raporlar.

Pro, ücretsiz eklentinin yanına kurulur ve onun etkin olmasını gerektirir. Ücretsiz eklentideki hiçbir özellik kilitli veya süreli değildir.

# Destek

Sorularınızı WordPress.org'daki eklenti destek forumunda sorabilirsiniz.
