# Changelog

## 0.1.4

- Rename the plugin to MegaFlux Dispatch Connector for WooCommerce and align its text domain and packaged directory with the proposed WordPress.org slug.
- Declare WooCommerce HPOS compatibility.
- Preserve API keys and webhook signing secrets as opaque values during settings sanitization.
- Add the WordPress.org External Services disclosure for Mega Dispatch API data transfers.
- Correct the developer documentation to describe quote-snapshot booking after payment.

## 0.1.3
- Align automatic webhook registration and incoming event validation with the Business API lifecycle, including `delivery.arrived` and `delivery.accepted`.
- Keep webhook registration idempotent and synchronize the existing endpoint instead of creating duplicates.

# Changelog

## 0.1.8
- Isolate the translated placeholder string so the translators comment is immediately above the `__()` call recognized by Plugin Check.

## 0.1.7
- Place the translators comment immediately above the translatable string so Plugin Check can associate it with the placeholder.

## 0.1.6
- Update WordPress compatibility metadata to 7.2.
- Escape the HTTP status value in API error messages.
- Add the missing translators comment for the setting validation message.

## 0.1.5
- Align the main plugin file name with the approved WordPress.org slug.
- Preserve existing Mega Dispatch option, metadata, and shipping-method identifiers for upgrade compatibility.

## 0.1.1

- Align WordPress.org slug and translation text domain.
- Declare GPL-2.0-or-later licensing for the WordPress plugin code.
- Raise minimum WordPress version to 6.5 and add tested-up-to metadata.
- Fix translator comments and plain-text email output escaping.

## 0.1.0

- Initial WooCommerce shipping integration with sandbox/production API configuration.
- Live checkout quotes and idempotent paid-order delivery creation.
- Quote-price reconciliation and safe retry of uncertain bookings.
- Signed webhook registration/verification and delivery status synchronization.
- Customer order-view tracking and email links.
- Product pickup-location assignment, multi-stop quotes, and package-level product metadata.

## 0.1.2
- Correct WordPress.org Tested up to metadata.
- Escape remote API error content before it can reach admin notices.
