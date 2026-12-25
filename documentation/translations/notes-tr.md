# Türkçe çeviri notları

Eklentinin ve readme'nin Türkçe çevirisi translate.wordpress.org'da Türkçe (tr_TR) ekibinin kurallarıyla yönetilir. Ekip 22 Aralık 2026'da ilk çevirimizi inceledi, 56 metni düzeltti ve eklenti için çeviri editörlüğü (PTE) verdi. Bu dosya o düzeltmelerden çıkan kuralları ve çalışma yöntemini tutar.

## Çalışma yöntemi: ezmeden yükleme

1. Çeviriye başlamadan önce `python scripts/sync-translations.py --apply` çalıştırın. translate.wordpress.org'daki onaylı çeviriler yerel dosyalara alınır; site her zaman kazanır. `.mo` ve blok betiğinin `.json` dosyası yeniden üretilir.
2. Yeni ya da değişen metinleri yerel dosyada çevirin: eklenti için `languages/ert-appointment-tr_TR.po`, readme için `documentation/translations/readme-tr_TR.po`.
3. Betiği yeniden çalıştırın (`python scripts/sync-translations.py`). `dist/translations-import/` altında yalnızca sitede **henüz çevrilmemiş** metinleri içeren dosyalar oluşur.
4. translate.wordpress.org'a **yalnızca bu `-import.po` dosyalarını** yükleyin (Import Translations). Tam `.po` dosyası asla yüklenmez: ekibin düzelttiği çevirileri eski hâliyle değiştirir.
5. Onaylı bir çeviriyi değiştirmek gerekirse dosya yüklenmez; metin sitede tek tek düzenlenir ya da #ceviri kanalında sorulur.

Aynı yöntem diğer diller için de geçerlidir (`--only de_DE` gibi).

## Türkçe ekibin kuralları (bu eklentide uygulananlar)

- Başlık, düğme ve menü metinlerinde yalnızca ilk harf büyük yazılır ("Tarih seçin", "Randevu blok ayarları"). Özel adlar ve ürün adları (ERT Appointment Booking, Google Takvim) olduğu gibi kalır.
- `ERT Appointment Booking` metninin karşılığı yine `ERT Appointment Booking` yazılır. Bu metin hem eklentinin adı (Eklentiler ekranı, güncelleme bildirimleri) hem de blok düzenleyicideki bloğun adıdır; çevrilirse eklentinin adı da değişir. Kural bütün dillerde geçerlidir.
- Sözlük:

| İngilizce | Kullanılan | Kullanılmayan |
|---|---|---|
| URL | adres | URL'si |
| log in | oturum açın | giriş yapın |
| placeholder | yer belirtici | yer tutucu |
| widget | bileşen | widget |
| message | ileti | mesaj |
| format | biçim | format |
| button | düğme | buton |
| cookie | tanımlama bilgisi | çerez |
| preview | ön izleme | önizleme |
| capability | yetkinlik | yetki |
| location | konum | lokasyon |
| Dashboard | Başlangıç ekranı | Gösterge paneli |
| Customer | Müşteri | Kullanıcı |
| embed | gömün | ekleyin |
| reschedule (bildirim adı) | yeniden zamanlandı | yeniden planlandı |

- WordPress'in kendi ekran adları WordPress'in Türkçesiyle yazılır: "Araçlar → Kişisel verileri dışa aktar", "Eklentiler → Yeni eklenti ekle", "Şimdi kur", "Etkinleştir", "Ayarlar → Gizlilik".
- Belirsiz durumlarda WordPress Türkçe sözlüğüne (translate.wordpress.org/locale/tr/default/glossary/) bakın; bulunamazsa Türkçe WordPress Slack'inde #ceviri kanalında sorun.

## 22 Aralık 2026 düzeltmeleri (56 metin)

