<?php
/**
 * Plugin Name: MegaFlux Dispatch Connector for WooCommerce
 * Description: Live Mega Dispatch delivery quotes and paid-order delivery booking for WooCommerce stores.
 * Version: 0.1.8
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Author: Mega Flux Limited
 * Text Domain: megaflux-dispatch-connector-for-woocommerce
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MEGA_DISPATCH_WC_VERSION', '0.1.8');
define('MEGA_DISPATCH_WC_FILE', __FILE__);
define('MEGA_DISPATCH_WC_PATH', plugin_dir_path(__FILE__));

require_once MEGA_DISPATCH_WC_PATH . 'includes/class-mega-dispatch-api.php';
require_once MEGA_DISPATCH_WC_PATH . 'includes/class-mega-dispatch-plugin.php';

add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

add_action('plugins_loaded', static function (): void {
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>' .
                esc_html__('MegaFlux Dispatch Connector for WooCommerce requires WooCommerce to be installed and active.', 'megaflux-dispatch-connector-for-woocommerce') .
                '</p></div>';
        });
        return;
    }

    Mega_Dispatch_WC_Plugin::instance();
}, 20);
