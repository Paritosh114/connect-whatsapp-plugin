![Connect for WooCommerce — WhatsApp Automation Plugin](docs/cover.jpg)

# Connect for WooCommerce — WhatsApp Automation Plugin

A WordPress/WooCommerce plugin that connects a store to the **[Connect](https://connect.tapcardss.com)** WhatsApp platform: automated **abandoned-cart recovery**, **order-event notifications**, **customer sync & segmentation**, and a **chatbot order/product lookup** API — all driven from the store's own WooCommerce hooks.

This is the **open-source integration layer** for Connect (a commercial WhatsApp marketing SaaS, on a licensed platform, that I customise, extend and operate under TapCards LLC). The SaaS backend is private; this plugin — the part that lives in a merchant's store — is open.

> Pairs with the [Connect platform case study](https://github.com/Paritosh114/connect-whatsapp-platform).

![GPLv2](https://img.shields.io/badge/license-GPLv2-blue?style=flat-square) ![PHP](https://img.shields.io/badge/PHP-777BB4?style=flat-square&logo=php&logoColor=white) ![WooCommerce](https://img.shields.io/badge/WooCommerce-96588A?style=flat-square&logo=woocommerce&logoColor=white)

---

## Architecture

```mermaid
flowchart LR
  subgraph store["WooCommerce store — this plugin"]
    A["Checkout &amp; order events<br/>(WC hooks)"] --> B[CWA event router]
    C["Abandoned-cart<br/>WP-Cron scan"] --> B
    B --> D[CWA_API client]
    R["/wp-json/cwa/v1/<br/>order-lookup · product-search"]
  end
  D -->|"REST + per-store access token"| F[Connect WhatsApp API]
  F --> G[Node WhatsApp engine]
  G --> H(("Customer&apos;s WhatsApp"))
  F -. "chatbot lookup (shared secret)" .-> R
```

The plugin never stores a WhatsApp session itself — it authenticates to the hosted Connect API with a per-store access token the merchant pastes in once, and Connect handles delivery. All credentials are entered in `wp-admin` and live in WordPress options; **nothing is hard-coded**.

## Features

- **Abandoned-cart recovery** — snapshots phone + cart at checkout, and a WP-Cron scanner sends up to three timed WhatsApp reminders, optionally carrying an auto-generated one-time coupon. A `?cwa_recover=` link restores the cart (and re-applies the coupon); a completed order stops the sequence and records recovered revenue.
- **Order-event automations** — a per-event model (`new_order`, `processing`, `completed`, `cancelled`, `refunded`, COD confirmation, payment reminder, customer welcome, shipment tracking), each with its own on/off toggle and templated message with tokens like `{customer_name} {order_number} {order_total} {order_pay_link} {tracking_link} {items}`.
- **Customer sync & segmentation** — recomputes each customer's order aggregate (order count, total spent, AOV, categories, payment methods) and pushes it to Connect so audiences (new / repeat / VIP / inactive / COD) can be targeted; includes a bulk backfill of existing customers.
- **Chatbot store lookup** — read-only REST endpoints (`order-lookup`, `product-search`) secured by a shared, runtime-generated secret, so a Connect chatbot can answer "where's my order?" / "do you stock X?" with live store data. An order is only shown to the phone number it was placed with.
- **Lead capture + chat widget** — a floating WhatsApp widget and lead forms that log to a leads table.

## Engineering notes

- **Event-routed, not one-size** — order automations are a catalog of events, each gated and templated, rather than a single hard-coded message, so a merchant turns on exactly the journeys they want.
- **Cron that can't get stuck** — the abandoned-cart `cron_schedules` filter and scan action register unconditionally (the scanner no-ops when disabled), after an earlier bug where disabling the feature left a scheduled event with an unknown interval throwing `invalid_schedule` every tick.
- **Safe-by-default** — every credential is user-entered or runtime-generated (`wp_generate_password`/`random_bytes`) and read from options at call time; the store lookup REST is gated with `hash_equals` on a shared secret. No secrets ship in the code.

## Tech

**PHP · WordPress Plugin API · WooCommerce hooks · WP-Cron · WP REST API · AJAX**

## My role

Founder of TapCards LLC. I designed and wrote this plugin end to end, and I run and extend the Connect platform it talks to.

## Install (dev)

Copy the folder into `wp-content/plugins/connect-whatsapp/`, activate, then set your Connect base URL + access token under **Connect WhatsApp → Settings** in `wp-admin`. Requires WordPress + WooCommerce.

## License

[GPL-2.0-or-later](LICENSE).
