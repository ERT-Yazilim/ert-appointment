# ERT Appointment Booking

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

The free plugin provides one complete booking flow on a single shared calendar: the customer picks a date and a time, then fills in the form. Everything in this repository works on its own; there is no locked, disabled or trial code in it.

Staff, departments, payments, integrations, the waitlist, reports and the staff panel live in the separate **ERT Appointment Pro** add-on, in its own repository. Pro uses the general extension points listed below. Before adding a hook, check that it makes sense for the free plugin by itself and does not switch on code that is already here.

## Repository layout

```
ert-appointment.php        Bootstrap, constants, requirement checks
uninstall.php              Optional data removal (Settings → General)
src/                       PHP (PSR-4, namespace ERTAppointment\)
  Core/                    Plugin wiring, installer, assets, REST registrar, shortcodes, block
  Api/Controllers/         REST controllers
  Domain/                  Appointments, schedule/slots, notifications, forms
  Settings/                SettingsManager, ResolvedConfig (typed access to the booking settings)
  Infrastructure/          Repositories, cache, database helpers
assets/js/admin/           Vue 3 admin SPA (source)
assets/js/frontend/        Vue 3 booking widget (source)
assets/js/blocks/          Block editor script (no build step)
assets/dist/               Vite build output (shipped in the ZIP)
languages/                 POT; the PO files are the source for translate.wordpress.org
tests/                     PHPUnit
```

## Development

```bash
composer install
npm install
npm run build        # or: npm run build:watch
vendor/bin/phpunit --testsuite Unit
```

`build.sh` creates the distributable ZIP in `dist/`: it installs the production Composer dependencies, builds the scripts, leaves out development and translation files and copies the result to the local WordPress plugin folder. The script is git-ignored and not part of the plugin.

Coding standard: `vendor/bin/phpcs` with `phpcs.xml.dist` (WordPress Coding Standards). Run Plugin Check on the built ZIP before every release.

## Shortcodes and block

| Shortcode | Attributes |
|---|---|
| `[erta_booking]` | `form` (form ID, optional) |
| `[erta_my_appointments]` | The appointments a customer booked while logged in; with `?erta_appointment=&erta_token=` (the manage link in the emails) one appointment, no login needed |

The block `ert-appointment/booking` shows the same booking widget and lets you choose the form.

## REST API (`/wp-json/erta/v1`)

| Route | Methods | Access |
|---|---|---|
| `/availability/slots`, `/availability/calendar` | GET | public |
| `/forms/default`, `/forms/{id}` | GET | public |
| `/appointments` | POST | public (creates a booking) |
| `/appointments/{id}` | GET / DELETE | owner, administrator or `?token=` manage token / administrator |
| `/appointments/{id}/confirm`, `/unconfirm`, `/complete`, `/no-show` | POST | `erta_manage_all` |
| `/appointments/{id}/cancel`, `/reschedule` | POST | the customer (logged in or `token` in the body) or an administrator; customers are limited by the cancellation settings |
| `/my-appointments` | GET | logged-in user |
| `/admin/appointments`, `/admin/appointments/bulk` | GET / POST | `erta_manage_all` |
| `/admin/working-hours`, `/admin/breaks`, `/admin/special-days` | GET, POST | `erta_manage_all` |
| `/admin/settings`, `/admin/settings/repair` | GET, POST | `erta_manage_all` |
| `/admin/forms`, `/admin/forms/{id}` | GET, POST, PUT, DELETE | `erta_manage_all` |
| `/admin/notification-templates[...]` | GET, POST, PUT | `erta_manage_all` |

Authenticated requests need a `wp_rest` nonce in `X-WP-Nonce`.

## Extension points

**Actions:** `erta_loaded`, `erta_activated`, `erta_deactivated`, `erta_rest_api_init` (register add-on routes), `erta_admin_menu_registered`, `erta_frontend_enqueued`, `erta_appointment_confirmed`, `erta_appointment_unconfirmed`, `erta_appointment_cancelled`, `erta_appointment_rescheduled`, `erta_appointment_completed`, `erta_appointment_no_show`, `erta_notification_dispatched`, `erta_admin_form_saved`, `erta_admin_form_deleted`.

**Filters:**

| Filter | Purpose |
|---|---|
| `erta_booked_blocks`, `erta_available_slots`, `erta_slot_available` | Busy times, the offered times, and the final check before an appointment is saved |
| `erta_booking_request_error`, `erta_booking_config` | Reject a booking request, or adjust the rules it is checked against |
| `erta_appointment_insert_data`, `erta_after_booking_saved`, `erta_hold_booking_confirmation` | Booking lifecycle |
| `erta_appointment_config`, `erta_appointment_response`, `erta_before_cancel_notifications`, `erta_user_can_manage_appointment` | Existing appointments |
| `erta_admin_appointment_filters`, `erta_admin_appointment_query` | Appointment list |
| `erta_admin_form_data`, `erta_admin_form_row`, `erta_form_response` | Forms |
| `erta_settings_allowed_keys` | Setting keys the settings API accepts |
| `erta_booking_widget_attributes`, `erta_booking_script_src`, `erta_frontend_config` | Booking widget |
| `erta_booking_page_id`, `erta_manage_page_id` | Pages that the links in the emails point to |
| `erta_notification_channel_keys`, `erta_notification_event_keys`, `erta_notification_recipient_keys`, `erta_notification_labels`, `erta_notification_recipient` | Notifications |
| `erta_template_placeholders`, `erta_available_placeholder_hints`, `erta_email_headers`, `erta_email_html_template` | Email content |
| `erta_show_upgrade_link` | Whether the plugins list shows the "Pro" link |

`erta_user_can_manage_appointment` ( `$allowed`, `$appointment`, `$userId`, `$action` ) is asked once per action: `view`, `confirm`, `unconfirm`, `complete`, `no_show`, `cancel`, `reschedule`. Answer for the action you are asked about; granting one does not grant another.

**Admin UI registry.** Add-ons add screens without shipping code inside this plugin by pushing to `window.ertaAdminExtensions` and dispatching `erta:extensions-changed`:

```js
window.ertaAdminExtensions = window.ertaAdminExtensions || {};
(window.ertaAdminExtensions.pages = window.ertaAdminExtensions.pages || []).push({
  page: 'erta-reports', label: 'Reports', icon: '📈', order: 80,
  mount(el, ctx) { /* render into el */ return () => { /* cleanup */ }; },
});
document.dispatchEvent(new CustomEvent('erta:extensions-changed'));
```

Collections: `pages` (sidebar pages), `settingsTabs` (`{ key, label, mount }`), `appointmentColumns`, `appointmentFilters` and `formSettings`. See `assets/js/admin/composables/useExtensions.js`.

## Translations

Text domain `ert-appointment`. Regenerate the template with WP-CLI:

```bash
wp i18n make-pot . languages/ert-appointment.pot --exclude=assets/dist,node_modules,vendor,tests,dist,scripts
```

The admin panel and booking widget get their texts from PHP (`src/Core/Assets.php`), so all strings are in the PHP files and in `assets/js/blocks/booking-block.js`. Translations are delivered by translate.wordpress.org and are not part of the ZIP.

## License

GPLv2 or later.
