---
title: "Appointment Booking by ERT — User Guide"
subtitle: "Version 1.0.5 · free plugin"
lang: en
---

# About this guide

This guide explains how to set up and use **Appointment Booking by ERT**, the free appointment booking plugin for WordPress. It covers version 1.0.5.

The free plugin offers one booking calendar. Staff, departments, payments and integrations come with the separate **ERT Appointment Pro** add-on, which has its own guide.

Developer information (REST API, hooks, building the scripts) is in `README.md` inside the plugin.

# Requirements

| | Minimum |
|---|---|
| WordPress | 6.2 |
| PHP | 8.1 |
| MySQL / MariaDB | 5.7 / 10.3 |

The plugin needs no external account and sends no data to outside services. Emails go out through WordPress's own mail function.

# Installation

1. In the WordPress admin, go to **Plugins → Add New**.
2. Search for **Appointment Booking by ERT**, click **Install Now**, then **Activate**.
3. A new **ERT Appointments** menu appears in the admin sidebar.

To install from a ZIP file, use **Plugins → Add New → Upload Plugin**.

## Checking the installation

Open **ERT Appointments → Settings**. The **Installation Checklist** at the top of the page shows whether the plugin's database tables, roles and capabilities exist.

- **Ready**: everything is in place.
- **Missing**: click **Repair Now** to create the missing items, then **Recheck**.

# Quick start

Follow these steps to take your first booking:

1. **Working Hours**: set the days and hours you accept appointments.
2. **Settings**: choose the appointment duration, the gap between appointments and whether bookings are confirmed automatically.
3. **Forms**: check the default booking form (name, email, phone) and add fields if needed.
4. **Notifications**: review the email texts.
5. Add the booking form to a page (see *Showing the booking form*).
6. Open the page as a visitor and make a test booking.

# The admin panel

All screens are under **ERT Appointments** in the admin menu. The panel opens on the dashboard; use the panel's own sidebar to move between screens.

## Dashboard

The dashboard summarises your appointments:

- **Today's Appointments**
- **Pending Approval**: bookings waiting for your confirmation
- **Upcoming Appointments**
- **This Month**: the number of appointments in the current month
- **Latest Appointments**: newest bookings, sorted by appointment date or by booking date

Pending appointments can be confirmed or cancelled directly from the dashboard.

## Appointments

The appointment list shows every booking with its customer, date and time, duration and status.

**Finding appointments**

- **Search customer…**: search by customer name or email
- Status filter (**All Statuses**, Pending, Confirmed, Cancelled, Completed, Rescheduled, No Show)
- Date range (from / to)

**Actions on one appointment**

| Action | Result |
|---|---|
| **Confirm** | Status becomes *Confirmed*; the customer receives the "Booking Confirmed" email. |
| **Undo Confirm** | Moves a confirmed appointment back to *Pending*. |
| **Cancel Appointment** | Asks for an optional reason, frees the time slot and sends the "Booking Cancelled" email. The reason is available as `{{cancellation_reason}}`. |
| **Delete** | Removes the appointment permanently. |

**Bulk actions**: select several appointments and choose **Bulk Confirm**, **Bulk Reject** or **Bulk Delete**.

### Appointment statuses

| Status | Meaning |
|---|---|
| Pending | Booked, waiting for confirmation (when auto-confirm is off). |
| Confirmed | Accepted. Reminder emails are sent for confirmed appointments only. |
| Cancelled | Cancelled by you or by the customer. The slot is bookable again. |
| Rescheduled | Moved to a new date or time. |
| Completed / No Show | Final statuses for past appointments. |

## Working Hours

This screen defines when appointments can be booked.

- **Weekly hours**: for each weekday, set the opening and closing time or mark the day **Closed**.
- **Breaks**: block time within working hours, such as a lunch break. A break can apply to one weekday or to **Every Day**.
- **Special Days**: override a single date. Mark it **Closed** (for example a public holiday) or give it **Custom Hours**.

Time slots are generated from these hours together with the duration and gap set under **Settings**. A slot disappears as soon as it is booked.

## Forms

The form builder controls what customers fill in after choosing a time.

**Creating or editing a form**

1. Click **New Form**, or **Edit** on an existing form.
2. Enter a **Form Name**.
3. Use **Add Field** to add fields. Available types: Text, Email, Phone, Number, Date, Textarea, Dropdown and Checkbox.
4. For each field set the **Field Label**, **Placeholder**, **Help Text** and whether it is **Required**. Dropdown fields also need **Options** (label and value).
5. Optionally change the **Booking Button Text**, the label of the submit button.
6. Optionally tick **Enable Search Widget** to show a "Find an Appointment" panel above the form, where customers filter available slots by date.
7. Check the **Preview** and click **Save**.

Keep the name and email fields: the email address is needed to send confirmations.

**Frontend Style**

The **Frontend Style** panel on the Forms screen sets the colours and spacing of the booking widget, so it matches your theme.

## Notifications

The Notifications screen lists the email templates. Each template has an event, a recipient (customer or admin), a subject and a body.

| Event | When it is sent |
|---|---|
| New Booking (Pending) | A booking is made and waits for confirmation |
| Booking Confirmed | A booking is confirmed (automatically or by you) |
| Booking Cancelled | A booking is cancelled |
| Booking Rescheduled | A booking moves to a new time |
| Appointment Completed | An appointment is marked completed |
| No-Show Marked | A customer is marked as not having come |
| 24h Reminder / 1h Reminder | 24 hours and 1 hour before a confirmed appointment |

- Click **Edit** to change a template, and use the **Active** switch to turn it on or off.
- **Quick Template Combos → Create Customer + Admin Email** creates a matching customer and admin template for an event in one step.
- The **Available Placeholders** list shows the variables you can use; click one to insert it.

