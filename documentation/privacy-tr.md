---
title: "ERT Appointment Booking — Gizlilik Bildirimi"
lang: tr
---

*ERT Appointment Booking 1.1.2 ve ERT Appointment Pro 1.2.0 için geçerlidir · Son güncelleme: 19 Aralık 2026*

# Özet

- Eklenti randevu verilerini sizin WordPress veritabanınızda saklar. ERT Yazılım bu verileri almaz ve göremez.
- Ücretsiz eklenti hiçbir dış hizmete bağlanmaz, ziyaretçileri izlemez ve kendi çerezini oluşturmaz.
- Pro eklentisi yalnızca lisansını doğrulamak ve güncellemeleri denetlemek için ertyazilim.com'a bağlanır. Müşteri verisi gönderilmez.
- Açtığınız Pro entegrasyonları (iyzico, Google Takvim, Zoom, SMS, WhatsApp) ilgili hizmete gereken veriyi gönderir.

# Verilerden kim sorumlu

Eklenti, sizin web sitenizde çalışan bir yazılımdır. Randevu formunun hangi verileri toplayacağına ve bunların ne için kullanılacağına site sahibi olarak siz karar verirsiniz. Bu nedenle KVKK ve GDPR kapsamında veri sorumlusu sizsiniz. ERT Yazılım müşterilerinizin verilerini barındırmaz, almaz ve işlemez.

Randevu formunu sitenizin gizlilik politikasında ve aydınlatma metninde ziyaretçilerinize anlatın. Önerilen bir paragraf bu bildirimin sonunda yer alıyor.

# Ücretsiz eklentinin sakladıkları

Aşağıdakilerin tümü WordPress veritabanınızda saklanır:

| Veri | Ne zaman | Ne kadar süre |
|---|---|---|
| Müşterinin adı, e-posta adresi ve telefon numarası | Her randevuda | Randevuyu silene kadar |
| Randevu formuna eklediğiniz ek alanlara verilen yanıtlar | Her randevuda | Randevuyu silene kadar |
| Müşteri notu, iptal nedeni, sizin iç notlarınız | Girildiğinde | Randevuyu silene kadar |
| Müşteri giriş yapmışsa WordPress kullanıcı kimliği | Her randevuda | Randevuyu silene kadar |
| Randevunun tarihi, saati, durumu ve hangi randevunun yerine geçtiği | Her randevu veya değişiklikte | Randevuyu silene kadar |
| E-posta kaydı: alıcı adresi, e-posta türü, gönderildi/başarısız, hata mesajı | Her e-postada | 90 gün sonra otomatik silinir |

Eklenti IP adresi saklamaz, analiz aracı kullanmaz ve çerez oluşturmaz. Giriş yapan kullanıcılar için yalnızca WordPress'in kendi oturum çerezleri kullanılır.

**E-postalar.** Onay, hatırlatma ve durum e-postaları sitenizin normal e-posta sistemiyle (barındırma hizmetiniz veya bir SMTP eklentisi) gönderilir. Her e-postada müşterinin randevusunu görebileceği, iptal edebileceği veya erteleyebileceği kişisel bir bağlantı bulunabilir. Bağlantı imzalıdır ve yalnızca o randevu için çalışır; ancak e-postaya sahip olan herkes kullanabilir.

# Pro eklentisinin ekledikleri

**WordPress veritabanınızda saklananlar:**

| Veri | Ne zaman | Ne kadar süre |
|---|---|---|
| Bekleme listesi: ad, e-posta, telefon, istenen gün ve gün içi zaman dilimi, formun doldurulduğu sayfa, bildirim durumu | Her bekleme listesi kaydında | İstenen günün ertesi günü otomatik silinir |
| Ödemeler: tutar, ödeme sağlayıcısı, ödeme durumu, sağlayıcının işlem numarası | Her ödemede | Randevuyu silene kadar |
| Bölüm sorumluları: hangi kullanıcının hangi bölümü hangi yetkilerle yönettiği | Atama yapıldığında | Atamayı kaldırana kadar |
| Google Takvim: bağlanan hesabın erişim anahtarları; e-posta adresi | Hesap bağlandığında | Hesabın bağlantısı kesilene kadar |
| Bekleme listesi kayıt sınırı: ziyaretçinin IP adresinin geri çevrilemeyen (HMAC) biçimi, sayaç olarak | Her bekleme listesi kaydında | 1 saat |

