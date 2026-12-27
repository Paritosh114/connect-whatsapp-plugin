=== Connect by TapCards — WhatsApp ===
Contributors: tapcardsllc
Tags: whatsapp, woocommerce, chat, crm, notifications
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later

Connect your WordPress/WooCommerce site to Connect by TapCards LLC — floating WhatsApp chat
widget, WooCommerce order notifications over WhatsApp, and lead/CRM capture from your forms.

== Description ==

This plugin links any WordPress site to a Connect by TapCards LLC account (connect.tapcardss.com)
via its REST API. One plugin, any Connect customer — you enter your own base URL, access token and
sending number.

Features:

* **Floating WhatsApp widget** — a click-to-chat button on every page (no API needed).
* **WooCommerce notifications** — WhatsApp the customer and/or admin when an order reaches chosen
  statuses, with templated messages.
* **Lead capture (CRM)** — Contact Form 7 and WPForms submissions are saved as leads, the admin is
  alerted on WhatsApp, and an optional auto-reply goes to the lead. Export leads to CSV.

== Installation ==

1. Upload the `connect-whatsapp` folder to `/wp-content/plugins/` and activate it.
2. Go to **Connect WhatsApp → Settings**.
3. Enter your Connect base URL and access token, click **Test connection & load numbers**, pick the
   number to send from, and save.
4. Configure the widget, WooCommerce and lead-capture sections as needed.

== Configuration ==

* **Connect base URL** — e.g. https://connect.tapcardss.com
* **Access token** — your account/team token from Connect (keep private).
* **Send from number** — the connected WhatsApp number (instance) to send from.

== Changelog ==

= 1.0.1 =
* Fixed: cart reminders are now timed correctly in stores that don't use UTC.
* Security: the order lookup now needs the phone number the order was placed with.

= 1.0.0 =
* Initial release: widget, WooCommerce order notifications, form/CRM capture, REST API client.
