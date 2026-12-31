=== MegaFlux Dispatch Connector for WooCommerce ===
Contributors: megadispatch2026
Tags: shipping, delivery, logistics, courier, nigeria
Requires at least: 6.5
Requires PHP: 8.1
Requires Plugins: woocommerce
Tested up to: 7.2
Stable tag: 0.1.8
License: GPL-2.0-or-later

Connect a WooCommerce store to Mega Dispatch for live delivery quotes and paid-order delivery booking.

== Installation ==
1. Download the versioned megaflux-dispatch-connector-for-woocommerce ZIP release.
2. In WordPress, open Plugins > Add New Plugin > Upload Plugin and upload the ZIP.
3. Activate "MegaFlux Dispatch Connector for WooCommerce".
4. Open WooCommerce > Mega Dispatch, select Sandbox, and enter a dedicated sandbox Business API key.
5. Configure pickup location(s), contact details, and an active vehicle type.
6. Test the API connection and register/verify the webhook from the settings page.
7. Add Mega Dispatch Delivery to the appropriate WooCommerce shipping zone.

== Checkout and booking ==
* Checkout obtains a server-side quote for the selected vehicle, pickup stops, destination, and package information.
* Product weights are converted to kilograms and multiplied by quantity; product dimensions and package details are sent where available.
* Product pickup-location assignments can create multiple pickup stops. A default active pickup location is required for unassigned products.
* On payment, the plugin books against the exact quote snapshot accepted at checkout. It does not silently request a replacement quote after payment; missing, expired, changed, or inconsistent quote data stops booking and flags the order for review.
* A stable order-specific Idempotency-Key prevents duplicate deliveries. The exact request body is saved for safe retry.
* Signed webhook events update delivery status; event IDs are deduplicated.
* Customers can view delivery status, ETA and area-level pickup/drop-off information on the secure order-view page. Customer emails link to that page.

== External services ==

This plugin connects your WooCommerce store to the Mega Dispatch Business API, operated by Mega Flux Limited (Mega Dispatch).

The plugin sends information to Mega Dispatch when a customer requests a shipping quote at checkout and when a paid order is submitted for delivery booking. Information may include the store pickup address and contact details, customer delivery address, recipient name, phone number and email address, product names, quantities, package weights and dimensions, selected vehicle type, WooCommerce order reference, and the delivery quote identifier. The plugin also receives signed delivery-status webhook notifications from Mega Dispatch.

This information is used to calculate delivery prices, create and manage deliveries, and provide delivery status and estimated-delivery information. API requests are made from your WordPress server to the selected Sandbox or Production API endpoint; the Business API key and webhook signing secret are not sent to the customer's browser.

Service endpoints:
* Sandbox: https://sandbox-api.megadispatch.com.ng
* Production: https://api.megadispatch.com.ng

The service is contacted during checkout quote calculation, after payment when the delivery is booked, when an administrator tests the connection or registers/verifies webhooks, and when the customer views the secure order tracking page.

Mega Dispatch terms: https://megadispatch.com.ng/terms
Mega Dispatch privacy policy: https://megadispatch.com.ng/privacy

== Security ==
* API keys and webhook signing secrets remain server-side in WordPress options.
* TLS certificate verification is enabled.
* Webhook signatures are verified against the raw request body and timestamp using HMAC-SHA256.
* Start with a sandbox key. Use separate sandbox and production credentials.

== Development and release ==
Build the installable ZIP with `scripts/build-woocommerce-plugin.sh`. The build validates PHP syntax, checks the plugin header/constant/readme version agreement, and verifies the archive contents. Tagged `woocommerce-v*` releases are built and attached automatically by GitHub Actions.

== Changelog ==

= 0.1.8 =
* Isolate the translated placeholder string so the translators comment is immediately above the `__()` call recognized by Plugin Check.

= 0.1.7 =
* Place the translators comment immediately above the translatable string so Plugin Check can associate it with the placeholder.

= 0.1.6 =
* Update WordPress compatibility metadata to 7.2.
* Escape the HTTP status value in API error messages.
* Add the missing translators comment for the setting validation message.

= 0.1.5 =
* Align the main plugin file name with the approved WordPress.org slug.
* Preserve existing Mega Dispatch option, metadata, and shipping-method identifiers for upgrade compatibility.

= 0.1.4 =
* Rename the plugin to MegaFlux Dispatch Connector for WooCommerce and align its text domain with the directory slug.
* Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
* Preserve API keys and webhook signing secrets as opaque values during settings sanitization.
* Disclose Mega Dispatch Business API data transfers, purpose, timing, service endpoints, Terms and Privacy Policy.

= 0.1.3 =
* Align webhook registration and event validation with the Business API lifecycle, including `delivery.arrived` and `delivery.accepted`.
* Synchronize an existing webhook endpoint instead of creating duplicate endpoints.

= 0.1.2 =
* Correct WordPress.org Tested up to metadata.
* Escape remote API error content before displaying admin notices.

= 0.1.0 =
* Initial WooCommerce shipping integration with sandbox/production API configuration.
* Live checkout quotes and idempotent paid-order delivery creation.
* Quote-price reconciliation and safe retry of uncertain bookings.
* Signed webhook registration/verification and delivery status synchronization.
* Customer order-view tracking and email links.
* Product pickup-location assignment, multi-stop quotes, and package-level product metadata.

== Support ==
See integrations/woocommerce/README.md and the Mega Dispatch Business API documentation.

= 0.1.4 =
* Rename the plugin to MegaFlux Dispatch Connector for WooCommerce and align its text domain with the proposed directory slug.
* Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
* Preserve API keys and webhook signing secrets as opaque values during settings sanitization.
* Disclose Mega Dispatch Business API data transfers, purpose, timing, service endpoints, Terms and Privacy Policy.
