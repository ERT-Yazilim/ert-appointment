---
title: "ERT Appointment Booking — Değişiklikler"
lang: tr
---

*ERT Appointment Booking 1.1.6 ve ERT Appointment Pro 1.2.3 · Son güncelleme: 25 Aralık 2026*

Bu sayfa her sürümde nelerin değiştiğini sade bir dille anlatır. Güncellemeleri **Pano → Güncellemeler** ekranından yapın: ücretsiz eklenti WordPress.org'dan, Pro eklentisi ise lisansı etkinleştirildikten sonra ertyazilim.com'dan güncellenir.

**Güncelleme sırası:** Bir Pro sürümü ücretsiz eklentinin daha yeni bir sürümünü gerektiriyorsa önce ücretsiz eklentiyi güncelleyin. Pro 1.2.0, ücretsiz eklentinin 1.1.2 veya daha yeni sürümünü gerektirir.

# Ücretsiz eklenti (ERT Appointment Booking)

## 1.1.6 — 25 Aralık 2026

**Düzeltilen**

- Günün bir bölümünde Başlangıç ekranı yanlış günün randevularını listeliyor ve sayıyordu; **Çalışma Saatleri** altında eklenen yeni özel gün de yanlış tarihle açılıyordu. Türkiye'de bu, gece yarısından sonraki ilk üç saatte oluyordu. "Bugün" artık UTC'den değil, kendi saatinizden alınır.
- Başlangıç ekranındaki **Bu Ay** kutusu tüm randevuların sayısını gösteriyordu. Artık tarihi içinde bulunulan aya düşen randevuları sayar.
- Başlangıç ekranındaki **Onaylandı** kutusu yalnızca yaklaşan ilk 100 randevu içinde sayıyordu; yoğun takvimlerde eksik gösteriyordu.
- Tabletlerde ve yan tutulan telefonlarda eklentinin menüsü artık sayfanın üstüne geçer; önceden sayfanın yanında kalıp sayfayı sıkıştırıyordu.
- Telefonlarda **Çalışma Saatleri** ekranı artık ekrandan taşmaz: saat alanları etiketlerinin altına geçer.

## 1.1.5 — 24 Aralık 2026

**Düzeltilen**

- Eklentinin yönetim ekranlarında bir menü ögesine ilk tıklamada bazen eski sayfa açık kalıyor ya da başka bir sayfa açılıyordu.
- Etkin menü ögesi ve ayar sekmesi, fare ya da parmak üzerindeyken de vurgulu kalır; artık yalnızca sayfa yenilenince maviye dönmüyor.

**Değişen**

- Küçük ekranlarda form etiketleri alanların üstünde durur; form ve bildirim düzenleyicileri sütunlara sıkışmak yerine alt alta dizilir.
- Aç/kapa düğmeleri gerçek bir anahtar gibi görünür: topuz yolun üzerinde kayar.

## 1.1.4 — 23 Aralık 2026

**Yeni**

- **Eklentiler** ekranında eklentinin altında **Ayarlar** bağlantısı.

**Düzeltilen**

- Dokunmatik ekranlarda ve dar yönetim pencerelerinde **ERT Appointments** menü başlığına tıklayınca eklenti açılmıyordu; artık ilk tıklamada açılır.

**Değişen**

- Kurulum kontrol listesindeki "Veritabanı sürümü eklentiyle eşleşiyor" maddesi "Veritabanı şeması güncel (şema sürümü …)" oldu. Parantezdeki numara eklentinin değil, veritabanı tablolarının sürümüdür.

## 1.1.3 — 21 Aralık 2026

**Düzeltilen**

- Kalıcı bağlantılar **Ayarlar → Kalıcı bağlantılar** ekranında "Düz" olarak ayarlıyken randevu takvimi, boş saatler, e-postalardaki randevu yönetim bağlantısı ve yönetim ekranlarındaki randevu listesi yüklenmiyordu.

## 1.1.2 — WordPress.org'daki ilk sürüm