Kart bilgileri iyzico'nun kendi sayfasında girilir. Sitenize hiç ulaşmaz ve eklenti tarafından saklanmaz.

**Yalnızca açarsanız diğer hizmetlere gönderilenler:**

| Hizmet | Gönderilen veri | Ne zaman |
|---|---|---|
| ERT Yazılım lisans sunucusu (ertyazilim.com) | Lisans anahtarı, site adresi, ürün adı, eklenti, WordPress ve PHP sürümleri | Lisans etkinleştirilirken, günde bir kez ve güncelleme denetiminde |
| iyzico | Tutar, açıklama ve müşterinin adı, e-postası, telefonu ve IP adresi | Müşteri ödeme sayfasına geçtiğinde, ödeme denetlenirken ve iade yapılırken |
| Google Takvim | Başlığında müşterinin adı olan etkinlik, saat ve açıklamada müşterinin e-postası, telefonu ve notu. Müşteri davetli olarak eklenmez. | Randevu onaylandığında, değiştiğinde veya iptal edildiğinde |
| Zoom | Müşterinin adını içeren toplantı başlığı, saat ve süre | Zoom toplantılı bir randevu onaylandığında |
| Twilio, NetGSM (SMS) | Müşterinin telefon numarası ve mesaj metni | SMS bildirimi gönderildiğinde |
| Meta WhatsApp Cloud API | Müşterinin veya personelin telefon numarası ve seçtiğiniz şablondaki bilgiler (ör. ad, tarih, saat) | WhatsApp bildirimi gönderildiğinde |

Bu hizmetler verileri kendi gizlilik politikalarına göre işler. Kullanıyorsanız, her sağlayıcıyla yaptığınız sözleşmenin bu işlemeyi kapsadığından ve yurt dışına aktarım için gereken koşulların sağlandığından emin olun.

# Verilerin silinmesi

- **Randevular**, yönetim panelinden silinene kadar kalır.
- **E-posta kaydındaki** 90 günden eski girdiler her gün temizlenir.
- **Eklentinin kaldırılması:** **Ayarlar → Genel → Eklenti silindiğinde tüm verileri sil** açıksa, eklentiyi WordPress'ten silmek tablolarını, ayarlarını ve zamanlanmış görevlerini kaldırır. Kapalıysa veriler kalır; böylece yeniden kurulumda randevularınız korunur.
- **Müşteri talepleri** WordPress'in kendi araçlarıyla karşılanır; eşleştirme, müşterinin randevu alırken kullandığı e-posta adresiyle yapılır:
  - **Araçlar → Kişisel verileri dışa aktar**, WordPress'in müşteriye gönderdiği dosyaya randevularını (Pro ile bekleme listesi kayıtlarını da) ekler.
  - **Araçlar → Kişisel verileri sil**, müşterinin randevularını anonimleştirir: ad, e-posta, telefon, form yanıtları ve notlar silinir; istatistikleriniz için tarih, saat ve durum kalır. Bu adrese gönderilen e-postaların kayıtları ve bekleme listesi kayıtları silinir. Bekleyen veya onaylı yaklaşan randevular korunur ve WordPress kaçının korunduğunu bildirir: bunları iptal edip silme işlemini yeniden çalıştırın.
- **Ayarlar → Gizlilik** ekranında eklentinin gizlilik politikanız için önerdiği paragraf yer alır.

# Sitenizin gizlilik politikası için metin

Kendi gizlilik politikanız için bu paragrafı uyarlayabilirsiniz:

> Bu sitede randevu aldığınızda adınızı, e-posta adresinizi, telefon numaranızı, randevu formunda verdiğiniz yanıtları ve randevunuzun tarih ve saatini saklarız. Bunları randevunuzu yönetmek ve size e-postayla onay ve hatırlatma göndermek için kullanırız. Verileriniz bu web sitesinin sunucusunda saklanır ve randevuları yürütmek için kullandığımız aşağıda listelenen hizmetler dışında üçüncü kişilerle paylaşılmaz. Dilediğiniz zaman verilerinizin bir kopyasını veya silinmesini talep edebilirsiniz.

Pro entegrasyonlarını kullanıyorsanız, açtığınız hizmetleri (ör. iyzico veya Google Takvim) bu paragrafta listeleyin.

# İletişim

Bu bildirimle ilgili sorular: destek@ertyazilim.com
