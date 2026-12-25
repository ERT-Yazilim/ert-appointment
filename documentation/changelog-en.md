---
title: "ERT Appointment Booking — Changelog"
lang: en
---

*ERT Appointment Booking 1.1.6 and ERT Appointment Pro 1.2.3 · Last updated: 25 December 2026*

This page lists what changed in each version, in plain words. Update from **Dashboard → Updates**: the free plugin updates from WordPress.org, the Pro add-on from ertyazilim.com once its licence is activated.

**Update order:** when a Pro version needs a newer free plugin, update the free plugin first. Pro 1.2.0 needs the free plugin 1.1.2 or later.

# Free plugin (ERT Appointment Booking)

## 1.1.6 — 25 December 2026

**Fixed**

- For part of the day the dashboard listed and counted the wrong day's appointments, and a new special day under **Working Hours** started on the wrong date; in Turkey this was the first three hours after midnight. "Today" now comes from your own clock instead of UTC.
- The **This Month** tile on the dashboard showed the number of all appointments. It now counts the appointments dated in the current month.
- The **Confirmed** tile on the dashboard counted only within the first 100 upcoming appointments, so it fell short on a busy calendar.
- On tablets and on phones held sideways the plugin's menu now moves above the page; before, it stayed beside the page and squeezed it.
- On phones the **Working Hours** screen no longer runs wider than the screen: the time fields move under their labels.

## 1.1.5 — 24 December 2026

**Fixed**

- In the plugin's admin screens, the first click on a menu item sometimes kept the old page open or opened another one.
- The active menu item and settings tab keep their highlight while the pointer or a tap stays on them; it no longer comes back only after a reload.

**Changed**

- On small screens, form labels sit above their fields, and the form and notification editors stack instead of squeezing into columns.
- The on/off switches look like switches, with a knob that slides across the track.

## 1.1.4 — 23 December 2026

**New**

- A **Settings** link under the plugin on the **Plugins** screen.

**Fixed**

- On touch screens and in narrow admin windows, clicking the **ERT Appointments** menu item did not open the plugin; it now opens on the first click.

**Changed**

- The setup checklist item "Database version matches the plugin" now reads "Database schema is up to date (schema version …)". The number is the version of the database tables, not of the plugin.

## 1.1.3 — 21 December 2026

**Fixed**

- With permalinks set to "Plain" under **Settings → Permalinks**, the booking calendar, the free times, the manage link in emails and the appointment list in the admin screens did not load.

## 1.1.2 — first release on WordPress.org

**New**

- Customers get a secure link in their appointment emails to view, cancel or reschedule the appointment without an account.
- Cancellation rules: allow or block online cancelling and rescheduling, with a deadline in hours before the appointment.
- Email sender name and address, and the address that receives admin notifications, can be set in Settings.
- Fully booked days are marked in the booking calendar.
- Appointments are included in **Tools → Export Personal Data** and **Erase Personal Data**, and the plugin suggests text for your privacy policy.
- "Delete all data when the plugin is deleted" setting under **Settings → General**.
- Frontend Style settings are available in the free plugin.
- Appointments can be marked as completed or as a no-show, with an optional email.
- Border width and colour of the time slots can be set under Frontend Style.

**Security**

- An appointment can be viewed only by administrators, by the account that booked it, or with the secure link from the customer's email. Another account with the same email address cannot open it.
- Confirming, undoing a confirmation, marking as completed and marking as a no-show each check their own permission. Cancel and reschedule requests are checked against the appointment and the person asking.
- The email template preview on the Notifications screen is shown in a protected frame, so HTML typed into a template cannot run in the admin screen.

**Fixed**

- Two customers could book the same time.
- A pending appointment was confirmed by moving it to another time.
- Today could not be chosen even when times were still free.
- Times in emails, and rescheduled appointments, could be shifted by the site's time zone offset.
- Appointment length, booking cutoff and maximum advance settings were not applied on new installs.
- Special days showed as open, and active email templates showed as off.
- Wide tables made the admin screens scroll sideways.
- Several texts could not be translated; weekday names and dates follow the site language.
- Dates on the Appointments and Dashboard screens followed the browser's language instead of the WordPress user's language.
- If the plugin's tables were missing, a database error was logged; the plugin now repairs its installation instead.

**Changed**

- The plugin is now called **ERT Appointment Booking** (before: Appointment Booking by ERT).
- The free plugin has one complete booking flow on a single calendar. Staff, departments, payments, integrations and reports are part of the Pro add-on.
- When automatic confirmation is off, a confirmed appointment moved by the customer waits for approval again.
- Translations come from translate.wordpress.org.

Earlier versions were not published on WordPress.org.

# Pro add-on (ERT Appointment Pro)

## 1.2.3 — 25 December 2026

**Fixed**