**Yeni**

- Müşteriler randevu e-postalarındaki güvenli bağlantıyla, hesap açmadan randevularını görebilir, iptal edebilir veya erteleyebilir.
- İptal kuralları: çevrim içi iptal ve ertelemeye izin verme ya da kapatma, randevudan kaç saat öncesine kadar yapılabileceği.
- E-postaların gönderen adı ve adresi ile yönetici bildirimlerinin gideceği adres Ayarlar'dan belirlenebilir.
- Tamamen dolu günler randevu takviminde işaretlenir.
- Randevular **Araçlar → Kişisel verileri dışa aktar** ve **Kişisel verileri sil** araçlarına dahildir; eklenti gizlilik politikanız için metin önerir.
- **Ayarlar → Genel** altında "Eklenti silindiğinde tüm verileri sil" ayarı.
- Ön yüz stil ayarları ücretsiz eklentide de kullanılabilir.
- Randevular tamamlandı veya gelmedi olarak işaretlenebilir; istenirse e-posta gönderilir.
- Saat düğmelerinin kenarlık kalınlığı ve rengi Ön Yüz Stili'nden ayarlanabilir.

**Güvenlik**

- Bir randevuyu yalnızca yöneticiler, randevuyu alan hesap veya müşterinin e-postasındaki güvenli bağlantıyı açan kişi görebilir. Aynı e-posta adresine sahip başka bir hesap randevuyu açamaz.
- Onaylama, onayı geri alma, tamamlandı ve gelmedi olarak işaretleme işlemlerinin her biri kendi iznini denetler. İptal ve erteleme istekleri randevuya ve isteyen kişiye göre denetlenir.
- Bildirimler ekranındaki e-posta şablonu önizlemesi korumalı bir çerçevede gösterilir; şablona yazılan HTML yönetim ekranında çalışamaz.

**Düzeltilen**

- İki müşteri aynı saate randevu alabiliyordu.
- Onay bekleyen randevu başka bir saate taşınınca onaylanmış sayılıyordu.
- Boş saat olsa bile bugün seçilemiyordu.
- E-postalardaki saatler ve ertelenen randevular, sitenin saat dilimi farkı kadar kayabiliyordu.
- Randevu süresi, son randevu alma süresi ve en uzak randevu tarihi ayarları yeni kurulumlarda uygulanmıyordu.
- Özel günler açık, etkin e-posta şablonları kapalı görünüyordu.
- Geniş tablolar yönetim ekranlarını yana kaydırıyordu.
- Bazı metinler çevrilemiyordu; gün adları ve tarihler artık site dilini izler.
- Randevular ve Pano ekranlarındaki tarihler WordPress kullanıcısının dili yerine tarayıcının dilini izliyordu.
- Eklentinin tabloları eksikse günlüğe veritabanı hatası yazılıyordu; eklenti artık kurulumunu onarır.

**Değişen**

- Eklentinin yeni adı **ERT Appointment Booking** (önceki: Appointment Booking by ERT).
- Ücretsiz eklenti tek takvimde eksiksiz bir randevu akışı sunar. Personel, bölümler, ödemeler, entegrasyonlar ve raporlar Pro eklentisindedir.
- Otomatik onay kapalıyken müşterinin taşıdığı onaylı randevu yeniden onay bekler.
- Çeviriler translate.wordpress.org üzerinden gelir.

Önceki sürümler WordPress.org'da yayınlanmadı.

# Pro eklentisi (ERT Appointment Pro)

## 1.2.3 — 25 Aralık 2026

**Düzeltilen**

