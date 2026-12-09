---
title: "Appointment Booking by ERT — Support"
lang: en
---

*Appointment Booking by ERT 1.0.5 and ERT Appointment Pro 1.1.1 · Last updated: 10 December 2026*

# Before you ask

Most questions are answered in the [user guide](https://www.ertyazilim.com/en/plugins/ert-appointment/user-guide/). Its **Troubleshooting** section covers the most common problems:

| Problem | What to check |
|---|---|
| No times are offered | Working hours for that weekday, special days, **Booking Cutoff**, **Maximum Advance** and the booking start and end dates. |
| Emails do not arrive | The template is **Active**; the site can send mail (install an SMTP plugin); the spam folder. |
| Reminders arrive late | WP-Cron depends on visits; set up a server cron job. |
| "Access denied" in the admin | Open **Settings → Installation Checklist** and click **Repair Now**. |
| Customers cannot cancel | A published page must contain `[erta_my_appointments]`; check the cancellation rules in **Settings**; the email template must contain `{{manage_url}}`. |
| Pro features are missing | The free plugin is version 1.0.5 or later and active; the licence is active under **ERT Appointments → License**. |

Also check that WordPress, the free plugin and Pro are up to date: many problems are already fixed in a newer version (see the [changelog](https://www.ertyazilim.com/en/plugins/ert-appointment/changelog/)).

# Where to ask

| You use | Where | Language |
|---|---|---|
| The free plugin only | [Support forum on WordPress.org](https://wordpress.org/support/plugin/ert-appointment/) | English |
| ERT Appointment Pro | [destek@ertyazilim.com](mailto:destek@ertyazilim.com) | Turkish or English |

WordPress.org forum rules do not allow support for paid products there, so please send questions about Pro by email. We answer on working days.

# What to include

The more of this you send, the faster we can help:

- what you did, what you expected and what happened instead;
- WordPress, PHP, free plugin and Pro versions (**Tools → Site Health → Info**);
- your theme and any caching, security or SMTP plugins;
- a screenshot or the exact error message;
- for Pro: the domain where the licence is used. **Never send your licence key, passwords or customers' personal data.**

# Bug reports and feature requests

Send them through the same channels. Fixed bugs and new features are listed in the [changelog](https://www.ertyazilim.com/en/plugins/ert-appointment/changelog/).

# Security issues

If you find a security problem, please do not post it on the forum. Email [destek@ertyazilim.com](mailto:destek@ertyazilim.com) with the subject "Security", and we will reply before anything is made public.

# Related pages

- [User guide](https://www.ertyazilim.com/en/plugins/ert-appointment/user-guide/)
- [Privacy notice](https://www.ertyazilim.com/en/plugins/ert-appointment/privacy/)
- [Terms of use](https://www.ertyazilim.com/en/plugins/ert-appointment/terms/)
