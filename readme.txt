=== 007AJ Shop Lite – Sell Downloads & Services ===
Contributors: ebiz212
Tags: stripe, digital downloads, sell downloads, checkout, services
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell digital downloads and services with Stripe Checkout. Simple products, private file delivery, email receipts and a basic orders list.

== Description ==

**007AJ Shop Lite** lets you sell a download (a zip, a PDF, a template pack) or a service (a setup, a consultation) from your WordPress site using Stripe's hosted Checkout page. Card details are entered on Stripe, never on your site.

**What you get**

* Products with a one-time price, an optional button label and an optional file.
* Stripe Checkout (one-time payments), in USD, EUR, GBP, CAD, AUD, NZD, CHF, SEK, NOK, DKK or INR.
* Private file delivery: uploaded files live in a protected folder and are handed out only to paying buyers through a link in their receipt email.
* Or deliver a download link you host elsewhere.
* A Thank-you / receipt page and a receipt email for the buyer, plus an email to you for every sale.
* An Orders screen with paid orders, revenue, checkouts that were started but not paid, and the share of checkouts that were completed.
* Shortcodes: `[ajsl_buy id="123"]` puts a buy button anywhere and `[ajsl_products]` lists your products.
* WordPress privacy tools: personal data export and erase for order data.

**How it works**

1. Install, activate, and open *007AJ Shop > Settings*.
2. Paste your Stripe secret key (use a test key first), add the webhook URL shown on that page to your Stripe dashboard and paste its signing secret.
3. Add a product under *007AJ Shop > Add Product*. Set the price and upload the file (or leave it empty for a service).
4. Publish. The product page now shows a Buy button.

Even without the webhook, a buyer who returns to the receipt page for an unpaid order can press "Check payment status" to have the plugin check the payment with Stripe, but the webhook is recommended so orders complete even if the buyer closes the tab.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from *Plugins > Add New*.
2. Activate it. A "Thank you" page containing `[ajsl_receipt]` is created for you.
3. Go to *007AJ Shop > Settings* and add your Stripe keys.
4. Go to *007AJ Shop > Add Product* to create your first product.

== Frequently Asked Questions ==

= Do I need a Stripe account? =

Yes. Create a free account at stripe.com, then copy your secret key (Developers > API keys). Use a test key (sk_test_...) while you try things out.

= Where do I put the webhook URL? =

In the Stripe dashboard, Developers > Webhooks > Add endpoint. Paste the URL from *007AJ Shop > Settings*, select the events `checkout.session.completed` and `checkout.session.async_payment_succeeded`, then copy the signing secret (whsec_...) into the plugin settings.

= Are my uploaded files safe? =

Files you upload on the product screen are stored in `wp-content/uploads/ajsl-private/` under unguessable names, with an `.htaccess` rule that blocks direct access on Apache. On Nginx servers add a rule such as `location ~* /uploads/ajsl-private/ { deny all; }`, or use the "download link" field with a file host of your choice. Buyers always download through a private key link from their receipt.

= Does it take card details? =

No. Payment happens on Stripe's own page.

= Does it work with page caching? =

Yes. The receipt page tells cache plugins not to cache it. If a product page was cached for a very long time, the Buy button asks the visitor to reload the page first (the form uses a WordPress nonce).

= Does it support subscriptions, coupons or refunds? =

Not in this Lite plugin. Refunds are done in your Stripe dashboard.

= What happens when I delete the plugin? =

Only the settings are removed. Your products, orders and uploaded files are kept so a mistake never destroys your sales records.

== External services ==

This plugin connects to **Stripe** (https://stripe.com), a payment service, because that is how payments are taken. Nothing is sent until you add your own Stripe secret key.

* **When:** when a visitor presses a Buy button (the product name, price, currency and the return links are sent to Stripe to create a Checkout Session), and when a buyer presses "Check payment status" on their receipt page for an order that is still unpaid (the plugin asks Stripe whether that Checkout Session was paid). Just opening the receipt page does not contact Stripe.
* **Data sent:** product title, amount, currency, a random order number and the site address. Card and billing details are collected by Stripe, not by this plugin. The buyer's email and name are returned by Stripe after payment and stored in your WordPress database with the order.
* **Terms and privacy:** https://stripe.com/legal and https://stripe.com/privacy

No other external service is contacted. The plugin does not send usage data, does not check for licences and does not load remote scripts.

== Screenshots ==

1. A product page with the price and Buy button.
2. Editing a product: price, button text and private file upload.
3. The receipt page with the download button.
4. The Orders screen with sales, revenue and unfinished checkouts.
5. The Settings screen (Stripe keys, currency, notification email).

== Changelog ==

= 1.0.1 =
* The Orders screen filters and pagination links now carry a security nonce, and the filter values are only used when that nonce is valid.
* Opening a receipt link now only shows the order: it no longer contacts Stripe, marks the order paid or sends receipt emails. An unpaid order is checked with Stripe only when the buyer presses the new "Check payment status" button, which sends a POST form with a security nonce tied to the order and the order's secret key; both are checked before Stripe is contacted.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
