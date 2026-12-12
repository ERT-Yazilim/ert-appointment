=== ERT Appointment Booking ===
Contributors: ertyazilim
Tags: appointment, booking, scheduling, calendar, reservation
Requires at least: 6.2
Tested up to: 7.2
Stable tag: 1.1.0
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
* Slots are generated from your working hours, breaks, slot length and buffer times
* Minimum notice, maximum advance window and an optional bookable date range
* Special days: close a date (holiday) or give it custom hours
* Optional auto-confirm, or approve each request manually
* Double-booking protection: a slot disappears as soon as it is taken
* Fully booked days are marked as such, so customers can tell them apart from closed days

**Booking forms**

* Visual form builder, no code required
* Field types: text, email, phone, number, select, checkbox, date and textarea
* Required fields, placeholders, intro text and a custom submit button label
* Frontend Style options to match the booking form to your theme

**Email notifications**

* Editable templates for new booking (pending), confirmed, cancelled, rescheduled, completed and no-show events
* Automatic reminders 24 hours and 1 hour before the appointment (WP-Cron)
* Admin notification for new bookings
* Placeholders such as `{{customer_name}}`, `{{appointment_date}}`, `{{appointment_time}}`, `{{appointment_location}}`, `{{manage_url}}` and `{{site_name}}`

**Customer self-service**

* Every confirmation email contains a secure link (`{{manage_url}}`) where the customer can view, cancel or reschedule that appointment, without an account or login
* `[erta_my_appointments]` also lists logged-in customers' upcoming and past appointments
* Rescheduling offers only free times from your calendar
* Your rules: allow or disallow online cancellation and rescheduling, and close changes a set number of hours before the appointment
* Staff and administrators are not limited by these rules

**Email sender**

* Set the sender name and sender address of all appointment emails, and the address that receives admin notifications, under Settings
* Works with SMTP plugins

**Admin panel**

* Dashboard with today's, pending and upcoming appointments
* Appointment list with search, status and date filters, quick confirm/cancel and bulk actions
* Working hours grid with breaks and special days
* Settings for slot length, buffers, notice period, date format, location and post-booking instructions

**Built for WordPress**

* `[erta_booking]` shortcode and a native block for the block editor
* Translation-ready, translations are managed on translate.wordpress.org
* REST API under `/wp-json/erta/v1/`
* Action and filter hooks for developers (see the FAQ)

= ERT Appointment Pro (optional) =