- Pro güncellendikten sonra **Eklentiler** ekranında güncelleme bildirimi kalıyor, güncellemeyi ikinci kez başlatmak gerekiyordu. Bildirim artık ilk güncellemeyle kalkar.
- **Eklentiler** ekranında Pro'nun "Otomatik güncellemeyi aç" bağlantısı yalnızca bekleyen bir güncelleme varken görünüyordu. Artık her zaman görünür; otomatik güncelleme önceden açılabilir.
- **Raporlar** ekranının varsayılan tarih aralığı, bölüm ve personel takvimlerine eklenen yeni özel gün ve randevu formundaki arama kutusunun en erken tarihi günün bir bölümünde bir gün kayıyordu; Türkiye'de bu, gece yarısından sonraki ilk üç saatte oluyordu. Artık kendi saatinizdeki tarih kullanılır. (Başlangıç ekranı ve **Çalışma Saatleri** için aynı düzeltme ücretsiz eklentinin 1.1.6 sürümündedir.)
- Randevu formunda bölüm seçildikten sonra bir an için bütün bölümlerin personeli listeleniyordu. Liste artık seçilen bölümün personeli gelene kadar "Yükleniyor…" gösterir.
- **Ayarlar → Bütünleştirmeler** kartlarında etiketler alanların üstünde durur ve uzun değerler kartın dışına taşmaz.
- Telefonlarda **Raporlar** ekranındaki tarih süzgeci alt satıra geçer; **Uygula** düğmesi ekranın dışında kalmaz.

**Değişen**

- Türkçe çeviride 71 metin WordPress'in resmî Türkçe sözlüğüne göre düzeltildi.

## 1.2.2 — 24 Aralık 2026

**Düzeltilen**

