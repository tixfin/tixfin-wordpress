=== Tixfin ===
Contributors: tixfin
Tags: events, tickets, ticketing, checkout, ecommerce
Requires at least: 6.5
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell Tixfin event tickets natively inside WordPress.

== Description ==

Tixfin connects your WordPress site directly to your Tixfin ticketing backend. It adds two blocks (and matching shortcodes for classic themes):

* **Tixfin Event List** — a grid or list of upcoming events with a "View tickets" link.
* **Tixfin Ticket Checkout** — ticket type selection, an optional voucher code field, and a guest checkout form, all rendered natively in your theme (no iframe).

Checkout submits directly to the Tixfin backend's guest purchase endpoint. Depending on the order, the visitor is either redirected to a hosted payment page (Adyen, PayPal, Mollie — whichever your project has enabled) or, for zero-amount orders, tickets are issued immediately and delivered by email.

Two settings are optional and only needed if your Tixfin project uses automatic discount actions or voucher codes: a discount-preview bearer token and a voucher-validate bearer token. Both are stored server-side and are never sent to the browser.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/tixfin` or install the zip via Plugins > Add New.
2. Activate the plugin.
3. Go to Settings > Tixfin and enter your Tixfin API base URL and project slug.
4. Add the "Tixfin Event List" block to a page, and the "Tixfin Ticket Checkout" block to a detail page (or use the `[tixfin_events]` / `[tixfin_checkout]` shortcodes).

== Frequently Asked Questions ==

= Does this need WooCommerce? =

No. Checkout is handled entirely by the Tixfin backend.

= Where do tickets get delivered? =

By email, from the Tixfin backend, once payment is confirmed via webhook.

== Changelog ==

= 0.1.0 =
* Initial release: event list block, ticket checkout block, REST proxy, settings page.
