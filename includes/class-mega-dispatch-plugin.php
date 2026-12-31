<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Mega_Dispatch_WC_Plugin
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('woocommerce_product_options_shipping_product_data', [$this, 'render_product_pickup_location_field']);
        add_action('woocommerce_process_product_meta', [$this, 'save_product_pickup_location_field']);
        add_action('admin_notices', [$this, 'render_admin_notice']);
        add_action('woocommerce_shipping_init', [$this, 'load_shipping_method']);
        add_filter('woocommerce_shipping_methods', [$this, 'register_shipping_method']);
        add_action('woocommerce_checkout_create_order_shipping_item', [$this, 'save_shipping_metadata'], 10, 4);
        add_action('woocommerce_payment_complete', [$this, 'create_paid_order_delivery']);
        add_action('woocommerce_order_status_processing', [$this, 'create_paid_order_delivery']);
        add_action('woocommerce_order_status_completed', [$this, 'create_paid_order_delivery']);
        add_filter('woocommerce_order_actions', [$this, 'add_order_actions']);
        add_action('woocommerce_order_action_mega_dispatch_retry', [$this, 'retry_order_delivery']);
        add_action('woocommerce_admin_order_data_after_shipping_address', [$this, 'display_order_delivery_details']);
        add_action('admin_post_mega_dispatch_test_connection', [$this, 'test_connection']);
        add_action('admin_post_mega_dispatch_register_webhook', [$this, 'register_webhook']);
        add_action('woocommerce_order_details_after_order_table', [$this, 'render_customer_tracking'], 20);
        add_action('woocommerce_email_after_order_table', [$this, 'add_email_tracking_link'], 20, 4);
        add_action('rest_api_init', [$this, 'register_webhook_route']);
    }

    public function add_settings_page(): void
    {
        add_submenu_page(
            'woocommerce',
            __('Mega Dispatch', 'megaflux-dispatch-connector-for-woocommerce'),
            __('Mega Dispatch', 'megaflux-dispatch-connector-for-woocommerce'),
            'manage_woocommerce',
            'megaflux-dispatch-connector-for-woocommerce',
            [$this, 'render_settings_page']
        );
    }

    public function register_settings(): void
    {
        register_setting('mega_dispatch_wc', 'mega_dispatch_wc_settings', [
            'sanitize_callback' => [$this, 'sanitize_settings'],
            'default' => [],
        ]);
    }

    public function sanitize_settings(array $input): array
    {
        delete_transient('mega_dispatch_wc_vehicle_types');
        $existing = get_option('mega_dispatch_wc_settings', []);
        $pickupLocationsJson = (string) ($existing['pickup_locations_json'] ?? '');
        try {
            $pickupLocationsJson = $this->sanitize_pickup_locations_json((string) ($input['pickup_locations_json'] ?? $pickupLocationsJson));
        } catch (Throwable $exception) {
            set_transient('mega_dispatch_wc_admin_notice', wp_strip_all_tags($exception->getMessage()), 60);
        }
        $apiKey = $this->preserve_secret($input['api_key'] ?? null, (string) ($existing['api_key'] ?? ''), 'Business API key');
        $webhookSecret = $this->preserve_secret($input['webhook_secret'] ?? null, (string) ($existing['webhook_secret'] ?? ''), 'Webhook signing secret');

        return [
            'environment' => ($input['environment'] ?? 'sandbox') === 'production' ? 'production' : 'sandbox',
            'api_key' => $apiKey,
            'pickup_address' => sanitize_text_field($input['pickup_address'] ?? ''),
            'pickup_name' => sanitize_text_field($input['pickup_name'] ?? ''),
            'pickup_phone' => sanitize_text_field($input['pickup_phone'] ?? ''),
            'pickup_locations_json' => $pickupLocationsJson,
            'vehicle_type_id' => sanitize_text_field($input['vehicle_type_id'] ?? ''),
            'package_weight' => max(0, (float) ($input['package_weight'] ?? 1)),
            'webhook_secret' => $webhookSecret,
            'webhook_endpoint_id' => sanitize_text_field((string) ($existing['webhook_endpoint_id'] ?? '')),
        ];
    }

    public function render_settings_page(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        $settings = get_option('mega_dispatch_wc_settings', []);
        $vehicles = [];
        if (!empty($settings['api_key'])) {
            try {
                $vehicles = (new Mega_Dispatch_WC_API($settings))->get_vehicle_types();
            } catch (Throwable $exception) {
                echo '<div class="notice notice-warning"><p>' . esc_html($exception->getMessage()) . '</p></div>';
            }
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('MegaFlux Dispatch Connector for WooCommerce', 'megaflux-dispatch-connector-for-woocommerce'); ?></h1>
            <p><?php esc_html_e('Connect your store to the Mega Dispatch Business API. Start in Sandbox and switch to Production only after your store has passed test bookings.', 'megaflux-dispatch-connector-for-woocommerce'); ?></p>
            <form method="post" action="options.php">
                <?php settings_fields('mega_dispatch_wc'); ?>
                <table class="form-table" role="presentation">
                    <tr><th scope="row"><label for="mega_dispatch_environment"><?php esc_html_e('Environment', 'megaflux-dispatch-connector-for-woocommerce'); ?></label></th><td>
                        <select id="mega_dispatch_environment" name="mega_dispatch_wc_settings[environment]">
                            <option value="sandbox" <?php selected($settings['environment'] ?? 'sandbox', 'sandbox'); ?>>Sandbox</option>
                            <option value="production" <?php selected($settings['environment'] ?? 'sandbox', 'production'); ?>>Production</option>
                        </select>
                    </td></tr>
                    <tr><th scope="row"><label for="mega_dispatch_api_key"><?php esc_html_e('Business API key', 'megaflux-dispatch-connector-for-woocommerce'); ?></label></th><td>
                        <input id="mega_dispatch_api_key" name="mega_dispatch_wc_settings[api_key]" type="password" class="regular-text" value="" placeholder="<?php echo !empty($settings['api_key']) ? esc_attr__('Key saved — leave blank to keep it', 'megaflux-dispatch-connector-for-woocommerce') : ''; ?>" autocomplete="new-password">
                        <p class="description"><?php esc_html_e('Keep this key on your server. Never place it in frontend JavaScript or customer-visible pages.', 'megaflux-dispatch-connector-for-woocommerce'); ?></p>
                    </td></tr>
                    <tr><th scope="row"><label for="mega_dispatch_pickup_address"><?php esc_html_e('Store pickup address', 'megaflux-dispatch-connector-for-woocommerce'); ?></label></th><td>
                        <input id="mega_dispatch_pickup_address" name="mega_dispatch_wc_settings[pickup_address]" type="text" class="regular-text" value="<?php echo esc_attr($settings['pickup_address'] ?? ''); ?>" required>
                    </td></tr>
                    <tr><th scope="row"><label for="mega_dispatch_pickup_name"><?php esc_html_e('Pickup contact name', 'megaflux-dispatch-connector-for-woocommerce'); ?></label></th><td>
                        <input id="mega_dispatch_pickup_name" name="mega_dispatch_wc_settings[pickup_name]" type="text" class="regular-text" value="<?php echo esc_attr($settings['pickup_name'] ?? ''); ?>">
                    </td></tr>
                    <tr><th scope="row"><label for="mega_dispatch_pickup_phone"><?php esc_html_e('Pickup contact phone', 'megaflux-dispatch-connector-for-woocommerce'); ?></label></th><td>
                        <input id="mega_dispatch_pickup_phone" name="mega_dispatch_wc_settings[pickup_phone]" type="text" class="regular-text" value="<?php echo esc_attr($settings['pickup_phone'] ?? ''); ?>">
                    </td></tr>
                    <tr><th scope="row"><label for="mega_dispatch_pickup_locations_json"><?php esc_html_e('Pickup locations (JSON)', 'megaflux-dispatch-connector-for-woocommerce'); ?></label></th><td>
                        <textarea id="mega_dispatch_pickup_locations_json" name="mega_dispatch_wc_settings[pickup_locations_json]" rows="8" class="large-text code"><?php echo esc_textarea($settings['pickup_locations_json'] ?? ''); ?></textarea>
                        <p class="description"><?php esc_html_e('Add an array of locations: [{"id":"ikeja","name":"Ikeja Store","address":"...","phone":"...","active":true,"default":true}]. Mark exactly one active location as default. Unassigned products use the default.', 'megaflux-dispatch-connector-for-woocommerce'); ?></p>
                    </td></tr>
                    <tr><th scope="row"><label for="mega_dispatch_vehicle_type_id"><?php esc_html_e('Delivery vehicle', 'megaflux-dispatch-connector-for-woocommerce'); ?></label></th><td>
                        <select id="mega_dispatch_vehicle_type_id" name="mega_dispatch_wc_settings[vehicle_type_id]">
                            <option value=""><?php esc_html_e('Select a vehicle type', 'megaflux-dispatch-connector-for-woocommerce'); ?></option>
                            <?php foreach ($vehicles as $id => $name) : ?>
                                <option value="<?php echo esc_attr($id); ?>" <?php selected($settings['vehicle_type_id'] ?? '', $id); ?>><?php echo esc_html($name); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php esc_html_e('Options are loaded from your active Mega Dispatch vehicle catalogue after saving a valid API key.', 'megaflux-dispatch-connector-for-woocommerce'); ?></p>
                    </td></tr>
                    <tr><th scope="row"><label for="mega_dispatch_webhook_secret"><?php esc_html_e('Webhook signing secret', 'megaflux-dispatch-connector-for-woocommerce'); ?></label></th><td>
                        <input id="mega_dispatch_webhook_secret" name="mega_dispatch_wc_settings[webhook_secret]" type="password" class="regular-text" value="" placeholder="<?php echo !empty($settings['webhook_secret']) ? esc_attr__('Secret saved — leave blank to keep it', 'megaflux-dispatch-connector-for-woocommerce') : ''; ?>" autocomplete="new-password">
                        <p class="description"><?php esc_html_e('Use the automatic registration button below. Manual secret entry is available only when recovering an existing endpoint:', 'megaflux-dispatch-connector-for-woocommerce'); ?> <code><?php echo esc_html(rest_url('mega-dispatch/v1/webhook')); ?></code></p>
                    </td></tr>
                    <tr><th scope="row"><label for="mega_dispatch_package_weight"><?php esc_html_e('Default package weight', 'megaflux-dispatch-connector-for-woocommerce'); ?></label></th><td>
                        <input id="mega_dispatch_package_weight" name="mega_dispatch_wc_settings[package_weight]" type="number" min="0" step="0.1" value="<?php echo esc_attr($settings['package_weight'] ?? 1); ?>">
                    </td></tr>
                </table>
                <?php submit_button(__('Save settings', 'megaflux-dispatch-connector-for-woocommerce')); ?>
            </form>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="mega_dispatch_test_connection">
                <?php wp_nonce_field('mega_dispatch_test_connection'); ?>
                <?php submit_button(__('Test API connection', 'megaflux-dispatch-connector-for-woocommerce'), 'secondary'); ?>
            </form>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="mega_dispatch_register_webhook">
                <?php wp_nonce_field('mega_dispatch_register_webhook'); ?>
                <?php submit_button(__('Register / verify webhook automatically', 'megaflux-dispatch-connector-for-woocommerce'), 'secondary'); ?>
                <p class="description"><?php esc_html_e('Creates the endpoint using your Business API key and stores the one-time signing secret securely in WordPress. Requires the webhooks:manage API permission.', 'megaflux-dispatch-connector-for-woocommerce'); ?></p>
            </form>
        </div>
        <?php
    }


    /**
     * API credentials and HMAC secrets are opaque values, not display text.
     * Preserve every byte instead of passing them through sanitize_text_field(),
     * which can rewrite valid secret characters and break authentication.
     */
    private function preserve_secret($submitted, string $existing, string $label): string
    {
        if (!is_string($submitted)) {
            return $existing;
        }

        // WordPress unslashes settings input before invoking the registered sanitizer.
        // Do not unslash again: backslashes are valid bytes in an opaque secret.
        $value = $submitted;
        if ($value === '') {
            return $existing;
        }

        if (strlen($value) > 4096 || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            /* translators: %s: name of the setting that was rejected. */
            $notice = __('%s was not changed because it contains invalid control characters or exceeds the allowed length.', 'megaflux-dispatch-connector-for-woocommerce');
            set_transient(
                'mega_dispatch_wc_admin_notice',
                sprintf($notice, $label),
                60
            );
            return $existing;
        }

        return $value;
    }
    private function sanitize_pickup_locations_json(string $json): string
    {
        if (trim($json) === '') return '';
        $locations = json_decode($json, true);
        if (!is_array($locations) || array_is_list($locations) === false && $locations !== []) {
            throw new InvalidArgumentException('Pickup locations must be a JSON array.');
        }
        $clean = [];
        $ids = [];
        $defaults = 0;
        foreach ($locations as $location) {
            if (!is_array($location)) throw new InvalidArgumentException('Each pickup location must be an object.');
            $id = sanitize_key((string) ($location['id'] ?? ''));
            $name = sanitize_text_field((string) ($location['name'] ?? ''));
            $address = sanitize_text_field((string) ($location['address'] ?? ''));
            if ($id === '' || $name === '' || $address === '' || isset($ids[$id])) {
                throw new InvalidArgumentException('Each pickup location needs a unique id, name and address.');
            }
            $ids[$id] = true;
            $active = !empty($location['active']);
            $default = !empty($location['default']);
            if ($default && $active) $defaults++;
            $clean[] = ['id'=>$id, 'name'=>$name, 'address'=>$address,
                'phone'=>sanitize_text_field((string) ($location['phone'] ?? '')),
                'active'=>$active, 'default'=>$default];
        }
        if ($clean && $defaults !== 1) throw new InvalidArgumentException('Configure exactly one active default pickup location.');
        return wp_json_encode($clean, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    public function get_pickup_locations(array $settings): array
    {
        $json = (string) ($settings['pickup_locations_json'] ?? '');
        $locations = $json !== '' ? json_decode($json, true) : [];
        if (!is_array($locations)) $locations = [];
        if (!$locations) {
            $address = trim((string) ($settings['pickup_address'] ?? ''));
            if ($address !== '') {
                $locations = [['id'=>'default','name'=>(string)($settings['pickup_name'] ?? 'Store'),
                    'address'=>$address,'phone'=>(string)($settings['pickup_phone'] ?? ''),
                    'active'=>true,'default'=>true]];
            }
        }
        return array_values(array_filter($locations, static fn($location) => is_array($location) && !empty($location['active'])));
    }

    public function build_pickup_stops(array $line_items, array $settings): array
    {
        $locations = $this->get_pickup_locations($settings);
        $byId = [];
        $default = null;
        foreach ($locations as $location) {
            $byId[(string)$location['id']] = $location;
            if (!empty($location['default'])) $default = $location;
        }
        if (!$default) throw new RuntimeException('Mega Dispatch requires one active default pickup location.');
        $grouped = [];
        foreach ($line_items as $line) {
            $productId = (int) ($line['product_id'] ?? 0);
            if ($productId <= 0) continue;
            $locationId = (string) get_post_meta($productId, '_mega_dispatch_pickup_location', true);
            $location = $locationId !== '' ? ($byId[$locationId] ?? null) : $default;
            if (!$location) throw new RuntimeException('A product is assigned to a missing or inactive Mega Dispatch pickup location. Update the product or reactivate its location.');
            $id = (string)$location['id'];
            if (!isset($grouped[$id])) {
                $grouped[$id] = ['stop_type'=>'pickup','name'=>(string)$location['name'],
                    'phone'=>(string)($location['phone'] ?? ''),'address'=>(string)$location['address']];
            }
        }
        if (!$grouped) $grouped[(string)$default['id']] = ['stop_type'=>'pickup',
            'name'=>(string)$default['name'],'phone'=>(string)($default['phone'] ?? ''),'address'=>(string)$default['address']];
        if (count($grouped) > 9) throw new RuntimeException('A Mega Dispatch route can contain at most nine pickup locations and one customer drop-off.');
        return array_values($grouped);
    }

    public function render_product_pickup_location_field(): void
    {
        if (!current_user_can('edit_products')) return;
        $settings = get_option('mega_dispatch_wc_settings', []);
        $locations = $this->get_pickup_locations($settings);
        $options = ['' => __('Use default pickup location', 'megaflux-dispatch-connector-for-woocommerce')];
        foreach ($locations as $location) $options[(string)$location['id']] = (string)$location['name'];
        woocommerce_wp_select(['id'=>'_mega_dispatch_pickup_location',
            'label'=>__('Mega Dispatch pickup location', 'megaflux-dispatch-connector-for-woocommerce'),
            'description'=>__('Products without an override use the store default pickup location.', 'megaflux-dispatch-connector-for-woocommerce'),
            'desc_tip'=>true,'options'=>$options,
            'value'=>get_post_meta(get_the_ID(), '_mega_dispatch_pickup_location', true)]);
    }

    public function save_product_pickup_location_field(int $product_id): void
    {
        if (!current_user_can('edit_product', $product_id)) return;
        check_admin_referer('woocommerce_save_data', 'woocommerce_meta_nonce');
        $locationId = sanitize_key((string) ($_POST['_mega_dispatch_pickup_location'] ?? ''));
        $settings = get_option('mega_dispatch_wc_settings', []);
        $allowed = array_column($this->get_pickup_locations($settings), 'id');
        if ($locationId !== '' && !in_array($locationId, $allowed, true)) {
            delete_post_meta($product_id, '_mega_dispatch_pickup_location');
            return;
        }
        if ($locationId === '') delete_post_meta($product_id, '_mega_dispatch_pickup_location');
        else update_post_meta($product_id, '_mega_dispatch_pickup_location', $locationId);
    }

    public function register_webhook_route(): void
    {
        register_rest_route('mega-dispatch/v1', '/webhook', [
            'methods' => 'POST',
            'callback' => [$this, 'receive_webhook'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function receive_webhook(WP_REST_Request $request): WP_REST_Response
    {
        $settings = get_option('mega_dispatch_wc_settings', []);
        $secret = (string) ($settings['webhook_secret'] ?? '');
        $timestamp = (string) $request->get_header('x-megadispatch-timestamp');
        $signature = (string) $request->get_header('x-megadispatch-signature');
        $event_id = sanitize_text_field((string) $request->get_header('x-megadispatch-event-id'));
        $raw_body = $request->get_body();

        if ($secret === '' || !preg_match('/^\d{1,12}$/', $timestamp) || abs(time() - (int) $timestamp) > 300 || !preg_match('/^sha256=[a-f0-9]{64}$/', $signature)) {
            return new WP_REST_Response(['success' => false, 'message' => 'Invalid webhook authentication.'], 401);
        }
        $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $raw_body, $secret);
        if (!hash_equals($expected, $signature)) {
            return new WP_REST_Response(['success' => false, 'message' => 'Invalid webhook signature.'], 401);
        }

        $event = json_decode($raw_body, true);
        if (!is_array($event) || empty($event['data']) || !is_array($event['data'])) {
            return new WP_REST_Response(['success' => false, 'message' => 'Invalid webhook payload.'], 400);
        }
        $event_id = $event_id ?: sanitize_text_field((string) ($event['id'] ?? ''));
        $event_type = sanitize_text_field((string) ($event['type'] ?? $request->get_header('x-megadispatch-event')));
        $external_reference = sanitize_text_field((string) ($event['data']['external_reference'] ?? ''));
        $allowed_events = ['delivery.created', 'delivery.assigned', 'delivery.accepted', 'delivery.arrived', 'delivery.picked_up', 'delivery.in_transit', 'delivery.delivered', 'delivery.cancelled', 'delivery.failed'];
        if ($event_id === '' || !in_array($event_type, $allowed_events, true) || $external_reference === '') {
            return new WP_REST_Response(['success' => false, 'message' => 'Unsupported or incomplete webhook event.'], 422);
        }

        $orders = wc_get_orders([
            'limit' => 1,
            'return' => 'objects',
            'meta_key' => '_mega_dispatch_external_reference',
            'meta_value' => $external_reference,
        ]);
        $order = $orders[0] ?? null;
        if (!$order) {
            return new WP_REST_Response(['success' => false, 'message' => 'Matching WooCommerce order not found.'], 404);
        }

        $processed = (array) $order->get_meta('_mega_dispatch_webhook_events', true);
        if (in_array($event_id, $processed, true)) {
            return new WP_REST_Response(['success' => true, 'duplicate' => true], 200);
        }
        $status = sanitize_text_field((string) ($event['data']['status'] ?? ''));
        if ($status !== '') {
            $order->update_meta_data('_mega_dispatch_delivery_status', $status);
        }
        $processed[] = $event_id;
        $order->update_meta_data('_mega_dispatch_webhook_events', array_slice(array_values(array_unique($processed)), -50));
        /* translators: 1: webhook event type, 2: delivery status. */
        $order->add_order_note(sprintf(__('Mega Dispatch update: %1$s (status: %2$s).', 'megaflux-dispatch-connector-for-woocommerce'), $event_type, $status ?: 'not supplied'));
        $order->save();
        return new WP_REST_Response(['success' => true], 200);
    }

    public function render_admin_notice(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        $notice = get_transient('mega_dispatch_wc_admin_notice');
        if (is_string($notice) && $notice !== '') {
            delete_transient('mega_dispatch_wc_admin_notice');
            echo '<div class="notice notice-info is-dismissible"><p>' . esc_html($notice) . '</p></div>';
        }
    }

    public function test_connection(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to perform this action.', 'megaflux-dispatch-connector-for-woocommerce'));
        }
        check_admin_referer('mega_dispatch_test_connection');
        try {
            $vehicles = (new Mega_Dispatch_WC_API())->get_vehicle_types();
            /* translators: %d: number of active vehicle types returned by the API. */
            set_transient('mega_dispatch_wc_admin_notice', sprintf(__('Connection successful. %d active vehicle type(s) found.', 'megaflux-dispatch-connector-for-woocommerce'), count($vehicles)), 30);
        } catch (Throwable $exception) {
            set_transient('mega_dispatch_wc_admin_notice', wp_strip_all_tags($exception->getMessage()), 30);
        }
        wp_safe_redirect(admin_url('admin.php?page=mega-dispatch-woocommerce'));
        exit;
    }


    public function register_webhook(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to perform this action.', 'megaflux-dispatch-connector-for-woocommerce'));
        }
        check_admin_referer('mega_dispatch_register_webhook');

        $settings = get_option('mega_dispatch_wc_settings', []);
        $url = rest_url('mega-dispatch/v1/webhook');
        $events = [
            'delivery.created',
            'delivery.assigned',
            'delivery.accepted',
            'delivery.arrived',
            'delivery.picked_up',
            'delivery.in_transit',
            'delivery.delivered',
            'delivery.cancelled',
            'delivery.failed',
        ];

        try {
            $api = new Mega_Dispatch_WC_API($settings);
            $existing = $api->list_webhooks();
            foreach ($existing as $endpoint) {
                if (untrailingslashit((string) ($endpoint['url'] ?? '')) !== untrailingslashit($url)) {
                    continue;
                }

                if (empty($settings['webhook_secret'])) {
                    throw new RuntimeException('A webhook already exists for this URL, but its one-time secret is not saved in WooCommerce. Do not create a duplicate. Disable the old endpoint and register a fresh one, or enter its existing secret.');
                }

                $endpoint_id = sanitize_text_field((string) ($endpoint['id'] ?? ''));
                if ($endpoint_id === '') {
                    throw new RuntimeException('The existing webhook endpoint did not include a valid ID. No changes were made.');
                }

                $existing_events = is_array($endpoint['events'] ?? null) ? array_values($endpoint['events']) : [];
                $needs_update = (string) ($endpoint['status'] ?? '') !== 'active'
                    || array_diff($events, $existing_events) !== []
                    || array_diff($existing_events, $events) !== [];

                if ($needs_update) {
                    $api->update_webhook($endpoint_id, [
                        'status' => 'active',
                        'events' => $events,
                    ]);
                }

                $settings['webhook_endpoint_id'] = $endpoint_id;
                update_option('mega_dispatch_wc_settings', $settings, false);
                set_transient('mega_dispatch_wc_admin_notice', $needs_update
                    ? __('Existing webhook re-enabled and its event subscriptions synchronized. No duplicate endpoint was created.', 'megaflux-dispatch-connector-for-woocommerce')
                    : __('Webhook already registered and verified. No duplicate endpoint was created.', 'megaflux-dispatch-connector-for-woocommerce'), 60);
                wp_safe_redirect(admin_url('admin.php?page=mega-dispatch-woocommerce'));
                exit;
            }

            $created = $api->create_webhook($url, $events);
            $data = $created['data'] ?? $created;
            $secret = sanitize_text_field((string) ($data['secret'] ?? ''));
            $endpoint_id = sanitize_text_field((string) ($data['id'] ?? ''));
            if ($secret === '' || $endpoint_id === '') {
                throw new RuntimeException('The API response did not include the one-time webhook secret and endpoint ID. Check the Business API before retrying.');
            }

            $settings['webhook_secret'] = $secret;
            $settings['webhook_endpoint_id'] = $endpoint_id;
            update_option('mega_dispatch_wc_settings', $settings, false);
            set_transient('mega_dispatch_wc_admin_notice', __('Webhook registered successfully. The signing secret has been saved in WordPress.', 'megaflux-dispatch-connector-for-woocommerce'), 60);
        } catch (Throwable $exception) {
            set_transient('mega_dispatch_wc_admin_notice', wp_strip_all_tags($exception->getMessage()), 60);
        }

        wp_safe_redirect(admin_url('admin.php?page=mega-dispatch-woocommerce'));
        exit;
    }

    public function render_customer_tracking($order): void
    {
        // WooCommerce renders this hook only after its order-key / account access check.
        // This also supports guest checkout customers using their secure order-view link.
        if (!$order instanceof WC_Order || !is_wc_endpoint_url('view-order')) {
            return;
        }
        $delivery_id = (string) $order->get_meta('_mega_dispatch_delivery_id');
        if ($delivery_id === '') {
            return;
        }

        try {
            $snapshot = (new Mega_Dispatch_WC_API())->get_public_tracking($delivery_id);
            $data = $snapshot['data'] ?? [];
            if (!is_array($data) || empty($data['status'])) {
                return;
            }

            echo '<section class="woocommerce-order-details mega-dispatch-tracking">';
            echo '<h2>' . esc_html__('Mega Dispatch delivery tracking', 'megaflux-dispatch-connector-for-woocommerce') . '</h2>';
            echo '<p><strong>' . esc_html__('Status:', 'megaflux-dispatch-connector-for-woocommerce') . '</strong> ' . esc_html(ucwords(str_replace('_', ' ', (string) $data['status']))) . '</p>';
            foreach (['sender' => __('Pickup area', 'megaflux-dispatch-connector-for-woocommerce'), 'receiver' => __('Delivery area', 'megaflux-dispatch-connector-for-woocommerce')] as $key => $label) {
                $area = sanitize_text_field((string) ($data[$key]['address'] ?? ''));
                if ($area !== '') {
                    echo '<p><strong>' . esc_html($label) . ':</strong> ' . esc_html($area) . '</p>';
                }
            }
            $eta = $data['estimated_delivery']['text'] ?? '';
            if (is_string($eta) && $eta !== '') {
                echo '<p><strong>' . esc_html__('Estimated delivery:', 'megaflux-dispatch-connector-for-woocommerce') . '</strong> ' . esc_html($eta) . '</p>';
            }
            echo '</section>';
        } catch (Throwable $exception) {
            // Tracking is supplementary; never break WooCommerce order history.
            return;
        }
    }

    public function add_email_tracking_link($order, $sent_to_admin, $plain_text, $email): void
    {
        if (!$order instanceof WC_Order || $sent_to_admin || !$order->get_meta('_mega_dispatch_delivery_id')) {
            return;
        }
        $url = add_query_arg('key', $order->get_order_key(), $order->get_view_order_url());
        if ($plain_text) {
            echo "\n" . esc_html__('Track your delivery:', 'megaflux-dispatch-connector-for-woocommerce') . ' ' . esc_url($url) . "\n";
            return;
        }
        echo '<p><a href="' . esc_url($url) . '">' . esc_html__('View delivery tracking', 'megaflux-dispatch-connector-for-woocommerce') . '</a></p>';
    }

    public function load_shipping_method(): void
    {
        require_once MEGA_DISPATCH_WC_PATH . 'includes/class-mega-dispatch-shipping-method.php';
    }

    public function register_shipping_method(array $methods): array
    {
        $methods['mega_dispatch'] = 'Mega_Dispatch_WC_Shipping_Method';
        return $methods;
    }

    public function save_shipping_metadata($item, $package_key, $package, $order): void
    {
        if (empty($package['rates'])) {
            return;
        }
        foreach ($package['rates'] as $rate) {
            $rate_method_id = explode(':', (string) $rate->get_id(), 2)[0];
            if ($rate_method_id !== $item->get_method_id()) {
                continue;
            }
            foreach ((array) $rate->get_meta_data() as $metaKey => $meta) {
                if (is_object($meta) && method_exists($meta, 'get_data')) {
                    $data = $meta->get_data(); $key = (string) ($data['key'] ?? ''); $value = $data['value'] ?? '';
                } elseif (is_array($meta) && array_key_exists('key', $meta)) {
                    $key = (string) $meta['key']; $value = $meta['value'] ?? '';
                } else { $key = (string) $metaKey; $value = $meta; }
                if (str_starts_with($key, '_mega_dispatch_')) $item->add_meta_data($key, wc_clean($value), true);
            }
        }
    }

    public function create_paid_order_delivery($order_id): void
    {
        $order = wc_get_order($order_id);
        if (!$order || !$order->is_paid() || $order->get_meta('_mega_dispatch_delivery_id')) {
            return;
        }
        $lock_started = (int) $order->get_meta('_mega_dispatch_booking_in_progress');
        if ($lock_started > 0 && (time() - $lock_started) < 120) {
            return;
        }
        if ($lock_started > 0) {
            $order->delete_meta_data('_mega_dispatch_booking_in_progress');
        }

        $shipping_item = null;
        foreach ($order->get_items('shipping') as $item) {
            if ($item->get_meta('_mega_dispatch_enabled')) {
                $shipping_item = $item;
                break;
            }
        }
        if (!$shipping_item) {
            return;
        }

        $settings = get_option('mega_dispatch_wc_settings', []);
        $order->update_meta_data('_mega_dispatch_booking_in_progress', time());
        $order->save();

        try {
            $api = new Mega_Dispatch_WC_API($settings);
            $vehicle_id = (string) $shipping_item->get_meta('_mega_dispatch_vehicle_type_id');
            $pickup = (string) ($settings['pickup_address'] ?? '');
            // Build a geocoding-friendly address from structured fields.
            // Formatted WooCommerce addresses include recipient names and HTML
            // line breaks, which can make checkout and booking quotes differ.
            $shipping_country = (string) $order->get_shipping_country();
            $shipping_state = (string) $order->get_shipping_state();
            $shipping_states = WC()->countries->get_states($shipping_country);
            $shipping_state_name = $shipping_states[$shipping_state] ?? $shipping_state;
            $shipping_country_name = WC()->countries->countries[$shipping_country] ?? $shipping_country;
            $dropoff_parts = [
                $order->get_shipping_address_1(),
                $order->get_shipping_address_2(),
                $order->get_shipping_city(),
                $shipping_state_name,
                $order->get_shipping_postcode(),
                $shipping_country_name,
            ];
            $dropoff = implode(', ', array_filter(array_map('trim', $dropoff_parts)));
            if ($dropoff === '') {
                $billing_country = (string) $order->get_billing_country();
                $billing_state = (string) $order->get_billing_state();
                $billing_states = WC()->countries->get_states($billing_country);
                $billing_state_name = $billing_states[$billing_state] ?? $billing_state;
                $billing_country_name = WC()->countries->countries[$billing_country] ?? $billing_country;
                $billing_parts = [
                    $order->get_billing_address_1(),
                    $order->get_billing_address_2(),
                    $order->get_billing_city(),
                    $billing_state_name,
                    $order->get_billing_postcode(),
                    $billing_country_name,
                ];
                $dropoff = implode(', ', array_filter(array_map('trim', $billing_parts)));
            }
            $recipient_phone = $order->get_shipping_phone() ?: $order->get_billing_phone();
            if ($dropoff === '' || $vehicle_id === '' || $recipient_phone === '') {
                throw new RuntimeException('Mega Dispatch booking requires pickup address, selected vehicle, recipient address, and recipient phone.');
            }

            $payload = $order->get_meta('_mega_dispatch_delivery_payload', true);
            if (!is_array($payload) || empty($payload['quote_id'])) {
                // The paid order must consume the exact quote selected during
                // checkout. Never request a replacement quote after payment.
                $quote_id = (string) $shipping_item->get_meta('_mega_dispatch_quote_id');
                $quote_total = (float) $shipping_item->get_meta('_mega_dispatch_quote_total');
                $package_weight = (float) $shipping_item->get_meta('_mega_dispatch_package_weight_kg');
                $packages = $shipping_item->get_meta('_mega_dispatch_packages_snapshot');
                if (!is_array($packages)) $packages = [];
                $stops = $shipping_item->get_meta('_mega_dispatch_stops_snapshot');

                if ($quote_id === '' || $quote_total <= 0 || $package_weight <= 0 || !is_array($stops) || count($stops) < 2) {
                    throw new RuntimeException('The original Mega Dispatch checkout quote snapshot is missing or incomplete. No replacement quote was requested; review this order manually.');
                }

                $stops = array_values($stops);
                $lastStopIndex = count($stops) - 1;
                if (($stops[0]['stop_type'] ?? null) !== 'pickup'
                    || ($stops[$lastStopIndex]['stop_type'] ?? null) !== 'dropoff') {
                    throw new RuntimeException('The saved Mega Dispatch checkout route is invalid. No delivery was booked.');
                }

                // Prevent a post-checkout address edit from redirecting a paid
                // delivery away from the destination the customer accepted.
                $normalizeAddress = static function ($value): string {
                    $value = mb_strtolower(trim(wp_strip_all_tags((string) $value)));
                    return preg_replace('/\s+/', ' ', $value) ?? $value;
                };
                $quotedDropoff = (string) ($stops[$lastStopIndex]['address'] ?? '');
                if ($quotedDropoff === '' || $normalizeAddress($quotedDropoff) !== $normalizeAddress($dropoff)) {
                    throw new RuntimeException('The order destination differs from the address priced at checkout. No replacement quote was requested; review the order.');
                }

                $paid_shipping = (float) $order->get_shipping_total() + (float) $order->get_shipping_tax();
                if (abs($quote_total - $paid_shipping) > 0.01) {
                    throw new RuntimeException('The original Mega Dispatch quote amount differs from the shipping amount paid. No replacement quote was requested; review the order.');
                }

                $stops[$lastStopIndex]['name'] = trim($order->get_formatted_shipping_full_name()) ?: $order->get_formatted_billing_full_name();
                $stops[$lastStopIndex]['phone'] = $recipient_phone;
                $stops[$lastStopIndex]['email'] = $order->get_billing_email();

                $payload = [
                    'external_reference' => (string) $order->get_order_number(),
                    'quote_id' => $quote_id,
                    'vehicle_type_id' => $vehicle_id,
                    'item_name' => $this->order_item_summary($order),
                    'package_weight' => $package_weight,
                    'packages' => $packages,
                    'stops' => $stops,
                ];
                // Persist the exact quote-bound request before sending it.
                // Retries reuse this body and the same idempotency key.
                $order->update_meta_data('_mega_dispatch_delivery_payload', $payload);
                $order->save();
            }

            $delivery = $api->create_delivery($payload, 'wc-order-' . $order->get_id() . '-mega-dispatch-v1');
            $delivery_data = $delivery['data'] ?? $delivery;
            // The Business API currently returns the canonical delivery identifier as `data.reference`.
            // Keep the alternate keys for compatibility with older/future response shapes.
            $delivery_id = (string) ($delivery_data['reference'] ?? $delivery_data['order_id'] ?? $delivery_data['delivery_id'] ?? $delivery_data['id'] ?? '');
            if ($delivery_id === '') {
                throw new RuntimeException('Mega Dispatch accepted the request but returned no delivery identifier. Check the Business API before retrying.');
            }

            $order->update_meta_data('_mega_dispatch_delivery_id', $delivery_id);
            $order->update_meta_data('_mega_dispatch_external_reference', (string) $order->get_order_number());
            $order->update_meta_data('_mega_dispatch_delivery_status', (string) ($delivery_data['status'] ?? 'pending'));
            /* translators: %s: Mega Dispatch delivery identifier. */
            $order->add_order_note(sprintf(__('Mega Dispatch delivery created: %s', 'megaflux-dispatch-connector-for-woocommerce'), $delivery_id));
            $order->delete_meta_data('_mega_dispatch_booking_error');
            $order->delete_meta_data('_mega_dispatch_delivery_payload');
            $order->save();
        } catch (Throwable $exception) {
            $order->update_meta_data('_mega_dispatch_booking_error', wp_strip_all_tags($exception->getMessage()));
            $order->add_order_note(__('Mega Dispatch delivery was not confirmed. Review the integration error before retrying.', 'megaflux-dispatch-connector-for-woocommerce') . ' ' . wp_strip_all_tags($exception->getMessage()));
            $order->save();
        } finally {
            $order->delete_meta_data('_mega_dispatch_booking_in_progress');
            $order->save();
        }
    }

    public function add_order_actions(array $actions): array
    {
        $actions['mega_dispatch_retry'] = __('Retry Mega Dispatch booking', 'megaflux-dispatch-connector-for-woocommerce');
        return $actions;
    }

    public function retry_order_delivery(WC_Order $order): void
    {
        if ($order->is_paid() && !$order->get_meta('_mega_dispatch_delivery_id')) {
            $this->create_paid_order_delivery($order->get_id());
        }
    }

    public function display_order_delivery_details(WC_Order $order): void
    {
        $delivery_id = (string) $order->get_meta('_mega_dispatch_delivery_id');
        $status = (string) $order->get_meta('_mega_dispatch_delivery_status');
        $error = (string) $order->get_meta('_mega_dispatch_booking_error');
        if ($delivery_id === '' && $error === '') {
            return;
        }
        echo '<p><strong>' . esc_html__('Mega Dispatch delivery', 'megaflux-dispatch-connector-for-woocommerce') . ':</strong> ' . esc_html($delivery_id ?: __('Not created', 'megaflux-dispatch-connector-for-woocommerce')) . '<br>';
        if ($status !== '') {
            echo '<strong>' . esc_html__('Delivery status', 'megaflux-dispatch-connector-for-woocommerce') . ':</strong> ' . esc_html($status) . '<br>';
        }
        if ($error !== '') {
            echo '<strong>' . esc_html__('Booking issue', 'megaflux-dispatch-connector-for-woocommerce') . ':</strong> ' . esc_html($error) . '<br>';
            echo '<em>' . esc_html__('Use the order action “Retry Mega Dispatch booking” only after reviewing the error and confirming the previous request was not accepted.', 'megaflux-dispatch-connector-for-woocommerce') . '</em>';
        }
        echo '</p>';
    }

    /**
     * Aggregate the configured WooCommerce product weights into the single
     * package-weight field supported by the current Business API contract.
     * Products without a usable weight are skipped; the configured default is
     * used only when no line item has a valid weight.
     */
    private function aggregate_order_package_weight(WC_Order $order, float $fallback): float
    {
        $total = 0.0;
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if (!$product) {
                continue;
            }
            // WooCommerce stores product weights in the store-configured unit.
            // The Mega Dispatch Business API expects kilograms.
            $weightKg = (float) wc_get_weight((float) $product->get_weight(), 'kg');
            $quantity = max(0, (int) $item->get_quantity());
            if (is_finite($weightKg) && $weightKg > 0 && $quantity > 0) {
                $total += $weightKg * $quantity;
            }
        }

        return $total > 0 ? round($total, 3) : max(0.001, $fallback);
    }

    private function order_item_summary(WC_Order $order): string
    {
        $names = [];
        foreach ($order->get_items() as $item) {
            $names[] = $item->get_name() . ' × ' . $item->get_quantity();
        }
        return mb_substr(implode(', ', $names), 0, 250);
    }
}