The free plugin is a complete booking system for a single calendar. If you need more, the separate [ERT Appointment Pro](https://www.ertyazilim.com/magaza/ert-appointment-pro/) add-on adds:

* Staff and departments, with per-staff working hours, settings and a staff self-service panel
* Booking flows with department and/or staff selection, plus preselected or locked choices per page
* Online payments (PayTR, iyzico, Stripe, PayPal) and a payments screen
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
3. Open **ERT Appointments → Settings** and choose the slot length, buffers and whether bookings are confirmed automatically.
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

= Which booking flow does the free version use? =

One shared calendar: the customer chooses a date and time, then fills in the form. Booking with staff or department selection is part of ERT Appointment Pro.

= How do I show the booking form? =

Insert the **ERT Appointment Booking** block, or use the shortcode `[erta_booking]`. To show a specific saved form, use `[erta_booking form="ID"]`.

= Can customers cancel or reschedule themselves? =

Yes, also without an account. The confirmation emails contain a secure personal link (the `{{manage_url}}` placeholder) that opens the page containing `[erta_my_appointments]`; there the customer can cancel the appointment or move it to another free time. The link is signed and works only for that one appointment. Under **Settings** you decide whether customers may cancel and reschedule online and up to how many hours before the appointment. Logged-in customers additionally see all their appointments on that page.

= Are reminder emails sent automatically? =

Yes. An hourly WP-Cron task sends reminders 24 hours and 1 hour before confirmed appointments. On low-traffic sites, set up a real server cron for reliable timing.

= Emails are not arriving. What can I check? =

The plugin uses `wp_mail()`. If your host does not deliver mail reliably, install an SMTP plugin. Set the sender name and address under **Settings → Email sender**; use an address on your own domain so emails are not marked as spam. When left empty, your site name and administration email address are used. An SMTP plugin may override the sender.

= Will it work with my theme? =

The booking widget uses its own scoped styles and works with block and classic themes. The **Frontend Style** settings under **Forms** let you match colors and spacing.

= Is it translated into my language? =

Translations are delivered through translate.wordpress.org. You can help translate the plugin into other languages on [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/ert-appointment/).

= What happens to my data if I delete the plugin? =

By default, appointments and settings are kept, so you can reinstall without losing anything. To remove all plugin data when the plugin is deleted, enable **Delete all data when the plugin is deleted** under **Settings → General** first.

= Is it GDPR-friendly? =

Customer details (name, email, phone and form answers) are stored only in your own database and are not sent anywhere else. Mention the booking form in your privacy policy, as you would for any form that collects personal data. Appointments are included in **Tools → Export Personal Data** and **Erase Personal Data**, and **Settings → Privacy** suggests text for your policy. The [privacy notice](https://www.ertyazilim.com/en/plugins/ert-appointment/privacy/) lists everything the plugin stores and for how long.

= Which hooks are available for developers? =

Actions include `erta_appointment_confirmed`, `erta_appointment_cancelled`, `erta_appointment_rescheduled`, `erta_appointment_completed` and `erta_notification_dispatched`. Filters include `erta_available_slots`, `erta_template_placeholders`, `erta_email_headers`, `erta_email_html_template` and `erta_after_booking_saved`. Add-ons can register REST routes on `erta_rest_api_init`.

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
9. Settings: slot length, buffers, notice period and confirmation mode.

== Changelog ==

= 1.1.0 =
* Changed: plugin renamed to ERT Appointment Booking.
* Changed: the plugin now contains only the single-calendar booking flow (date, time, form). Staff, department, payment and search code was removed; these are part of the separate Pro add-on.
* Changed: translations are no longer bundled; they are delivered through translate.wordpress.org.
* Fixed: rescheduling a pending appointment no longer confirms it automatically.
* Fixed: reschedule input is validated and sanitized.
* New: developer hooks for extensions (erta_slot_available, erta_hold_booking_confirmation, erta_admin_form_data, erta_admin_form_saved, erta_form_response, erta_booking_script_src, erta_frontend_config).

= 1.0.5 =
* New: "Delete all data when the plugin is deleted" setting. Data removal on uninstall now works as documented.
* New: block editor labels are translated.
* New: secure manage link in appointment emails. Customers can cancel or reschedule without an account.
* New: cancellation rules (allow cancelling or rescheduling online, deadline in hours before the appointment).
* New: email sender name and address, and the admin notification address, in Settings.
* New: fully booked days are marked in the booking calendar.
* New: appointments are included in Tools > Export / Erase Personal Data, and the plugin suggests text for your privacy policy (Settings > Privacy).
* New: developer filter erta_user_can_manage_appointment, so add-ons can let other users manage appointments.
* Fixed: wide tables made the admin screens scroll sideways; the table now scrolls on its own.
* Fixed: appointment times in emails could be shifted by the site's time zone offset.
* Fixed: rescheduling did not work for appointments without a staff member and could shift the time by the site's time zone offset.
* Changed: Frontend Style settings are available in the free plugin.
* Fixed: bookings failed in the free plugin when no staff member was set up.
* Fixed: two customers could book the same time, and a booked time stayed visible for a few minutes.
* Fixed: Appointment Duration, Booking Cutoff and Maximum Advance settings were not applied on new installs.
* Fixed: special days showed as open, and active email templates showed as off.
* Fixed: the Back button on the first booking step and a console error about departments.
* Fixed: staff users only see and act on their own appointments through the REST API.
* Fixed: status filter labels and several admin texts were not translated.
* Improved: Plugin Check compatibility (no inline styles, no hidden build files).

= 1.0.4 =
* New: date input format setting (automatic, DMY, MDY, YMD) for admin and booking date pickers.
* Fixed: script loading on WordPress 7.0 and newer.
* Improved: admin layout and error messages.

= 1.0.3 =
* New: date and time search above the booking form.
* New: `[erta_my_appointments]` appointment history with cancel and reschedule links.
* Fixed: translation loading notice on WordPress 6.7 and newer.
* Fixed: 403 error when refreshing some admin pages.

= 1.0.1 =
* New: 24-hour and 1-hour reminder emails.
* New: custom submit button text per form.
* Improved: block editor settings.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.1.0 =
The plugin is renamed to ERT Appointment Booking and now ships only the single-calendar booking flow. If you use staff, departments or payments, install the Pro add-on.

= 1.0.5 =
Adds customer self-service via a secure email link, cancellation rules, email sender settings and a working "delete data on uninstall" option, and tightens staff access to appointments.
