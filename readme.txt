=== Appointment Booking by ERT ===
Contributors: ertyazilim
Tags: appointment, booking, scheduling, reservation, calendar
Requires at least: 6.2
Tested up to: 7.1
Stable tag: 1.0.5
Requires PHP: 8.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A complete appointment booking system for WordPress. Set working hours, build custom forms, and send automated email notifications.

== Description ==

**Appointment Booking by ERT** gives your WordPress site a professional, fully self-hosted booking system — no monthly fees, no third-party SaaS required.

Customers can browse available slots and book in minutes. You manage everything from a clean, modern admin dashboard.

= Free Version (Lite) Includes =

The free plugin already covers end-to-end booking for many businesses:

* Booking modes: **Provider Only** and **General**
* Working hours, breaks, buffers, minimum notice and max advance window
* Custom booking forms with drag-and-drop field builder
* Email notifications (confirmation, cancellation, reschedule, reminders)
* Customer self-service links (cancel/reschedule) and appointment history via `[erta_my_appointments]`
* Gutenberg booking block and `[erta_booking]` shortcode
* Built-in multilingual support (TR, DE, FR, ES, AR, RU)
* REST API endpoints under `/wp-json/erta/v1/`

= Core Features (Lite) =

**Smart Availability Engine**

* Working hours per day with open/close times
* Break windows (lunch, meetings, etc.)
* Pre and post-appointment buffer times
* Minimum booking notice and maximum advance booking window
* Special days — mark holidays closed or give specific dates custom hours
* Slot cache with automatic invalidation on every booking, cancellation or reschedule

**Custom Booking Forms**

* Drag-and-drop form builder — no code required
* Field types: Text, Email, Phone, Select, Checkbox, Date, Textarea
* Assign different forms per scope (global, department, provider)
* Booking button text override per form

**Email Notifications**

* Template editor with live placeholder preview
* Events covered: confirmation, cancellation, reschedule, 24-hour reminder, 1-hour reminder, admin new-booking alert
* 15+ placeholder tokens: `{{customer_name}}`, `{{date}}`, `{{time}}`, `{{provider}}`, `{{cancel_url}}` and more
* WP-Cron reminder delivery — no external dependencies

**Appointment Lifecycle**

* Statuses: Pending → Confirmed → Completed / Cancelled / No-show / Rescheduled
* Optional auto-confirm (skip manual approval)
* Customer self-cancellation with reason field via unique secure link
* Rescheduling with full audit trail

**Admin Dashboard**

* Appointment list with status badges and date/status filters
* Quick-action buttons (Confirm, Cancel, No-show, Reschedule)
* Working hours management grid
* Notification template editor

**Developer Friendly**

* Full REST API at `/wp-json/erta/v1/`
* Action hooks: `erta_appointment_created`, `erta_appointment_confirmed`, `erta_appointment_cancelled`, `erta_appointment_rescheduled`
* Filter hooks: `erta_after_booking_saved`, `erta_template_placeholders`, `erta_is_pro_active`
* `[erta_booking]` shortcode with optional `provider`, `form` attributes
* `[erta_my_appointments]` — customer appointment history panel
* Gutenberg booking block with inspector settings

**Multilingual**

Built-in translations for: 🇹🇷 Turkish · 🇩🇪 German · 🇫🇷 French · 🇪🇸 Spanish · 🇸🇦 Arabic · 🇷🇺 Russian

= Pro Add-on (Optional) =

