<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Mega_Dispatch_WC_Shipping_Method extends WC_Shipping_Method
{
    public function __construct($instance_id = 0)
    {
        $this->id = 'mega_dispatch';
        $this->instance_id = absint($instance_id);
        $this->method_title = __('Mega Dispatch', 'megaflux-dispatch-connector-for-woocommerce');
        $this->method_description = __('Live delivery quotes from Mega Dispatch at checkout.', 'megaflux-dispatch-connector-for-woocommerce');
        $this->supports = ['shipping-zones', 'instance-settings'];
        $this->enabled = 'yes';
        // Mega Dispatch quote totals are authoritative; do not add WooCommerce tax on top.
        $this->tax_status = 'none';
        $this->title = __('Mega Dispatch Delivery', 'megaflux-dispatch-connector-for-woocommerce');
    }

    public function calculate_shipping($package = []): void
    {
        $settings = get_option('mega_dispatch_wc_settings', []);
        if (empty($settings['api_key']) || empty($settings['vehicle_type_id'])) {
            return;
        }

        $destination = $package['destination'] ?? [];
        // Use the same canonical state and country names as paid-order booking.
        // WooCommerce supplies ISO codes here (for example LA and NG), while
        // order address accessors are normalized to Lagos and Nigeria.
        $country_code = strtoupper(trim((string) ($destination['country'] ?? '')));
        $state_code = trim((string) ($destination['state'] ?? ''));
        $states = WC()->countries->get_states($country_code);
        $state_name = $states[$state_code] ?? $state_code;
        $country_name = WC()->countries->countries[$country_code] ?? $country_code;
        $address = implode(', ', array_filter(array_map('trim', [
            $destination['address'] ?? '',
            $destination['address_2'] ?? '',
            $destination['city'] ?? '',
            $state_name,
            $destination['postcode'] ?? '',
            $country_name,
        ])));
        if ($address === '') {
            return;
        }

        // Use the same aggregate kilogram weight that paid-order booking will use.
        // WooCommerce product weights are stored in the store-configured unit.
        $packageWeightKg = 0.0;
        foreach (($package['contents'] ?? []) as $cartItem) {
            $product = $cartItem['data'] ?? null;
            if (!$product instanceof WC_Product) {
                continue;
            }
            $weightKg = (float) wc_get_weight((float) $product->get_weight(), 'kg');
            $quantity = max(0, (int) ($cartItem['quantity'] ?? 0));
            if (is_finite($weightKg) && $weightKg > 0 && $quantity > 0) {
                $packageWeightKg += $weightKg * $quantity;
            }
        }
        if ($packageWeightKg <= 0) {
            // The configured fallback is already expressed in kilograms.
            $packageWeightKg = max(0.001, (float) ($settings['package_weight'] ?? 1));
        }
        
        $packages = [];
        foreach (($package['contents'] ?? []) as $cartItem) {
            $product = $cartItem['data'] ?? null;
            $quantity = max(0, (int) ($cartItem['quantity'] ?? 0));
            if (!$product instanceof WC_Product || $quantity < 1) continue;
            $unitWeight = (float) wc_get_weight((float) $product->get_weight(), 'kg');
            $packages[] = [
                'name' => sanitize_text_field($product->get_name()),
                'quantity' => $quantity,
                'weight_kg' => $unitWeight > 0 ? round($unitWeight, 6) : null,
                'length_cm' => (float) $product->get_length() > 0 ? round((float) wc_get_dimension((float) $product->get_length(), 'cm'), 2) : null,
                'width_cm' => (float) $product->get_width() > 0 ? round((float) wc_get_dimension((float) $product->get_width(), 'cm'), 2) : null,
                'height_cm' => (float) $product->get_height() > 0 ? round((float) wc_get_dimension((float) $product->get_height(), 'cm'), 2) : null,
                'package_type' => sanitize_text_field((string) $product->get_type()),
                'item_name' => sanitize_text_field($product->get_name()),
            ];
        }


        try {
            $api = new Mega_Dispatch_WC_API($settings);
            $lineItems = [];
            foreach (($package['contents'] ?? []) as $cartItem) {
                $product = $cartItem['data'] ?? null;
                if ($product instanceof WC_Product) {
                    $lineItems[] = ['product_id' => ($product->get_parent_id() ?: $product->get_id())];
                }
            }
            $pickupStops = Mega_Dispatch_WC_Plugin::instance()->build_pickup_stops($lineItems, $settings);
            $stops = array_merge($pickupStops, [[
                'stop_type' => 'dropoff',
                'address' => $address,
            ]]);
            $quote = $api->create_multi_stop_quote([
                'external_reference' => 'WC-CHECKOUT-' . wp_generate_uuid4(),
                'vehicle_type' => (string) $settings['vehicle_type_id'],
                'stops' => $stops,
                'package_weight' => round($packageWeightKg, 3),
                'packages' => $packages,
            ]);
            $data = $quote['data'] ?? $quote;
            $quote_id = (string) ($data['quote_id'] ?? $data['reference'] ?? '');
            $total = (float) ($data['total'] ?? $data['total_amount'] ?? 0);
            if ($quote_id === '' || $total <= 0) {
                return;
            }

            $this->add_rate([
                'id' => $this->get_rate_id(),
                'label' => $this->title,
                'cost' => $total,
                'meta_data' => [
                    '_mega_dispatch_enabled' => 'yes',
                    '_mega_dispatch_quote_id' => $quote_id,
                    '_mega_dispatch_quote_total' => round($total, 2),
                    '_mega_dispatch_vehicle_type_id' => (string) $settings['vehicle_type_id'],
                    '_mega_dispatch_package_weight_kg' => round($packageWeightKg, 3),
                    '_mega_dispatch_stops_snapshot' => $stops,
                    '_mega_dispatch_packages_snapshot' => $packages,
                ],
            ]);
        } catch (Throwable $exception) {
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->error('Checkout quote failed: ' . $exception->getMessage(), ['source' => 'megaflux-dispatch-connector-for-woocommerce']);
            }
        }
    }
}