- Lisans ekranında lisansın bağlı olduğu hesabın adı "Müşteri" yerine "Hesap sahibi" başlığıyla gösterilir. (1.2.1'deki değişiklik bu ekrana yansımamıştı.)
- Küçük ekranlarda entegrasyon kartlarının durum rozeti, başlığı sıkıştırmak yerine başlığın altına iner.

## 1.2.1 — 24 Aralık 2026

**Değişen**

- Lisans ekranındaki "Müşteri" etiketi "Hesap sahibi" oldu.

## 1.2.0 — 21 Aralık 2026

Ücretsiz eklentinin 1.1.2 veya daha yeni sürümünü gerektirir.

**Önemli:** Bu sürümde ödeme sağlayıcısı olarak yalnızca iyzico vardır. Ödeme bölümü, randevu ancak ödeme doğrulandıktan sonra onaylanacak şekilde yeniden yazıldı. PayTR, Stripe ve PayPal, testleri tamamlandığında sonraki bir sürümde geri gelecek. Mevcut randevuların ödeme bilgileri korunur. Daha önce PayTR, Stripe veya PayPal kullandıysanız **Ayarlar → Ödeme** sekmesinde iyzico'yu seçin veya **Onay için ödeme zorunlu** seçeneğini kapatın. Bunu yapana kadar ödeme gerektiren randevular alınamaz.

**Yeni**

- Bölümlerin ve personelin kendi çalışma saatleri, molaları, özel günleri, randevu formu ve ayarları tek ekranda düzenlenir.
- Personel kendi Google Takvim'ini kendi panelinden bağlayabilir. Diğer randevular yöneticinin bağladığı takvime eklenir.
- WhatsApp bildirimleri Meta'da onaylanmış şablonlarla gönderilir. Her bildirim için müşteriye ve personele gidecek şablon seçilir, test mesajı gönderilebilir.
- Varsayılan ülke kodu, ülke kodu olmadan yazılan telefon numaralarına eklenir (SMS ve WhatsApp).
- Geride kalan Zoom toplantıları ve takvim etkinlikleri otomatik silinir.

**Düzeltilen**

- Saat dilimi UTC olmayan sitelerde takvim etkinlikleri yanlış saatte oluşuyordu.
- Onay e-postası Zoom bağlantısı hazır olmadan gönderiliyordu.
- Twilio veya NetGSM'in reddettiği SMS'ler gönderildi olarak kaydediliyordu.
- Raporlar ve Ödemeler ekranlarındaki toplamlar ve tarih filtreleri.

**Değişen**

- WhatsApp mesajları artık düz metin olarak gönderilmez. Meta bu mesajları çoğu zaman iletmiyordu; WhatsApp kullanıyorsanız **Ayarlar → Entegrasyonlar** altında şablon seçin.
- Randevu akışı **Ayarlar → Gelişmiş** altından seçilir.
- Otomatik onay kapalıyken müşterinin taşıdığı onaylı randevu yeniden onay bekler.
- Müşteriler artık takvim etkinliklerine konuk olarak eklenmez; Zoom'un toplantı sahibi bağlantısı e-postalarda kullanılamaz.
- Google hesabı bağlama daha güvenli: bağlantı bir kez ve kısa süre çalışır, erişim anahtarları artık lisans sunucumuzdan geçmez.

## 1.1.2 — 11 Aralık 2026

- **Düzeltilen:** Pro'daki satın alma bağlantıları eski bir mağaza adresini yönlendirmeyle açıyordu. Artık doğrudan ürün sayfasını açar.

## 1.1.1 — 10 Aralık 2026

- **Düzeltilen:** Pro silindiğinde verileri kaldırılmıyordu. Artık ücretsiz eklentinin "Eklenti silindiğinde tüm verileri sil" ayarına uyar.
- **Yeni:** Tarihi geçmiş günlere ait bekleme listesi kayıtları her gün otomatik silinir.
- **Yeni:** Bekleme listesi kayıtları WordPress'in kişisel verileri dışa aktarma ve silme araçlarına dahildir.

## 1.1.0 — 4 Aralık 2026

Ücretsiz eklentinin 1.0.5 veya daha yeni sürümünü gerektirir. Eski sürümlerde Pro bir uyarı gösterir ve devre dışı kalır.

**Yeni**

- Personel ve bölüm yönetimi ile bunları kullanan randevu akışları: personele göre, bölüme göre ya da bölüm ve personele göre. Bir sayfa randevuyu tek bir bölüme veya personele sabitleyebilir.
- Personel paneli: personelin randevularını gösteren aylık takvim ve kendi çalışma saatlerini, molalarını, izin günlerini düzenlediği **Çalışma Saatlerim** ekranı.
- Tamamen dolu günler için bekleme listesi. Bir saat boşaldığında tercihi uyan herkese e-posta gider; saati ilk alan randevuyu kazanır. Kötüye kullanıma karşı sınırlar **Ayarlar → Gelişmiş → Bekleme listesi** altından belirlenir.
- Bölüm sorumluları: herhangi bir WordPress kullanıcısına bir bölümün çalışma saatlerini düzenleme ya da randevularını görme, onaylama ve iptal etme yetkisi verilebilir.
- Personel, WooCommerce kurulu sitelerde de kendi paneline girebilir.

**Düzeltilen**

- Personel seçilmeyen randevularda randevu kaydedildiği hâlde müşteriye hata gösteriliyor ve onay e-postası gitmiyordu.
- Dili bölgeli olan sitelerde (ör. Türkçe (Türkiye)) personel takvimi boş kalıyordu.
- Pro, ücretsiz eklentiden sonra etkinleştirildiğinde bekleme listesi tablosu oluşmuyordu.

## 1.0.4 — 3 Aralık 2026

- **Yeni:** Lisanslı sitelere ertyazilim.com'dan otomatik güncelleme.
- **Yeni:** Lisans sayfası paketinizi gösterir.
- **Düzeltilen:** Lisans sayfasındaki eksik çeviriler.

## 1.0.3 — 29 Mayıs 2026

- **Düzeltilen:** Bir PHP 8.4 uyarısı, yönetim ekranlarının zaman zaman açılmaması ve raporlardaki tarih filtreleri.

## 1.0.0 — 27 Şubat 2025

İlk sürüm: çevrim içi ödeme (PayTR, iyzico, Stripe, PayPal), Google Takvim ve Zoom entegrasyonu, SMS bildirimleri (Twilio, NetGSM), bekleme listesi ve raporlar.