The free plugin handles everything for solo practitioners and small businesses. The optional **Pro add-on** (available at [ertyazilim.com](https://www.ertyazilim.com/magaza/appointment-booking-pro/)) extends it with:

* **Department management** — group providers into departments/services with their own hours and settings
* **Provider management** — full create/edit/delete CRUD for staff profiles
* **Google Calendar sync** — two-way sync per provider via OAuth 2.0 (events created, updated and deleted automatically)
* **Zoom integration** — auto-create meetings on confirmation; `{{zoom_link}}` and `{{zoom_password}}` placeholders for notifications
* **Online payments** — PayTR, İyzico, Stripe and PayPal with webhook-secured confirmation flow
* **SMS notifications** — Twilio (international) and NetGSM (Turkey)
* **WhatsApp notifications** — Meta Cloud API
* **Waitlist** — automatic slot-available notification for customers on the waiting list
* **Advanced reports** — revenue, cancellation rate, daily bookings chart, top providers

= Use Cases =

Healthcare clinics · Beauty salons · Coaching and consulting · Personal training · Tutoring · Legal offices · Veterinary practices · Car service centers

== Installation ==

**From WordPress.org (Recommended)**

1. Go to **Plugins → Add New** in your WordPress admin
2. Search for **"Appointment Booking by ERT"**
3. Click **Install Now**, then **Activate**
4. Navigate to **ERT Appointments** in the admin menu
5. Configure your working hours under **Working Hours**
6. Add `[erta_booking]` to any page to display the booking widget

**Manual Installation**

1. Download the ZIP from WordPress.org
2. Go to **Plugins → Add New → Upload Plugin**
3. Upload the ZIP and click **Install Now**
4. Activate the plugin

**First Setup**

1. Go to **ERT Appointments → Working Hours** — set your available days and times
2. Go to **ERT Appointments → Settings** — configure slot duration, buffer times and booking mode
3. Go to **ERT Appointments → Forms** — customise the booking form fields
4. Go to **ERT Appointments → Notifications** — review and edit the email templates
5. Add `[erta_booking]` to a page and preview the booking experience

== Frequently Asked Questions ==

= Does this plugin require any paid plans or subscriptions? =

No. The free plugin is fully functional and requires no external accounts or paid services. The optional Pro add-on (sold separately) adds payment gateways, calendar sync and other advanced integrations.

= Can I use this without creating "departments"? =

Yes. Departments are a Pro feature. In the free version, the plugin works in **provider-only** or **general** booking mode — customers pick a provider and time slot directly.

= Is the booking form customisable? =

Yes. The built-in form builder lets you add, remove, reorder and configure fields (text, email, phone, select, checkbox, date, textarea) without writing any code.

= Can each provider have different working hours? =

Yes. Working hours cascade from global → provider level. Set global defaults, then override specific days per provider.

= Does it send automated reminder emails? =

Yes. WP-Cron fires 24 hours and 1 hour before each confirmed appointment. The reminder email templates are fully editable under **Notifications**.

= Will it work with my theme? =

The booking widget uses its own scoped CSS and is designed to be theme-independent. It inherits your site's base font and colour variables but does not rely on theme styles.

= Can customers manage their own appointments? =

Yes. Customers receive a unique secure link in their confirmation email to view, cancel or reschedule their appointment. The `[erta_my_appointments]` shortcode shows a full appointment history panel when the customer is logged in.

= What booking modes are supported? =

**Provider only** (default) — customer picks a provider then date/time. Best for solo practitioners.
**General** — customer picks date/time directly. No provider selection step.
**Department without provider** (Pro) — customer picks a department; the system finds available slots across all providers.
**Department with provider** (Pro) — full department → provider → date/time flow.

= Is the plugin GDPR-friendly? =

Customer data (name, email, phone, form responses) is stored only in your own WordPress database. No data is sent to third-party servers. An `uninstall.php` routine removes all plugin data on deletion.

= Is the REST API publicly accessible? =

Public endpoints (slots, booking) are accessible without authentication. Admin endpoints require the `erta_manage_all` capability and a valid WP REST API nonce.

= Is it compatible with multisite? =

The plugin is not explicitly tested on WordPress multisite. Standard single-site installations are fully supported.

= Where can I get support? =

* Post in the [WordPress.org support forum](https://wordpress.org/support/plugin/ert-appointment/)
* Documentation: [ertyazilim.com/docs/ert-appointment](https://www.ertyazilim.com/docs/ert-appointment)

== Screenshots ==

1. **Booking widget — Step 1** Time slot selection with calendar
2. **Booking widget — Step 2** Customer details form and booking summary
3. **Booking confirmed** Success screen with appointment details and manage link
4. **Admin dashboard** Appointment list with status badges and quick-action buttons
5. **Working hours editor** Day-by-day grid with break management
6. **Form builder** Drag-and-drop field editor with live preview
7. **Notification editor** Template editor with placeholder tokens and preview
8. **Settings page** Booking mode, slot duration, buffer times and confirmation mode
9. **Mobile booking** Fully responsive booking experience on a phone screen

== Changelog ==

= 1.0.4 — 2026-05-29 =
* Added shared Date Input Format setting (Auto / DMY / MDY / YMD)
* Date inputs now follow selected locale/format setting across admin and booking search filters
* Reports screen now shows API errors instead of silent empty states
* Fixed PRO badge visibility on reports header for Pro-active environments
* Fixed payments header date filters collapsing into a narrow stacked layout
* Restored Pro licence page navigation and rendering inside the admin SPA
* Settings integration cards now use the available page width and flow into responsive multi-column layouts
* Resolved Plugin Checker admin-script compliance issues by removing manual footer script output and relying on enqueued module scripts
* Updated admin/frontend script loading to match current WordPress script API behavior
* Fixed WordPress 7.0+ warning: unsupported `type` key in script args
* Fixed admin page runtime failure (`Cannot use import statement outside a module`) by enforcing module script output for plugin bundles

= 1.0.3 — 2026-05-17 =
* Added licence management page — Pro licence key activation directly inside the ERT Appointments dashboard
* Added search widget above the booking form — filter by date, provider before selecting a slot
* Added booking mode setting to Settings page with four modes: Provider Only, General, Department Without Provider (Pro), Department With Provider (Pro)
* Added provider assignment mode setting for department-based flows (Auto-assign / None)
* Added `[erta_my_appointments]` shortcode improvements — appointment history with cancel and reschedule links
* Improved multilingual coverage — 6 languages updated with full translation of new features (TR, DE, FR, ES, AR, RU)
* Fixed `_load_textdomain_just_in_time` notice on WordPress 6.7+ by moving textdomain loading to `init` hook
* Fixed 403 on page refresh for SPA sub-pages (erta-license, erta-payments) registered as hidden WordPress submenus
* Fixed `admin.js` not loading as ES module — switched to `admin_footer` direct injection for reliable `type="module"` output
* Pro: Department and provider CRUD management moved to Pro add-on
* Pro: Licence page now renders inside the main ERT Appointments dashboard (no separate admin page)
* Pro: Fixed `$license` undefined in `registerHooks()` — parameter now passed explicitly

= 1.0.1 — 2026-03-08 =
* Added mode-based booking flow: general, provider-only, department without provider, department with provider
* Added WhatsApp notification channel (Meta Cloud API) via Pro add-on
* Added SMS notification channels: Twilio (international) and NetGSM (Turkey) via Pro add-on
* Added form-level booking button text override
* Added 24h and 1h WP-Cron reminder delivery
* Improved Gutenberg booking block inspector with mode override option
* Fixed silent default-provider fallback in date-first booking flows
* Fixed multi-host mount stability and slot list key collisions

= 1.0.0 — 2026-02-27 =
* Initial public release
* Smart slot generation with working hours, breaks, buffers, minimum notice and advance booking window
* Drag-and-drop custom form builder with six field types
* Fully customisable email notification templates with 15+ placeholder tokens
* Special days support — mark holidays or set custom hours for any date
* Scope-aware settings: global → provider inheritance with per-level overrides
* `[erta_booking]` shortcode with provider/form attributes
* Full REST API (14 endpoints) across public and admin namespaces
* Translations: Turkish, German, French, Spanish, Arabic, Russian
* PHP 8.1+ with strict types, PSR-4 autoloading and PHPUnit test suite

== Upgrade Notice ==

= 1.0.4 =
Adds shared Date Input Format setting for locale-aware date pickers (Auto/DMY/MDY/YMD), restores the Pro licence page in the admin SPA, improves payments/settings admin layouts, resolves Plugin Checker admin-script compliance issues, and includes WordPress 7.0+ script loading compatibility fixes.

= 1.0.3 =
Adds search widget, booking mode settings, licence management dashboard and multilingual improvements. The department and provider management features are now part of the Pro add-on. No database migration required — simply update and activate.

= 1.0.1 =
Includes mode-based booking flow, WhatsApp/SMS Pro channels, form button text override and Gutenberg block improvements. No manual migration steps required.

= 1.0.0 =
Initial release. No upgrade steps required.
