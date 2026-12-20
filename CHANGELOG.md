# Changelog — ERT Appointment Booking

All notable changes to this plugin are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).
Versioning follows [Semantic Versioning](https://semver.org/).

---

## [1.1.3] — 2026-12-20

### Fixed

- With plain permalinks `rest_url()` returns `index.php?rest_route=/erta/v1/`, and requests with parameters got a second `?`. The booking calendar, the time slots, the customer's manage link and the appointment lists in the admin returned 404. All REST URLs are now built by `assets/js/shared/restUrl.js`.

### Added

- `npm test` checks the REST URLs for both permalink structures.

## [1.1.2] — 2026-12-20

First release on WordPress.org.

### Security

- The email template preview on the Notifications screen is rendered in a sandboxed `<iframe srcdoc>` instead of `v-html`. Template HTML is only passed through `wp_kses_post` on save, so the unsaved draft could previously run scripts in the admin page.

### Fixed

- `Installer::hasNotificationTemplates()` checks that the table exists before counting rows. With a missing table (for example Plugin Check's runtime environment) it returns `false` so the repair runs, instead of logging a database error.

## [1.1.1] — Not published (WordPress.org review)

### Security

- `GET /appointments/{id}` no longer matches the logged-in account's email address with the customer email. Access is limited to administrators, the account that booked the appointment (`customer_user_id`), the holder of the signed manage link, and users an add-on grants the `view` action.
- `/confirm`, `/unconfirm`, `/complete` and `/no-show` each have their own permission callback and ask `erta_user_can_manage_appointment` about their own action (`confirm`, `unconfirm`, `complete`, `no_show`). Granting `confirm` no longer allows the other three.
- `/cancel` and `/reschedule` no longer accept every logged-in user at the REST layer: the request must come from an administrator, a user granted the `cancel` or `reschedule` action, the booking account, or the holder of the manage link. `AppointmentService` still checks the same rules as a second layer.

### Changed

- `erta_user_can_manage_appointment` actions: `view`, `confirm`, `unconfirm`, `complete`, `no_show`, `cancel`, `reschedule`. Add-ons that granted `confirm` for the status buttons must now also grant `unconfirm`, `complete` and `no_show`.

### Fixed

- The Appointments and Dashboard admin screens formatted dates in the browser's language. They now use the WordPress user's language (`determine_locale()`), like the other admin screens.

## [1.1.0] — Not published (WordPress.org submission)

The plugin was renamed from "Appointment Booking by ERT" to **ERT Appointment Booking** and reduced to one complete booking flow on a single calendar.

### Removed

- All code for staff, departments, payments and the other booking flows, including code that was switched off or only reachable through a filter: booking mode, admin feature and slot capacity filters, department/staff settings scopes, the provider and department columns, the `providers`, `provider/appointments` and scoped form routes, the search widget, and the currency setting. ERT Appointment Pro contains its own implementation.
- The "Buy PRO" menu item, "PRO" badges and preview pages. One "Pro" link in the plugins list remains.
- Bundled translations (`.po`, `.mo`, `.json`) from the ZIP; translate.wordpress.org delivers them.

### Added

- Appointments can be marked as completed or as a no-show (`/appointments/{id}/complete`, `/no-show`; actions `erta_appointment_completed`, `erta_appointment_no_show`). The notification templates for these events existed before but were never sent.
- Frontend Style: border width and color of the time slots.
- General hooks: `erta_booked_blocks`, `erta_slot_available`, `erta_booking_request_error`, `erta_booking_config`, `erta_appointment_config`, `erta_appointment_insert_data`, `erta_appointment_response`, `erta_hold_booking_confirmation`, `erta_admin_appointment_filters`, `erta_admin_appointment_query`, `erta_admin_form_data`, `erta_admin_form_row`, `erta_admin_form_saved`, `erta_admin_form_deleted`, `erta_form_response`, `erta_booking_widget_attributes`, `erta_booking_script_src`, `erta_frontend_config`.

### Changed

- New, smaller database layout (DB version 1.1.0): one row per setting, per weekday and per special day. Earlier versions were never published, so there is no migration from them.
- When automatic confirmation is off, a confirmed appointment that the customer moves waits for approval again.
- `[erta_my_appointments]` lists the appointments booked while logged in, matched on the user account instead of the email address.
- The booking form and style texts in the admin panel are translatable.

### Fixed

- Rescheduling a pending appointment confirmed it automatically, and the reschedule input was neither validated nor sanitized.
- Saving a form could fail, and saving settings could overwrite other settings.
- Opening hours with a closing time before the opening time were accepted; they are now rejected with a 422 response.
- Today could not be chosen in the booking calendar even when times were free.
- Weekday names were always English; dates were shown as `YYYY-MM-DD`.
- On/off switches in the admin panel were drawn twice, and the "No Show" status had no badge style.
- Transients stayed in the database after uninstalling.

---

## [1.0.5] — Not published

### Added

- Settings → General: "Delete all data when the plugin is deleted". `uninstall.php` now reads this setting; previously it checked an option that was never written, so data could not be removed.
- Admin extension registry (`window.ertaAdminExtensions`: `pages`, `settingsTabs`, `staffPages`) and PHP filters `erta_booking_modes`, `erta_admin_features`, `erta_settings_allowed_keys`, `erta_notification_channel_keys`, `erta_slot_capacity`, so add-ons extend the plugin without code inside it.
- Block editor translations (`wp_set_script_translations` and bundled JSON files).
- Privacy tools (`Core\PrivacyTools`): appointments are part of Tools → Export / Erase Personal Data, matched on the customer email. Erasing anonymises name, email, phone, form answers and notes, keeps date, time and status, and deletes the email log entries for that address; upcoming pending or confirmed appointments are retained and reported. Suggested privacy policy text under Settings → Privacy.
- Static previews of Pro screens (blurred skeletons, no Pro code).
- Secure manage link: `{{manage_url}}` now contains a signed token (HMAC of appointment ID and customer email with the site's auth salt, no DB column) and opens the page containing `[erta_my_appointments]`. Customers can view, cancel and reschedule that appointment without logging in. After a reschedule the page switches to the new appointment's link.
- Reschedule dialog on the customer page shows the free slots of the appointment's calendar (staff, department or general) instead of a free date/time field.
- Settings → General → "Customer cancellation & rescheduling": allow online cancellation, allow online rescheduling, change deadline in hours (`cancellation_allowed`, `rescheduling_allowed`, `cancellation_policy_hours`; per department/staff overrides supported). Enforced in `AppointmentService` for customers only; admins and assigned staff are not limited. REST responses include `customer_can_cancel`, `customer_can_reschedule` and `reschedule_calendar`.
- Settings → General → "Email sender": sender name, sender email and admin notification email (site-wide).
- Fully booked days: open days on which every time is taken are shown as "Fully booked" in the booking calendar (still clickable, with a note) instead of looking like closed days. Calendar responses include `full_days`.
- Filter `erta_user_can_manage_appointment` ($allowed, $appointment, $userId, $action: view, confirm, cancel, reschedule; 1.1.1 adds unconfirm, complete, no_show): lets an add-on give users other than administrators and the assigned staff member staff-level rights on an appointment (used by Pro department managers).
- Staff panel option `window.ertaAdminExtensions.staffPanel = { hideCorePages: true }` hides the built-in Dashboard and Upcoming screens, for users who only use add-on screens.
- Extension points for add-ons: the `erta_frontend_enqueued` action after the booking script is enqueued, and the bubbling `erta:day-full` DOM event (`date`, `container`, `bookingMode`, `providerId`, `departmentId`) when a fully booked day is chosen.

### Changed

- WordPress.org guideline compliance: all Pro-only code (staff and department management, payments, reports, integrations, staff panel menu, licence page) moved to the Pro add-on. The free plugin offers the `general` booking flow.
- Frontend Style settings are available in the free plugin.
- The Vite manifest is no longer emitted (it was a hidden `.vite/` directory and was not used).
- The admin submenu-hiding CSS uses `wp_add_inline_style` instead of printing `<style>`.
- `package.json` and `vite.config.js` ship in the ZIP so the compiled assets can be rebuilt.
- Translations regenerated; all six bundled locales are complete.
- `EmailChannel` reads the sender from the settings (`email_from_name`, `email_from_address`); previously it read options that nothing wrote, so the sender could not be changed. Header-breaking characters are stripped.
- Admin notifications go to the `admin_email` setting (fallback: legacy `erta_admin_email` option, then the site admin email).
- Cancelling or rescheduling via REST is allowed for logged-in users or holders of a valid manage token; the service decides by role.
- The appointment list's `department_id` filter also includes appointments with the department's staff (not only those booked in the department).
- Admin content area no longer widens the page when a table is wider than the screen; the table scrolls instead.

### Fixed

- `/provider/appointments` ignored filters and pagination; it now supports the same filters as the admin list.
- `GET /appointments/{id}` let any staff user read any appointment; staff are now limited to their provider's appointments.
- Appointments without staff (general mode) could not be rescheduled; they are now checked against the general calendar.
- The customer reschedule form sent the new time converted to UTC, shifting the appointment by the site's UTC offset.
- Dates and times in emails (`{{appointment_date}}`, `{{appointment_time}}`) were shifted by the site's UTC offset on sites whose time zone is set as a UTC offset (for example UTC+3).
- Cancelling a general-mode appointment did not clear the general slot cache.
- Settings sanitizer: email settings are validated with `sanitize_email()`.
- Assigned staff with `erta_manage_own_appointments` can confirm and unconfirm their own appointments.
- Status filter labels "Rescheduled" and "No Show" were not translated.
- General-mode bookings without staff were rejected (`resolved_provider_id is required`); the controller now uses the global config for them.
- `/availability/slots` returned `datetime` as an object, so bookings were parsed as "now". It now returns the same `toArray()` shape as the other slot endpoints.
- General-mode bookings were not checked against existing ones (double booking) and the `slots_general_*` cache was not cleared after a booking.
- `ResolvedConfig` preferred installer-seeded keys (`slot_duration`, `minimum_notice`, `maximum_advance`) over the keys the settings screen saves, so those settings had no effect on fresh installs. `max_advance_days` was never enforced; it now limits the calendar.
- The booking widget requested `/departments` (404) when no add-on provides departments.
- Booking widget: Back button on the first step, overflowing step numbers in the progress bar, button fonts, today's date looking selected.
- Admin: leftover Turkish strings, special days always shown as open, template Active toggle showing the wrong state, SMS/WhatsApp templates listed without a channel to send them, unstyled Frontend Style preview, truncated time inputs.

---

## [1.0.4] — 2026-05-29

### Added

- New shared setting: **Date Input Format** in Settings → General.
- Date input format modes: `auto` (follow site language), `dmy`, `mdy`, `ymd`.
- Locale-aware `dateInputLang` config is now exposed to both admin (`ertaAdminData`) and frontend (`ertaData`) bundles.

### Changed

- Script enqueue pipeline for admin and frontend bundles was aligned with current WordPress script API expectations.
- ES module bundle loading now uses a unified helper path for both `erta-admin` and `erta-frontend` handles.
- All date inputs now consume shared locale configuration instead of hard-coded language values.
- Reports and payments date range filters now use the same locale-driven date input behavior.
- Settings → Integrations cards now expand to the available admin content width and flow into responsive multi-column layouts on larger screens.

### Fixed

- WordPress 7.0+ warning for unsupported `wp_register_script()` args key (`type`) was removed.
- Admin SPA bootstrap reliability improved by enforcing `type="module"` for plugin handles via script data + tag-level safety fallback.
- `Cannot use import statement outside a module` runtime error on plugin admin pages was fixed.
- License page feedback messages (e.g. activation failures) now render as styled alert boxes instead of plain text lines.
- Added backward-compatible `.erta-notice`/`.erta-notice--*` style aliases so legacy notice markup renders with the same visual treatment as `.erta-alert` blocks.
- License page plan display now prefers `plan_label` from Pro status payload and falls back to the raw `plan` slug when needed.
- Plugin Checker admin-script compliance errors were resolved by removing manual `admin_footer` script output and keeping admin bundle loading in `wp_enqueue_script()` flow.
- Reports screen now surfaces API errors instead of silently showing empty data states.
- Reports header PRO badge visibility was corrected for Pro-active environments.
- Payments header date filters no longer collapse into a narrow stacked layout on wide screens.
- Pro licence page navigation/rendering inside the admin SPA was restored.

### Migration Notes

- New setting key: `date_input_format_mode`.
- Existing installs default to `auto`; no manual migration step is required.

---

## [1.0.3] — 2026-05-17

### Added

- Licence management page — Pro licence key can now be activated directly from the ERT Appointments dashboard without navigating to a separate admin page.
- Search widget above the booking form — customers can filter by date, provider or department before selecting a time slot. Enabled via Settings → Booking → Enable Search Widget.
- Booking mode setting in Settings page with four selectable modes:
  - **Provider Only** (default) — provider selection → date/time
  - **General** — date/time selection directly, no provider step
  - **Department without provider** (Pro) — department → system assigns provider internally
  - **Department with provider** (Pro) — department → provider → date/time
- Provider assignment mode setting for department-based flows: Auto-assign or None (department booking only, no individual provider stored).
- `[erta_my_appointments]` shortcode enhancements — appointment history now includes cancel and reschedule action links.
- Multilingual coverage expanded: 6 languages (TR, DE, FR, ES, AR, RU) updated with full translations for all new features and existing gaps filled.

### Changed

- Department and provider CRUD management moved to Pro add-on. Lite retains read-only department/provider display for backwards compatibility with existing data.
- Licence page rendered inside the main ERT Appointments SPA dashboard (`erta-license` slug registered as a hidden WordPress submenu to prevent 403 on page refresh).
- `admin.js` now injected via `admin_footer` with `type="module"` directly — avoids WordPress script API timing issues with ES module output.
- Textdomain loading moved to `init` hook to comply with WordPress 6.7+ requirements and eliminate `_load_textdomain_just_in_time` notice.

### Fixed

- 403 error on page refresh for SPA sub-routes (`erta-license`, `erta-payments`) — resolved by registering them as hidden submenus via `add_submenu_page`.
- `admin.js` loaded without `type="module"` attribute, causing Vue SPA to fail silently — resolved with direct `admin_footer` echo.
- Pro i18n strings not appearing in the Licence page — `ertaProLicenseI18n` was attached to an unenqueued handle; switched to `admin_head` direct echo injection.
- Key name mismatch between PHP `$i18n_data` array and Vue `t()` calls (`haveLicenseKey` vs `haveKey`, `keySentByEmail` vs `keyByEmail`) — keys aligned to Vue.

### Pro (tracked here for reference)

- `$license` undefined in `registerHooks()` — parameter now passed explicitly: `registerHooks(LicenseClient $license)`.
- `LicensePage` PHP page removed; licence UI fully moved into Vue SPA.
- Pro sidebar nav item (`erta-license`) injected via `wp_add_inline_script` before `admin.js` — guaranteed load order.

---

## [1.0.1] — 2026-03-08

### Added

- QA tooling: `scripts/run-live-test-and-report.ps1` — one-command manual test + markdown report generation.
- QA tooling: `scripts/fill-live-test-report.ps1` — produce a completed live test report from JSON output.
- Documentation: one-page live test report template (`docs/live-booking-mode-test-report.md`).
- Documentation: Pro WhatsApp/SMS smoke checklist (`docs/pro-whatsapp-smoke-checklist.md`).
- Documentation: WordPress.org SVN publish guide (`docs/wporg-svn-publish.md`).
- Pro: Real WhatsApp provider support via Meta Cloud API.
- Pro: Default notification templates for WhatsApp (pending/confirmed/cancelled/rescheduled/reminder_24h).
- Form-level booking button text override.

### Changed

- Booking flow converted to mode-based architecture: `general`, `department_no_provider`, `department_with_provider`, `provider_only`.
- Frontend step orchestration updated — step visibility (department/provider) calculated dynamically from selected mode.
- Personless modes (`general`, `department_no_provider`) now aggregate calendar/slot data across the full provider set.
- Booking submit flow uses slot-resolved `provider_id` in personless modes.
- Gutenberg booking block inspector simplified: mode override field added; lock/general options removed.
- Block edit experience improved — re-select/edit behavior stabilised.
- WordPress 6.2+ compatible `%i` identifier placeholder standardised in DB queries.
- Plugin Checker: audit compliance strengthened without behavioural changes.
- Settings → Integrations: SMS (Twilio/NetGSM) and WhatsApp cards now visible under Pro lock in Lite.
- Notification template editor: WhatsApp channel option enabled when Pro is active.
- POT/PO language sources synchronised with new SMS/WhatsApp integration strings.

### Fixed

- Silent default-provider assignment in general/date-first booking flows.
- Infinite loading/flicker risk in multi-host mount scenarios on the same page.
- Potential key collisions in merged slot lists.
- Remaining Plugin Checker DB warnings (direct query, no caching, prepared-query false positives) — behaviour preserved, targeted PHPCS suppressions applied.
- Notification seed responsibility corrected: SMS/WhatsApp default templates removed from Lite, moved to Pro.
- Lite admin restrictions clarified: SMS/WhatsApp channel options visible but disabled in the notifications channel selector.

---

## [1.0.0] — 2026-02-27

### Added

**Core booking engine**
- Multi-provider support with individual working hours, breaks and buffer times.
- Smart slot generator: respects working hours, break windows, pre/post appointment buffers, minimum booking notice and maximum advance booking days.
- Scope-aware settings system — global → provider inheritance with per-level overrides.
- Special days support — mark dates as closed or give them custom hours.

**Custom forms**
- Drag-and-drop form builder with six field types: text, email, phone, select, checkbox, date.
- Forms assignable per scope (global, provider).
- Form responses stored with each appointment record.

**Email notifications**
- Fully customisable templates for: booking confirmation, cancellation, rescheduling, 24-hour reminder, 1-hour reminder, admin new-booking alert.
- `{{placeholder}}` token system with 15+ built-in tokens.
- Template preview in the admin editor.
- Extension point via `erta_template_placeholders` filter for custom tokens.

**Appointment lifecycle**
- Statuses: `pending` → `confirmed` → `completed` / `cancelled` / `no_show` / `rescheduled`.
- Optional auto-confirm mode.
- Customer cancellation with reason field.
- Rescheduling with linked appointment audit trail.

**Admin dashboard**
- Appointment list with status badges, date/provider/department filters and quick-action buttons.
- Working hours grid (per day, open/close times, multiple breaks).
- Form builder UI.
- Notification template editor with live placeholder hints.

**Shortcodes**
- `[erta_booking]` — full booking widget with optional `provider` and `form` attributes.
- `[erta_my_appointments]` — customer appointment history.

**REST API**
- 14 endpoints across public and admin namespaces (`/wp-json/erta/v1/`).
- Public: provider list, available slots, calendar view, create/view/cancel booking.
- Admin: settings, providers, forms, notification templates, working hours, breaks, special days.
- Full WP REST API nonce and permission callback security.

**Developer extension points**
- Action hooks: `erta_appointment_created`, `erta_appointment_confirmed`, `erta_appointment_cancelled`, `erta_appointment_rescheduled`.
- Filters: `erta_after_booking_saved`, `erta_before_cancel_notifications`, `erta_is_pro_active`, `erta_rest_api_init`.

**Internationalisation**
- Full i18n with `load_plugin_textdomain()`.
- Translations: Turkish (tr_TR), German (de_DE), French (fr_FR), Spanish (es_ES), Arabic (ar), Russian (ru_RU).

**Technical**
- PHP 8.1+ with `declare(strict_types=1)` throughout.
- PSR-4 autoloading via Composer.
- Domain-driven structure: `Domain/`, `Infrastructure/`, `Api/`, `Core/`, `Settings/`.
- `TransientCache` wrapper for slot caching.
- Immutable `Appointment` value object.
- `ResolvedConfig` value object for settings access.
- WP-Cron: `erta_send_reminders` (hourly).
- PHPUnit test suite: 7 test classes, ~85 assertions.
- Vite + Vue 3 frontend build pipeline.