**Placeholders**

| Placeholder | Content |
|---|---|
| `{{customer_name}}`, `{{customer_email}}`, `{{customer_phone}}` | Customer details |
| `{{appointment_date}}`, `{{appointment_time}}` | Date and time of the appointment |
| `{{appointment_location}}` | **Appointment Location** from Settings |
| `{{arrival_buffer}}`, `{{arrival_instructions}}` | Early arrival time and text |
| `{{post_booking_instructions}}` | **Post Booking Instructions** from Settings |
| `{{notes}}` | Customer's notes |
| `{{cancellation_reason}}` | Reason entered when cancelling |
| `{{manage_url}}` | Link to the *My Appointments* page |
| `{{site_name}}`, `{{site_url}}` | Your site |

### Reminders and WP-Cron

Reminders are sent by an hourly WP-Cron task. WP-Cron runs when someone visits the site, so on sites with little traffic reminders can be late. For exact timing, ask your host to run `wp-cron.php` from a real server cron job every few minutes.

### Sender and delivery

Emails are sent with your site name as the sender name and the site's administration email address as the sender address. If emails do not arrive, install an SMTP plugin; it can also change the sender.

## Settings

| Setting | What it does |
|---|---|
| Appointment Duration (minutes) | Length of each time slot. |
| Gap Between Appointments (minutes) | Free time kept after each appointment. |
| Early Arrival Time (minutes) | How early the customer should arrive. Used in emails; with **Arrival Reminder** the customer is reminded of it. |
| Booking Cutoff (hours) | How many hours before an appointment booking closes. |
| Maximum Advance (days) | How far ahead customers can book. |
| Auto-confirm bookings | On: bookings are confirmed immediately. Off: they stay *Pending* until you confirm them. |
| Currency | Currency shown in prices (used by Pro payments). |
| Booking Start Date / Booking End Date | Optional period outside which no bookings are accepted, for example a season. |
| Date Input Format | How date pickers are shown: automatic (site language), day/month/year, month/day/year or year/month/day. |
| Appointment Location | Address or place of the appointment, available in emails. |
| Booking Form Intro | Text shown above the booking form, with a box colour. |
| Post Booking Instructions | Text shown after booking and available in emails, with a box colour. |
| Delete all data when the plugin is deleted | See *Uninstalling*. |

The **Payment** and **Integrations** tabs show what the Pro add-on adds; they have no settings in the free plugin.

# Showing the booking form

## Block

In the block editor, add the **ERT Appointment Booking** block to a page. Its settings in the sidebar let you choose a form.

## Shortcode

| Shortcode | Purpose |
|---|---|
| `[erta_booking]` | Booking widget with the default form |
| `[erta_booking form="ID"]` | Booking widget with a specific form (the ID is shown on the Forms screen) |
| `[erta_my_appointments]` | The logged-in customer's appointments |

# The customer's view

## Booking

1. The customer chooses a date in the calendar. Days without free time are not selectable.
2. The customer picks an available time.
3. The customer fills in the form and clicks the booking button.
4. A confirmation screen appears, showing the **Post Booking Instructions**, and an email is sent.

If two customers choose the same time, only the first booking succeeds; the second customer is asked to pick another time.

## Managing appointments

Customers who are **logged in** when they book can manage their appointments themselves:

1. Create a page with the slug `my-appointments` and add `[erta_my_appointments]` to it.
2. On that page, logged-in customers see their **Upcoming** and **Past** appointments.
3. They can **Cancel** or **Reschedule** an upcoming appointment.

The `{{manage_url}}` placeholder in emails links to this page. Customers who booked without logging in cannot manage their bookings online; you cancel or move those appointments from the admin panel.

# Languages

The plugin is translated into Turkish, German, French, Spanish, Arabic and Russian. It follows the site language (**Settings → General → Site Language**) and the user's profile language in the admin. Other languages can be contributed on translate.wordpress.org.

# Privacy

Customer names, email addresses, phone numbers and form answers are stored only in your WordPress database. Mention the booking form in your privacy policy, as for any form that collects personal data.

# Uninstalling

- **Deactivating** the plugin keeps all data.
- **Deleting** the plugin keeps appointments and settings by default, so a reinstall starts where you left off.
- To remove everything, first enable **Settings → Delete all data when the plugin is deleted**, then delete the plugin from the Plugins screen. Appointments, forms, settings and the plugin's database tables are removed permanently.

Scheduled tasks and the staff role are always removed when the plugin is deleted.

# Troubleshooting

| Problem | What to check |
|---|---|
| No times are offered | Working hours for that weekday, special days, **Booking Cutoff**, **Maximum Advance** and the booking start and end dates. |
| Emails do not arrive | The template is **Active**; the site can send mail (install an SMTP plugin); the spam folder. |
| Reminders arrive late | WP-Cron depends on visits; set up a server cron job. |
| "Access denied" in the admin | Open **Settings → Installation Checklist** and click **Repair Now**. |
| Customers cannot cancel | They must be logged in when booking, and the `my-appointments` page must exist. |

# ERT Appointment Pro

The optional Pro add-on extends the free plugin with:

- staff and departments, with their own working hours and settings, and a staff panel;
- booking flows with department or staff selection, and preselected or locked choices per page;
- online payments (PayTR, iyzico, Stripe, PayPal) and a payments screen;
- Google Calendar sync, Zoom meetings, SMS (Twilio, NetGSM) and WhatsApp notifications;
- waitlist and reports.

Pro is installed next to the free plugin and needs it to be active. Nothing in the free plugin is locked or time-limited.

# Support

Ask questions in the plugin's support forum on WordPress.org.