- After Pro was updated, the **Plugins** screen kept saying that an update was available, and the update had to be run a second time. The notice now goes away with the first update.
- On the **Plugins** screen, Pro's "Enable auto-updates" link was there only while an update was waiting. It is now always there, so automatic updates can be turned on in advance.
- For part of the day the default date range of **Reports**, a new special day in the calendar of a department or a staff member, and the earliest date of the booking form's search box were a day off; in Turkey this was the first three hours after midnight. They now use the date on your own clock. (The dashboard and **Working Hours** got the same fix in the free plugin 1.1.6.)
- In the booking form, the staff of every department were listed for a moment after a department was picked. The list now shows "Loading…" until the staff of the chosen department arrive.
- In **Settings → Integrations**, labels sit above their fields and long values stay inside the card.
- On phones, the date filter on the **Reports** screen wraps to the next line; the **Apply** button no longer falls off the screen.

**Changed**

- Turkish translation: 71 texts now follow the official WordPress glossary for Turkish.

## 1.2.2 — 24 December 2026

**Fixed**

- The license screen labels the name of the account the license belongs to "Account holder" instead of "Customer". (The 1.2.1 change did not reach this screen.)
- On small screens, the status badge of the integration cards moves under the title instead of squeezing it.

## 1.2.1 — 24 December 2026

**Changed**

- The "Customer" label on the license screen became "Account holder".

## 1.2.0 — 21 December 2026

Needs the free plugin 1.1.2 or later.

**Important:** iyzico is the only payment provider in this version. The payment part was rewritten so that an appointment is confirmed only after the payment has been verified. PayTR, Stripe and PayPal return in a later version, once they have been tested. Payment data of existing appointments is kept. If you used PayTR, Stripe or PayPal before, choose iyzico in **Settings → Payment** or switch off **Require payment to confirm**. Until then, appointments that require payment cannot be booked.

**New**

- Departments and staff members have their own working hours, breaks, special days, booking form and settings on one screen.
- Staff can connect their own Google Calendar in their panel. Other appointments go to the calendar the administrator connected.
- WhatsApp notifications are sent as templates approved by Meta. A template can be chosen for the customer and the staff member for each notification, and a test message can be sent.
- A default country code is added to phone numbers written without one (SMS and WhatsApp).
- Left-over Zoom meetings and calendar events are removed automatically.

**Fixed**

- Calendar events were created at the wrong time on sites outside the UTC time zone.
- The confirmation email was sent before the Zoom link was ready.
- SMS messages refused by Twilio or NetGSM were logged as sent.
- Totals and date filters on the Reports and Payments screens.

**Changed**

- WhatsApp messages are no longer sent as free text, which Meta often did not deliver. If you use WhatsApp, choose templates under **Settings → Integrations**.
- The booking flow is chosen under **Settings → Advanced**.
- When automatic confirmation is off, a confirmed appointment moved by the customer waits for approval again.
- Customers are no longer added as guests to calendar events, and the Zoom host link can no longer be used in emails.
- Google sign-in is safer: the link works once, for a short time, and tokens no longer pass through our licence server.

## 1.1.2 — 11 December 2026

- **Fixed:** the purchase links in Pro opened an old store address through a redirect. They now open the product page directly.

## 1.1.1 — 10 December 2026

- **Fixed:** deleting Pro did not remove its data. It now follows the free plugin's "Delete all data when the plugin is deleted" setting.
- **New:** waitlist entries for days that have passed are deleted automatically every day.
- **New:** waitlist entries are included in WordPress's Export and Erase Personal Data tools.

## 1.1.0 — 4 December 2026

Needs the free plugin 1.0.5 or later. Pro shows a notice and stays inactive on older versions.

**New**

- Staff and department management, with the booking flows that use them: by staff member, by department, or by department and staff member. A page can lock the booking to one department or staff member.
- Staff panel: a month calendar of the staff member's appointments, and **My Working Hours** for their own hours, breaks and days off.
- Waitlist on fully booked days. When a time is freed, everyone waiting whose preference matches gets an email; the first to book gets the time. Limits against abuse can be set under **Settings → Advanced → Waitlist**.
- Department managers: give any WordPress user the right to edit a department's hours, or to view, confirm and cancel its appointments.
- Staff can open their panel on WooCommerce sites.

**Fixed**

- Bookings without a staff member showed an error to the customer and sent no confirmation email, although the appointment was saved.
- The staff calendar stayed blank on sites whose language has a region, such as Turkish (Turkey).
- The waitlist table was missing on sites that activated Pro after the free plugin.

## 1.0.4 — 3 December 2026

- **New:** automatic updates from ertyazilim.com for licensed sites.
- **New:** the licence page shows your plan.
- **Fixed:** missing translations on the licence page.

## 1.0.3 — 29 May 2026

- **Fixed:** a PHP 8.4 warning, admin screens that sometimes failed to load, and date filters in reports.

## 1.0.0 — 27 February 2025

First release: online payments (PayTR, iyzico, Stripe, PayPal), Google Calendar and Zoom integration, SMS notifications (Twilio, NetGSM), waitlist and reports.
