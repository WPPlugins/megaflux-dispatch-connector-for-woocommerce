# MegaFlux Dispatch Connector for WooCommerce

This directory contains the first installable WordPress/WooCommerce plugin implementation.

## Requirements

- WordPress 6.5+
- WooCommerce active
- PHP 8.1+
- A Mega Dispatch Business API key kept on the WordPress server

## Install in a test store

1. Copy this directory as `megaflux-dispatch-connector-for-woocommerce` into `wp-content/plugins/`.
2. Activate **MegaFlux Dispatch Connector for WooCommerce**.
3. Open **WooCommerce → Mega Dispatch**.
4. Select **Sandbox**, enter a dedicated sandbox API key with `quotes:write`, `deliveries:write`, and `webhooks:manage`, and configure the pickup address and contact.
5. Save settings, then reload the page to load active vehicle types and choose one.
6. Test the API connection.
7. Add **Mega Dispatch Delivery** to a test shipping zone.
8. Use **Register / verify webhook automatically** on the settings page. The plugin checks existing endpoints first, avoids creating a duplicate, and stores the one-time signing secret returned by the Business API. The API key needs `webhooks:manage`. If an endpoint already exists but its one-time secret is not saved in WordPress, the plugin will stop rather than create a duplicate; disable the old endpoint and then register a replacement, or enter the existing secret manually.

Do not use production credentials for initial testing.

## Checkout and order flow

- Checkout asks the Business API for a quote using the configured pickup, customer destination, vehicle ID and package weight.
- The quote amount is shown as the shipping rate. The shipping method does not add WooCommerce tax on top of the API quote.
- On a paid order, the plugin uses the exact quote snapshot selected at checkout. It does not request a replacement quote after payment. Missing, expired, changed, or inconsistent quote data stops booking and flags the order for manual review.
- When the amount matches, the plugin submits the quote-backed delivery with a stable order-specific `Idempotency-Key`.
- The exact delivery request body is saved before submission so retries reuse the same payload and idempotency key.
- The Mega Dispatch delivery reference and current status are saved to the WooCommerce order.
- The customer can view delivery status, estimated delivery and pickup/drop-off areas on the secure WooCommerce order-view page. The same order-view link is included in customer emails when a Mega Dispatch delivery exists. The plugin does not expose exact street addresses on this tracking panel.
- Product line-item weights are converted to kilograms and multiplied by quantity for the delivery-level aggregate. The plugin also sends package-level line-item entries with dimensions and quantities when available. The configured default weight is used only when no product has a usable weight.
- Signed webhook events update the order's Mega Dispatch status and add an order note. Event IDs are deduplicated.
- Administrators can inspect delivery details and use the order action to retry a failed/uncertain booking after reviewing the error. The retry uses the same saved request body and key when one was already submitted.

## External services and data transfers

This integration connects to the Mega Dispatch Business API, operated by Mega Flux Limited. During checkout quote calculation and paid-order booking, it sends the store pickup address and contact details, customer delivery address, recipient name, phone number and email address, product names, quantities, package weights and dimensions, selected vehicle type, WooCommerce order reference and quote identifier. It receives signed delivery-status webhook events and requests delivery status/ETA when a customer opens the secure order-view tracking page.

The information is used to price, book and manage deliveries and display delivery progress. Requests originate from the WordPress server and use either the Sandbox endpoint (https://sandbox-api.megadispatch.com.ng) or Production endpoint (https://api.megadispatch.com.ng). API credentials and webhook signing secrets are not exposed to the checkout browser.

- Terms: https://megadispatch.com.ng/terms
- Privacy: https://megadispatch.com.ng/privacy
## Security

- The API key and webhook secret are stored in WordPress options and are never sent to the browser checkout.
- TLS certificate verification is enabled for API requests.
- Webhook verification uses the exact raw body and the documented timestamp + period + raw-body HMAC-SHA256 scheme, with a five-minute timestamp window.
- Webhook event IDs are deduplicated (last 50 IDs retained on each order).
- Use separate sandbox and production keys. Production remains disabled until the sandbox acceptance checklist passes.

## Sandbox acceptance checklist

- [ ] Confirm the active vehicle catalogue loads and selection is saved.
- [ ] Confirm checkout quote matches the selected destination and vehicle.
- [ ] Confirm checkout does not expose the API key in page source or browser requests.
- [ ] Complete a paid test order with a funded sandbox business wallet.
- [ ] Confirm one Mega Dispatch delivery is created and linked to the WooCommerce order.
- [ ] Replay the same order booking and verify idempotency prevents a second delivery.
- [ ] Simulate an API timeout and verify retry reuses the exact request body and key.
- [ ] Change the quote price and confirm no delivery is booked when it differs from the paid shipping amount.
- [ ] Test insufficient wallet balance and confirm the order is flagged without duplicate booking.
- [ ] Send a valid signed webhook and confirm the order status metadata and note update.
- [ ] Replay the same webhook event and confirm it is ignored as a duplicate.
- [ ] Send an invalid signature and confirm HTTP 401.
- [ ] Confirm no production API key, database, wallet, or dispatch resource is used.
- [ ] Register or verify the webhook from WooCommerce settings and confirm the endpoint is not duplicated.
- [ ] Confirm the one-time signing secret is stored and valid webhook events are accepted.
- [ ] Open the customer order-view page (including a guest order link) and confirm status, ETA and area-only pickup/drop-off details appear.
- [ ] Confirm customer emails link to the secure WooCommerce order-view page.

## Current limitations

The Business API stores a delivery-level package summary alongside package-level details supplied by the integration. WooCommerce line items are represented as package entries with quantity, weight and dimensions when available; the delivery-level weight remains the aggregate in kilograms. Multiple configured pickup locations are supported through product pickup-location assignments. The current integration uses one configured vehicle type per store and a single customer drop-off. Customer tracking is shown on WooCommerce's secure order-view page rather than a separate anonymous tracking website.

## Versioning and release

The plugin version is maintained in the main plugin header, `MEGA_DISPATCH_WC_VERSION`, and `readme.txt` Stable tag. Keep all three values identical. Build the installable archive with `scripts/build-woocommerce-plugin.sh`; it creates `dist/megaflux-dispatch-connector-for-woocommerce-VERSION.zip` and validates its contents. Push a `woocommerce-vVERSION` tag to trigger the release workflow.
