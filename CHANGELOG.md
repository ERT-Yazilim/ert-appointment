# Changelog — Appointment Booking by ERT (Lite)

All notable changes to this plugin are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).
Versioning follows [Semantic Versioning](https://semver.org/).

---

## [1.0.5] — 2026-06-26

### Added

- **Payments page** is now visible in Lite installations with a PRO upgrade notice, consistent with the Departments and Providers pages. Previously the page was hidden entirely in Lite.
- `paymentsProDesc` i18n key added with Turkish translation.

### Changed

- **Date inputs** in admin (Settings booking date range, Reports filter, Payments filter, Working Hours special days) now render as native browser date pickers (`type="date"`) instead of plain text fields. The previous locale-aware text parsing logic has been removed in favour of the browser's built-in calendar picker.
- **Reports** nav item changed from `pro: true` (redirected to Settings in Lite) to `proBadgeOnly: true` so the page opens and shows its own PRO upgrade card — matching the pattern used by Departments and Providers.
- **Payments** nav item moved from the Pro-only nav spread to the core nav list (`proBadgeOnly: true`), making it always visible in the sidebar.

### Fixed

- Providers admin API (`GET /erta/v1/admin/providers`) returned HTTP 500 because `AdminProviderApiController` was registered in the DI container with only `ProviderRepository`, omitting the required `DepartmentRepository` constructor argument.
- Payments admin page (`?page=erta-payments`) returned "access denied" on browser refresh in Lite installations because the WordPress submenu page was only registered when a valid Pro licence was present. The slug is now registered unconditionally in `AdminMenu.php`.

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
