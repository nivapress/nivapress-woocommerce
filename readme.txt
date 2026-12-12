=== NivaPress for WooCommerce ===
Contributors: nivapress
Tags: whatsapp, woocommerce, otp, abandoned cart, chat widget
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WhatsApp QR & Meta Cloud API automation for WooCommerce — 1-click store link, checkout/COD/login OTPs, abandoned cart recovery, channel auto-post & chat widget.

== Description ==

**NivaPress for WooCommerce** connects your WooCommerce store to your NivaPress WhatsApp CRM (`https://chat.nivapress.com`) with 1-click authorization — supporting both **WhatsApp QR (linked device)** and **Official Meta Cloud API (WABA)**.

### Key Features
* **1-Click Store Connect & Authorize** — Automatically links WooCommerce REST API keys, signed webhooks, and your NivaPress workspace without manual copy-pasting.
* **2-Way WhatsApp Mode Sync** — Switch between *Auto*, *WhatsApp QR*, or *Meta Cloud API* from either WordPress or NivaPress and keep both synced.
* **WhatsApp OTP Verification** — Verify Checkout orders (All or COD-only) and Customer Login on My Account via WhatsApp OTP.
* **Abandoned Cart & Subscription Dunning** — Capture checkout phone numbers and send automated WhatsApp recovery reminders.
* **WhatsApp Channel Auto-Post** — Queue new WooCommerce products with daily caps and safe delays to post to your WhatsApp Channel.
* **Storefront Chat Widget & Appointment Booking** — Embed your NivaPress Chat Widget with an optional inline **Book Appointment** flow and WooCommerce Admin booking notifications.
* **Plan & Usage Dashboard** — View your active NivaPress plan, monthly Meta Cloud API message quota, and wallet credits right inside WooCommerce.

== External Services ==

This plugin connects to the **NivaPress** SaaS platform (`https://chat.nivapress.com`) to dispatch WhatsApp notifications, verify OTPs, sync store mode/settings, and load the optional storefront Chat Widget.

* **Service URL:** https://chat.nivapress.com
* **Data Sent:** Store URL, WooCommerce order/cart/customer phone & notification payloads, OTP verification requests, and widget chat/booking submissions when enabled.
* **Privacy Policy & Terms:** https://chat.nivapress.com/privacy and https://chat.nivapress.com/terms

== Installation ==

1. Upload the `nivapress-woocommerce` folder to `/wp-content/plugins/` or install the ZIP via **Plugins → Add New → Upload Plugin**.
2. Activate the plugin (requires **WooCommerce**).
3. Go to **WooCommerce → NivaPress WhatsApp** and click **Connect & Authorize** to link your NivaPress account.

== Screenshots ==

1. 1-Click Store Connect & WhatsApp QR / Cloud API Mode Sync.
2. WhatsApp Checkout, COD & Login OTP Verification.
3. Abandoned Cart Recovery & Channel Auto-Post.

== Changelog ==

= 2.0.0 =
* Initial public release with 1-Click Authorize, 2-way WhatsApp Mode sync, Checkout/COD/Login OTP, Abandoned Cart recovery, Channel Auto-Post, Chat Widget with Appointment Booking, and Plan & Usage dashboard.