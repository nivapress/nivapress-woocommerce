<?php
/**
 * Plugin Name:       NivaPress for WooCommerce
 * Plugin URI:        https://chat.nivapress.com/features
 * Description:       Standalone commercial WooCommerce plugin for NivaPress WhatsApp CRM — 2-Way WhatsApp QR / Cloud API Mode Sync, Checkout/COD/Login OTP, Abandoned Cart, Subscription Dunning, Channel Auto-Post & Plan/Credits Dashboard.
 * Version:           2.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            NivaPress
 * Author URI:        https://chat.nivapress.com
 * License:           GPL-2.0-or-later
 * Text Domain:       nivapress-woocommerce
 * Requires Plugins:  woocommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

define('NP_WC_VERSION', '2.0.0');
define('NP_WC_FILE', __FILE__);
define('NP_WC_DIR', plugin_dir_path(__FILE__));
define('NP_WC_URL', plugin_dir_url(__FILE__));

require_once NP_WC_DIR . 'includes/class-np-config.php';
require_once NP_WC_DIR . 'includes/class-np-api.php';
require_once NP_WC_DIR . 'includes/class-np-auth.php';
require_once NP_WC_DIR . 'includes/class-np-cart.php';
require_once NP_WC_DIR . 'includes/class-np-otp.php';
require_once NP_WC_DIR . 'includes/class-np-channel.php';
require_once NP_WC_DIR . 'includes/class-np-admin.php';

register_activation_hook(__FILE__, ['NP_WC_Cart', 'activate']);
register_deactivation_hook(__FILE__, ['NP_WC_Cart', 'deactivate']);

add_action('plugins_loaded', function () {
    if (!class_exists('WooCommerce')) {
        return;
    }
    NP_WC_Config::init();
    NP_WC_API::init();
    NP_WC_Auth::init();
    NP_WC_Cart::init();
    NP_WC_OTP::init();
    NP_WC_Channel::init();

    if (is_admin()) {
        NP_WC_Admin::init();
    }
});
