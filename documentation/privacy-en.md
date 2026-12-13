---
title: "ERT Appointment Booking — Privacy Notice"
lang: en
---

*Applies to ERT Appointment Booking 1.1.0 and ERT Appointment Pro 1.2.0 · Last updated: 13 December 2026*

# Summary

- The plugin stores booking data in your own WordPress database. ERT Yazılım does not receive it and cannot see it.
- The free plugin does not contact any outside service, does not track visitors and sets no cookies of its own.
- The Pro add-on contacts ertyazilim.com only to check its licence and look for updates. No customer data is sent.
- Pro integrations that you switch on (iyzico, Google Calendar, Zoom, SMS, WhatsApp) send the data they need to that service.

# Who is responsible for the data

The plugin is software that runs on your website. As the site owner you decide which data your booking form collects and what it is used for, so under the GDPR and Turkey's KVKK you are the data controller. ERT Yazılım does not host, receive or process your customers' data.

Tell your visitors about the booking form in your site's privacy policy; a suggested paragraph is at the end of this notice.

# What the free plugin stores

All of the following is stored in your WordPress database:

| Data | When | How long |
|---|---|---|
| Customer name, email address and phone number | Each booking | Until you delete the appointment |
| Answers to the extra fields you add to the booking form | Each booking | Until you delete the appointment |
| Customer's note, cancellation reason, your internal notes | When entered | Until you delete the appointment |
| WordPress user ID, if the customer was logged in | Each booking | Until you delete the appointment |
| Date, time and status of the appointment, and which appointment it replaced | Each booking or change | Until you delete the appointment |
| Email log: recipient address, email type, sent or failed, error message | Each email | Deleted automatically after 90 days |

The plugin does not store IP addresses, does not use analytics and sets no cookies. Logged-in users keep WordPress's own login cookies.

**Emails.** Confirmations, reminders and status emails are sent through your site's normal mail system (your hosting or an SMTP plugin). Each email can contain a personal link where the customer can view, cancel or reschedule the appointment. The link is signed and only works for that one appointment, but anyone who has the email can use it.

# What the Pro add-on adds

**Stored in your WordPress database:**

| Data | When | How long |
|---|---|---|
| Waitlist: name, email, phone, the day and part of the day wanted, the page where the form was filled in, notification status | Each waitlist sign-up | Deleted automatically the day after the requested day |
| Payments: amount, payment provider, payment status, the provider's transaction ID | Each payment | Until you delete the appointment |
| Department managers: which user manages which department, with which permissions | When you assign one | Until you remove the assignment |
| Google Calendar: access tokens of the connected account; its email address | When an account is connected | Until the account is disconnected |
| Waitlist sign-up limit: a one-way scrambled (HMAC) form of the visitor's IP address, as a counter | Each waitlist sign-up | 1 hour |

Card details are entered on iyzico's own page. They never reach your site and the plugin never stores them.

**Sent to other services, only if you switch them on:**

| Service | Data sent | When |
|---|---|---|
| ERT Yazılım licence server (ertyazilim.com) | Licence key, site address, product name, plugin, WordPress and PHP versions | When the licence is activated, once a day, and when updates are checked |
| iyzico | Amount, description, and the customer's name, email, phone number and IP address | When the customer goes to the payment page, when the payment is checked, and when it is refunded |
| Google Calendar | Event with the customer's name in the title, the time and, in the description, the customer's email, phone number and note. Customers are not added as guests. | When an appointment is confirmed, changed or cancelled |
| Zoom | Meeting title with the customer's name, time and duration | When an appointment with a Zoom meeting is confirmed |
| Twilio, NetGSM (SMS) | Customer's phone number and the message text | When an SMS notification is sent |
| Meta WhatsApp Cloud API | Phone number of the customer or staff member and the details used in the template you chose (e.g. name, date, time) | When a WhatsApp notification is sent |

These services handle the data under their own privacy policies. If you use them, check that your agreement with each provider covers this processing.

# Deleting data

- **Appointments** stay until you delete them in the admin panel.
- **The email log** is cleared of entries older than 90 days every day.
- **Removing the plugin:** with **Settings → General → Delete all data when the plugin is deleted** turned on, deleting the plugin from WordPress removes its tables, settings and scheduled tasks. With it off, the data stays so that a reinstall keeps your appointments.
- **Requests from customers** use WordPress's own tools, matched on the email address the customer booked with:
  - **Tools → Export Personal Data** includes the customer's appointments (and, with Pro, waitlist entries) in the file WordPress sends them.
  - **Tools → Erase Personal Data** anonymises the customer's appointments: name, email, phone, form answers and notes are removed, while the date, time and status stay for your statistics. Emails logged to that address and waitlist entries are deleted. Upcoming pending or confirmed appointments are kept, and WordPress tells you how many: cancel them, then erase again.
- **Settings → Privacy** shows a suggested paragraph from the plugin for your privacy policy.

# Text for your site's privacy policy

You can adapt this paragraph for your own privacy policy:

> When you book an appointment on this site, we store your name, email address, phone number, the answers you give in the booking form, and the date and time of your appointment. We use them to manage your appointment and to send you confirmations and reminders by email. Your data is stored on this website's server and is not shared with third parties, except the services listed below that we use to run bookings. You can ask us for a copy of your data or ask us to delete it at any time.

If you use Pro integrations, list the services you switched on (for example iyzico or Google Calendar) in that paragraph.

# Contact

Questions about this notice: destek@ertyazilim.com