| İngilizce | Bizim çevirimiz | Ekibin düzeltmesi |
|---|---|---|
| Invalid start_datetime format. Use ISO 8601 (e.g. 2024-04-01T09:00:00) | Geçersiz start_datetime formatı. ISO 8601 kullanın (örn. 2024-04-01T09 | Geçersiz start_datetime biçimi. ISO 8601 kullanın (örn. 2024-04-01T09: |
| Invalid date format. Use YYYY-MM-DD. | Geçersiz tarih formatı. YYYY-MM-DD kullanın. | Geçersiz tarih biçimi. YYYY-MM-DD kullanın. |
| Choose a Date | Tarih Seçin | Tarih seçin |
| Choose a Time | Saat Seçin | Saat seçin |
| Book Now | Randevu Al | Randevu al |
| Book Another Appointment | Yeni Randevu Al | Yeni randevu al |
| Book Again | Tekrar Rezervasyon Yap | Yeniden rezervasyon yap |
| Reschedule | Yeniden Planla | Yeniden planla |
| Reschedule Appointment | Randevuyu Yeniden Planla | Randevuyu yeniden planla |
| Log in to see all your appointments. | Tüm randevularınızı görmek için giriş yapın. | Tüm randevularınızı görmek için oturum açın. |
| Dashboard | Gösterge Paneli | Başlangıç ekranı |
| Undo Confirm | Onayı Geri Al | Onayı geri al |
| Appointment Location | Randevu Lokasyonu | Randevu Konumu |
| Recheck | Yeniden Kontrol Et | Yeniden kontrol et |
| Bulk Delete | Toplu Sil | Toplu sil |
| Customer | Kullanıcı | Müşteri |
| Booking Button Text | Randevu Butonu Metni | Randevu düğmesi metni |
| Field ID | Alan ID | Alan kimliği |
| Placeholder | Yer Tutucu | Yer belirtici |
| Optional help text shown below the field… | Alanın altında gösterilecek yardım metni… | Alanın altında gösterilecek isteğe bağlı yardım metni… |
| Preview | Önizleme | Ön izleme |
| Untitled Field | Adsız Alan | Adsız alan |
| Break Name | Mola Adı | Mola adı |
| New Break | Yeni Mola | Yeni mola |
| Add Break | Mola Ekle | Mola ekle |
| Special Day Name | Özel Gün Adı | Özel gün adı |
| Quick Template Combos | Hızlı Şablon Kombinasyonları | Hızlı şablon kombinasyonları |
| Create Customer + Admin Email | Kullanıcı + Yönetici E-postası Oluştur | Müşteri + yönetici e-postası oluştur |
| Template Group | Şablon Grubu | Şablon grubu |
| Template Channel | Şablon Kanalı | Şablon kanalı |
| Template Recipient | Şablon Alıcısı | Şablon alıcısı |
| New Booking (Pending) | Yeni Rezervasyon (Beklemede) | Yeni rezervasyon (bekleyen) |
| Booking Rescheduled | Rezervasyon Yeniden Planlandı | Rezervasyon yeniden zamanlandı |
| Appointment Completed | Randevu Tamamlandı | Randevu tamamlandı |
| No-Show Marked | Gelmedi Olarak İşaretlendi | Gelmedi olarak işaretlendi |
| 24h Reminder | 24 Saat Hatırlatma | 24 saat hatırlatma |
| 1h Reminder | 1 Saat Hatırlatma | 1 saat hatırlatma |
| Available Placeholders | Kullanılabilir Yer Tutucular | Kullanılabilir yer belirticiler |
| Use the placeholders above to personalise the message. | Mesajı kişiselleştirmek için yukarıdaki yer tutucuları kullanın. | İletiyi kişiselleştirmek için yukarıdaki yer belirticileri kullanın. |
| Frontend Style | Ön Yüz Stili | Ön yüz stili |
| Date and time selector – renders the booking calendar widget | Tarih ve saat seçici – rezervasyon takvim widgetını gösterir | Tarih ve saat seçici – rezervasyon takvim bileşenini gösterir |
| Please %s to view and manage your appointments. | Randevularınızı görmek ve yönetmek için %s. | Randevularınızı görüntülemek ve yönetmek için lütfen %s. |
| log in | giriş yapın | oturum açın |
| The selected time slot is no longer available. Please choose another. | Seçilen zaman dilimi artık müsait değil. Lütfen başka bir seçin. | Seçilen zaman dilimi artık müsait değil. Lütfen başka bir zaman dilimi |
| You should be at %1$s at least %2$d minutes before your appointment. | Randevunuzdan en az %2$d dakika önce %1$s'de olmanız gerekmektedir. | Randevunuzdan en az %2$d dakika önce %1$s konumunda olmanız gerekmekte |
| Website URL | Web sitesi URL'si | Web sitesi adresi |
| Customer manage appointment URL | Müşterinin randevu yönetim URL'si | Müşterinin randevu yönetim adresi |
| Admin appointment detail URL | Yönetici randevu detay URL'si | Yönetici randevu detay adresi |
| Embed the ERT booking form and optionally choose a saved form. | ERT randevu formunu ekleyin ve isteğe bağlı olarak kayıtlı bir form se | ERT randevu formunu gömün ve isteğe bağlı olarak kayıtlı bir form seçi |
| Booking Block Settings | Randevu Blok Ayarları | Randevu blok ayarları |
| Appointment location | Randevu lokasyonu | Randevu konumu |
| ERT Appointment Booking stores the data entered in the booking form in | ERT Appointment Booking, randevu formuna girilen verileri bu sitenin v | ERT Appointment Booking, randevu formuna girilen verileri bu sitenin v |
| Administrator capability: %s | Yönetici yetkisi: %s | Yönetici yetkinliği: %s |
| Body Font Size | Gövde Yazı Boyutu | Gövde Yazı Tipi Boyutu |
| Title Font Size | Başlık Yazı Boyutu | Başlık Yazı Tipi Boyutu |
| Button Radius | Buton Köşe Yarıçapı | Düğme Köşe Yarıçapı |
