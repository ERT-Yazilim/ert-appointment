# Appointment Booking by ERT

Self-hosted appointment booking for WordPress: working hours, time slots, custom booking forms and email notifications.

This is the free plugin published on WordPress.org (slug `ert-appointment`). The user-facing description, FAQ and changelog are in [`readme.txt`](readme.txt). This file is for developers.

User guides and the privacy notice (English and Turkish) are in [`documentation/`](documentation/) and published at [ertyazilim.com/en/plugins/ert-appointment/user-guide/](https://www.ertyazilim.com/en/plugins/ert-appointment/user-guide/) and [ertyazilim.com/eklentiler/ert-appointment/kilavuz/](https://www.ertyazilim.com/eklentiler/ert-appointment/kilavuz/). The Markdown files are the source; `python scripts/build-user-guides.py` regenerates the DOCX files and the website copies in `documentation/web/` (paste one into the page's block editor). Website pages follow `/eklentiler/ert-appointment/{kilavuz,degisiklikler,gizlilik,kosullar,destek}/` and `/en/plugins/ert-appointment/{user-guide,changelog,privacy,terms,support}/`. Requires pandoc. The folder is not part of the plugin ZIP.

## Requirements

| | Minimum |
|---|---|
| WordPress | 6.2 |
| PHP | 8.1 |
| MySQL / MariaDB | 5.7 / 10.3 |
| Node.js (build only) | 18 |

## Scope of the free plugin

The free plugin provides one booking flow: a single shared calendar (`general` booking mode). The customer picks a date and time slot, then fills in the form.

Staff, departments, the other three booking flows (`provider_only`, `department_no_provider`, `department_with_provider`), payments, integrations, reports and the staff panel are provided by the separate **ERT Appointment Pro** add-on. Pro plugs into the extension points listed below; the free plugin contains no locked or trial code.

## Repository layout

```
ert-appointment.php        Bootstrap, constants, requirement checks
uninstall.php              Optional data removal (Settings → General)
src/                       PHP (PSR-4, namespace ERTAppointment\)
  Core/                    Plugin wiring, installer, assets, REST registrar, shortcodes, block
  Api/Controllers/         REST controllers
  Domain/                  Appointments, schedule/slots, notifications, forms
  Settings/                SettingsManager (global/department/provider scopes), ResolvedConfig
  Infrastructure/          Repositories, cache, database helpers
assets/js/admin/           Vue 3 admin SPA (source)
assets/js/frontend/        Vue 3 booking widget (source)
assets/js/blocks/          Block editor script (no build step)
assets/dist/               Vite build output (git-ignored, shipped in the ZIP)
languages/                 POT, PO/MO for 6 locales, block JSON translations
tests/                     PHPUnit
```

## Development

```bash
composer install
npm install
npm run build        # or: npm run build:watch
vendor/bin/phpunit --testsuite Unit
```

`build.sh` creates the distributable ZIP in `dist/`. It installs production Composer dependencies, compiles translations, and copies the result to the local WordPress plugin folder. That script is git-ignored and not part of the plugin.

Known test debt: the Unit suite currently reports 22 errors and 1 failure (mock type mismatches in `SettingsManagerTest`, slot density in `SlotGeneratorTest`). `phpunit.xml` also references a `tests/Integration` directory that does not exist yet.

## Shortcodes and block

| Shortcode | Attributes |
|---|---|
| `[erta_booking]` | `form` (form ID). With Pro: `booking_mode`, `department`, `provider`, `lock_department`, `lock_provider`, `general_booking` |
| `[erta_my_appointments]` | Logged-in customer's appointment history; with `?erta_appointment=&erta_token=` (the email's manage link) one appointment, no login needed |

The block `ert-appointment/booking` offers the same options in the block inspector.

## REST API (`/wp-json/erta/v1`)

| Route | Methods | Access |
|---|---|---|
| `/availability/slots`, `/availability/calendar` | GET | public |
| `/providers`, `/providers/{id}`, `/providers/{id}/slots`, `/providers/{id}/calendar` | GET | public |
| `/forms/{scope}/{scope_id?}` | GET | public |
| `/appointments` | POST | public (creates a booking) |
| `/appointments/{id}` | GET / DELETE | owner, assigned staff, admin, or `?token=` manage token / admin |
| `/appointments/{id}/confirm`, `/unconfirm` | POST | admin or assigned staff |
| `/appointments/{id}/cancel`, `/reschedule` | POST | customer (logged in or `token` in the body), assigned staff or admin; customers are limited by the cancellation settings |
| `/my-appointments` | GET | logged-in user |
| `/provider/appointments` | GET | staff (`erta_view_appointments`), own provider only |
| `/admin/appointments`, `/admin/appointments/bulk` | GET / POST | `erta_manage_all` |
| `/admin/settings`, `/admin/settings/repair` | GET, POST | `erta_manage_all` |
| `/admin/forms`, `/admin/forms/{id}` | GET, POST, PUT, DELETE | `erta_manage_all` |
| `/admin/notification-templates[...]` | GET, POST, PUT | `erta_manage_all` |

Authenticated requests need a `wp_rest` nonce in `X-WP-Nonce`.

## Extension points

**Actions:** `erta_loaded`, `erta_activated`, `erta_deactivated`, `erta_rest_api_init` (register add-on routes), `erta_admin_menu_registered`, `erta_appointment_confirmed`, `erta_appointment_unconfirmed`, `erta_appointment_cancelled`, `erta_appointment_rescheduled`, `erta_appointment_completed`, `erta_notification_dispatched`.

**Filters:**

| Filter | Default | Purpose |
|---|---|---|
| `erta_booking_modes` | `['general']` | Booking flows the site may use |
| `erta_admin_features` | `providers`/`departments` false | Enables staff/department UI in the admin |
| `erta_settings_allowed_keys` | core keys | Setting keys the settings API accepts |
| `erta_notification_channel_keys` | `['email']` | Notification channels with editable templates |
| `erta_slot_capacity` | `1` | Bookings allowed per slot |
| `erta_available_slots` | | Final slot list for a provider/date |
| `erta_template_placeholders`, `erta_available_placeholder_hints` | | Notification placeholders |
| `erta_email_headers`, `erta_email_html_template` | | Outgoing email |
| `erta_after_booking_saved`, `erta_before_cancel_notifications` | | Booking lifecycle |
| `erta_is_pro_active` | `false` | Set by the Pro add-on |

**Admin UI registry.** Add-ons add screens without shipping code inside this plugin by pushing to `window.ertaAdminExtensions` and dispatching `erta:extensions-changed`:

```js
window.ertaAdminExtensions = window.ertaAdminExtensions || {};
(window.ertaAdminExtensions.pages = window.ertaAdminExtensions.pages || []).push({
  page: 'erta-reports', label: 'Reports', icon: '📈', order: 80,
  mount(el, ctx) { /* render into el */ return () => { /* cleanup */ }; },
});
document.dispatchEvent(new CustomEvent('erta:extensions-changed'));
```

Collections: `pages` (sidebar pages), `settingsTabs` (`{ key, label, mount }`), `staffPages` (staff panel screens). See `assets/js/admin/composables/useExtensions.js`.

## Translations

Text domain `ert-appointment`. To regenerate the POT, extract strings from the PHP files and from `assets/js/blocks/booking-block.js`; admin SPA strings come from `Assets::adminConfig()` and are already in PHP. After editing a PO file, compile the MO file and regenerate the block JSON (`ert-appointment-{locale}-{md5}.json`).

## License

GPLv2 or later.
