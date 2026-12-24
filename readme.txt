=== ERT Appointment Booking ===
Contributors: ertyazilim
Tags: appointment, booking, scheduling, calendar, reservation
Requires at least: 6.2
Tested up to: 7.2
Stable tag: 1.1.6
Requires PHP: 8.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Self-hosted appointment booking: working hours, time slots, custom booking forms and email notifications. No accounts, no monthly fees.

== Description ==

**ERT Appointment Booking** adds a complete, self-hosted booking system to your WordPress site. Visitors pick a free time slot, fill in your form and receive an email confirmation. You manage everything from a modern admin panel inside WordPress.

Everything runs on your own site: no external account, no third-party booking service and no data leaving your server.

Step-by-step setup and every screen are explained in the [user guide](https://www.ertyazilim.com/en/plugins/ert-appointment/user-guide/).

= What you get =

**Booking calendar**

* Customers choose a date and an available time slot, then fill in your booking form
* Slots are generated from your working hours, breaks, appointment length and the gap between appointments
* Minimum notice, maximum advance window and an optional bookable date range
* Special days: close a date (holiday) or give it custom hours
* Optional auto-confirm, or approve each request manually
* Double-booking protection: a slot disappears as soon as it is taken
* Fully booked days are marked as such, so customers can tell them apart from closed days

**Booking forms**

* Visual form builder, no code required
* Field types: text, email, phone, number, select, checkbox, date and textarea
* Required fields, placeholders, intro text and a custom submit button label
* Frontend Style options (colors, corners, font sizes) to match the booking form to your theme

**Email notifications**

* Editable templates for new booking (pending), confirmed, cancelled, rescheduled, completed and no-show events
* Automatic reminders 24 hours and 1 hour before the appointment (WP-Cron)
* Admin notification for new bookings
* Placeholders such as `{{customer_name}}`, `{{appointment_date}}`, `{{appointment_time}}`, `{{appointment_location}}`, `{{manage_url}}` and `{{site_name}}`

**Customer self-service**

* Every confirmation email contains a secure link (`{{manage_url}}`) where the customer can view, cancel or reschedule that appointment, without an account or login
* `[erta_my_appointments]` also lists the upcoming and past appointments that a customer booked while logged in
* Rescheduling offers only free times from your calendar
* Your rules: allow or disallow online cancellation and rescheduling, and close changes a set number of hours before the appointment
* When you approve bookings yourself, an appointment moved by the customer waits for your approval again
* Administrators are not limited by these rules

**Email sender**

* Set the sender name and sender address of all appointment emails, and the address that receives admin notifications, under Settings
* Works with SMTP plugins

**Admin panel**

* Dashboard with today's, pending and upcoming appointments
* Appointment list with search, status and date filters, quick confirm/cancel and bulk actions
* Mark past appointments as completed or as a no-show
* Working hours grid with breaks and special days
* Settings for appointment length, gap, notice period, date format, location and post-booking instructions

**Built for WordPress**

* `[erta_booking]` shortcode and a native block for the block editor
* Translation-ready, translations are managed on translate.wordpress.org
* REST API under `/wp-json/erta/v1/`
* Action and filter hooks for developers (see the FAQ)

= ERT Appointment Pro (optional) =

The free plugin is a complete booking system for a single calendar. If you need more, the separate [ERT Appointment Pro](https://www.ertyazilim.com/magaza/ert-appointment-pro/) add-on adds:

* Staff and departments, with per-staff working hours, settings and a staff self-service panel
* Booking flows with department and/or staff selection, plus preselected or locked choices per page
* Online payments with iyzico
* Google Calendar sync and Zoom meetings
* SMS (Twilio, NetGSM) and WhatsApp notifications
* Waitlist: customers can join a waiting list on fully booked days
* Department managers: put any user in charge of a department's calendar and appointments, with separate permissions
* Reports

Pro is sold separately and is not required: nothing in this plugin is locked or time-limited.

= Typical uses =

Consultants and coaches · therapists and clinics · beauty and wellness · tutors and lessons · legal and financial advisors · repair and service bookings · any business with a single appointment calendar

== Installation ==

1. In your WordPress admin go to **Plugins → Add New**, search for **ERT Appointment Booking**, then click **Install Now** and **Activate**.
2. Open **ERT Appointments → Working Hours** and set the days and hours you accept bookings.
3. Open **ERT Appointments → Settings** and choose the appointment length, the gap between appointments and whether bookings are confirmed automatically.
4. Optionally adjust the booking form under **Forms** and the emails under **Notifications**.
5. Add the **ERT Appointment Booking** block, or the `[erta_booking]` shortcode, to a page.
6. Create a page containing `[erta_my_appointments]` (for example with the slug `my-appointments`). The manage link in the emails opens this page.
7. Optionally set the cancellation rules and the email sender under **Settings**.

The [user guide](https://www.ertyazilim.com/en/plugins/ert-appointment/user-guide/) walks through each step.

== Frequently Asked Questions ==

= Where is the documentation? =

The [user guide](https://www.ertyazilim.com/en/plugins/ert-appointment/user-guide/) covers installation, every admin screen, the customer's view and troubleshooting.

= Do I need an account or a paid plan? =

No. The plugin works on its own and stores everything in your WordPress database. The Pro add-on is optional.

= Does the plugin contact any external service? =

No. The free plugin makes no requests to external servers. Emails are sent with WordPress's own `wp_mail()` function, so they use whatever mail setup your site already has.

= How does booking work? =

There is one shared calendar: the customer chooses a date and time, then fills in the form. The separate Pro add-on adds booking with staff or department selection.

= How do I show the booking form? =

Insert the **ERT Appointment Booking** block, or use the shortcode `[erta_booking]`. To show a specific saved form, use `[erta_booking form="ID"]`.

= Can customers cancel or reschedule themselves? =

Yes, also without an account. The confirmation emails contain a secure personal link (the `{{manage_url}}` placeholder) that opens the page containing `[erta_my_appointments]`; there the customer can cancel the appointment or move it to another free time. The link is signed and works only for that one appointment. Under **Settings** you decide whether customers may cancel and reschedule online and up to how many hours before the appointment. Logged-in customers additionally see the appointments they booked while logged in.

= Are reminder emails sent automatically? =

Yes. An hourly WP-Cron task sends reminders 24 hours and 1 hour before confirmed appointments. On low-traffic sites, set up a real server cron for reliable timing.

= Emails are not arriving. What can I check? =

The plugin uses `wp_mail()`. If your host does not deliver mail reliably, install an SMTP plugin. Set the sender name and address under **Settings → Email sender**; use an address on your own domain so emails are not marked as spam. When left empty, your site name and administration email address are used. An SMTP plugin may override the sender.

= Will it work with my theme? =

The booking widget uses its own scoped styles and works with block and classic themes. The **Frontend Style** settings under **Forms** let you match colors, corners and font sizes.

= Is it translated into my language? =

Translations are delivered through translate.wordpress.org. You can help translate the plugin into other languages on [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/ert-appointment/).

= What happens to my data if I delete the plugin? =

By default, appointments and settings are kept, so you can reinstall without losing anything. To remove all plugin data when the plugin is deleted, enable **Delete all data when the plugin is deleted** under **Settings → General** first.

= Is it GDPR-friendly? =

Customer details (name, email, phone and form answers) are stored only in your own database and are not sent anywhere else. Mention the booking form in your privacy policy, as you would for any form that collects personal data. Appointments are included in **Tools → Export Personal Data** and **Erase Personal Data**, and **Settings → Privacy** suggests text for your policy. The [privacy notice](https://www.ertyazilim.com/en/plugins/ert-appointment/privacy/) lists everything the plugin stores and for how long.

= Which hooks are available for developers? =

Actions include `erta_appointment_confirmed`, `erta_appointment_unconfirmed`, `erta_appointment_cancelled`, `erta_appointment_rescheduled`, `erta_appointment_completed`, `erta_appointment_no_show` and `erta_notification_dispatched`. Filters include `erta_available_slots`, `erta_booked_blocks`, `erta_slot_available`, `erta_after_booking_saved`, `erta_hold_booking_confirmation`, `erta_template_placeholders`, `erta_email_headers` and `erta_email_html_template`. Add-ons can register REST routes on `erta_rest_api_init`. The source code documents the parameters of every hook.

= Where is the source code of the JavaScript files? =

See **Source code and build** below.

= Where can I get support? =

Please use the [support forum](https://wordpress.org/support/plugin/ert-appointment/).

== Source code and build ==

The admin panel and booking widget are written in Vue 3. The uncompiled source is included in the plugin under `assets/js/`. The compiled files in `assets/dist/` are built with Vite.

To rebuild them:

1. Install Node.js 18 or newer.
2. In the plugin folder run `npm install`.
3. Run `npm run build`.

`package.json` and `vite.config.js` are included in the plugin for this purpose.

== Screenshots ==

1. Booking widget: choosing a date and an available time slot.
2. Booking widget: the customer details form.
3. Booking confirmation shown to the customer.
4. Admin dashboard with today's, pending and upcoming appointments.
5. Appointment list with search, filters and quick actions.
6. Working hours with breaks and special days.
7. Form builder with field settings and Frontend Style options.
8. Notification template editor with placeholders.
9. Settings: appointment length, gap, notice period and confirmation mode.

== Changelog ==

= 1.1.6 =
* Fix: for part of the day the dashboard listed and counted the wrong day's appointments, and a new special day started on the wrong date (in Turkey, in the first three hours after midnight). Today's date now comes from your own clock instead of UTC.
* Fix: the This Month tile on the dashboard showed the number of all appointments. It now counts the appointments dated in the current month.
* Fix: the Confirmed tile on the dashboard counted only within the first 100 upcoming appointments.
* Fix: on tablets and on phones held sideways the plugin's menu moves above the page instead of squeezing it.
* Fix: on phones the Working Hours screen no longer runs wider than the screen.

= 1.1.5 =
* Fix: the first click on a menu item in the plugin's admin screens sometimes kept the old page open or opened another one.
* Fix: the active menu item and settings tab keep their highlight while the pointer or a tap stays on them.
* Changed: on small screens, form labels sit above their fields, and the form and notification editors stack instead of squeezing into columns.
* Changed: the on/off switches look like switches, with a knob that slides across the track.

= 1.1.4 =
* Fix: the ERT Appointments menu item opens the plugin on the first click on touch screens and in narrow admin windows.
* New: a Settings link on the Plugins screen.
* Changed: the setup checklist now speaks of the database schema version, so it is not mistaken for the plugin version.

= 1.1.3 =
* Fix: booking calendar and admin screens did not load when permalinks are set to Plain.

= 1.1.2 =
* First release in the WordPress.org plugin directory.
* Security: the email template preview on the Notifications screen is shown in a sandboxed frame, so HTML typed into a template cannot run scripts in the admin screen before it is saved.
* Fixed: the installation self-check no longer queries the notification templates table when it does not exist; it repairs the installation instead of logging a database error.

= 1.1.1 =
* Version sent for the plugin directory review; not published.
* Security: an appointment can only be viewed by administrators, by the account that booked it, or with the manage link from the customer's email. A matching account email address no longer gives access.
* Security: confirming, undoing a confirmation, marking as completed and marking as a no-show each check their own permission.
* Security: cancel and reschedule requests are checked against the appointment and the person asking before they run.
* Fixed: appointment dates on the Appointments and Dashboard screens follow the WordPress user's language instead of the browser's.

= 1.1.0 =
* Version sent for the plugin directory review; not published.
* Changed: the plugin is now called ERT Appointment Booking.
* Changed: the plugin contains one complete booking flow (date, time, form) for a single calendar. Code for staff, departments and payments was removed.
* Changed: translations are delivered through translate.wordpress.org instead of being bundled.
* Changed: when automatic confirmation is off, a confirmed appointment moved by the customer waits for approval again.
* New: mark appointments as completed or as a no-show from the appointment list; the matching emails are now sent.
* New: border width and color of the time slots in the Frontend Style settings.
* Fixed: rescheduling a pending appointment no longer confirms it automatically, and the new time is always checked.
* Fixed: customers can choose today when times are still free today.
* Fixed: opening hours, breaks and special days with invalid times are rejected instead of being saved silently.
* Fixed: weekday names and dates in the booking calendar follow the site language.

= 1.0.0 to 1.0.5 =
* Development versions that were not published in the plugin directory.

== Upgrade Notice ==

= 1.1.6 =
Fixes the dashboard showing the wrong day for part of the day, its counters on busy calendars, and the admin screens on tablets and phones.

= 1.1.5 =
Fixes menu clicks in the admin screens that sometimes opened the wrong page, and improves the admin screens on phones.

= 1.1.4 =
Fixes the admin menu item on touch screens and in narrow windows, and adds a Settings link on the Plugins screen.

= 1.1.3 =
Fixes the booking calendar on sites with Plain permalinks.

= 1.1.2 =
First release in the WordPress.org plugin directory.
