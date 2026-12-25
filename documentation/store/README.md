# Store product page

The plugin's page in the store (`/magaza/wordpress-icin-randevu-rezervasyon-sistemi/`) is updated from the files here. Its ID is in `../pages.json` under `products`.

| File | Field in the store |
|---|---|
| `store-tr.json` | Product name, short description, the fields under the description (documentation address, WordPress and PHP versions), installation steps, FAQ |
| `store-tr.html` | Description |
| `store-tr-changelog.md` | Version history. The version of the product and its "last updated" date are taken from the first heading |

## Changing the page

1. Edit the files. For a new release, add a section at the top of `store-tr-changelog.md`: a `## 1.2.3 - 2026-12-25` line and one `- ` line for each change. The store shows `###` headings and `**bold**` as they are written, so they are not used.
2. Run `python scripts/publish-docs.py --only store-tr --diff` to see what differs from the store, then the same command with `--apply`. The environment variables are those of the documentation pages (`../web/README.md`). Without `--only` the script goes through the documentation pages as well.

The script changes only what `store-tr.json` lists. The price, the images, the download button and the other settings of the product are edited in the store. Before it changes anything it saves the previous values under `dist/site-backups/`; the store keeps no history of these fields.

## Gallery

The images are in `../web/images/` and are uploaded to the store by hand, in this order, with these alternative texts:

| File | Alternative text |
|---|---|
| `ert-appointment-booking-calendar-v110.png` (ana görsel) | Müşterinin gün ve saat seçtiği randevu takvimi |
| `ert-appointment-booking-form-v110.png` | Randevu formu |
| `ert-appointment-dashboard-v110.png` | Bugünkü ve yaklaşan randevuları gösteren yönetim panosu |
| `ert-appointment-working-hours-v110.png` | Çalışma saatleri, molalar ve özel günler |
| `ert-appointment-form-builder-v110.png` | Randevu formu oluşturucu |
| `ert-appointment-notifications-v110.png` | E-posta bildirim şablonları |
