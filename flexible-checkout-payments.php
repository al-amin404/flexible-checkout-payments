<?php
/**
 * Plugin Name:       Flexible Checkout Payments
 * Description:       Replaces the flat WooCommerce payment list with Cash on Delivery, Split Payment (preset percentages), and Full Pay modes with per-mode discounts and Any/All category & tag gateway restrictions across Classic and Block Checkout.
 * Version:           1.1.0
 * Author:            Al Amin
 * Author URI:        https://github.com/al-amin404
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Requires Plugins: woocommerce
 * Text Domain: flexible-checkout-payments
 */

defined( 'ABSPATH' ) || exit;

define( 'FCP_PLUGIN_FILE', __FILE__ );
define( 'FCP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FCP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once FCP_PLUGIN_DIR . 'includes/class-settings.php';
require_once FCP_PLUGIN_DIR . 'includes/class-restrictions.php';
require_once FCP_PLUGIN_DIR . 'includes/class-discounts.php';
require_once FCP_PLUGIN_DIR . 'includes/class-checkout.php';
require_once FCP_PLUGIN_DIR . 'includes/class-split-charge.php';
require_once FCP_PLUGIN_DIR . 'includes/class-order-display.php';

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		FCP_Settings::instance();
		FCP_Restrictions::instance();
		FCP_Discounts::instance();
		FCP_Checkout::instance();
		FCP_Split_Charge::instance();
		FCP_Order_Display::instance();
	}
);
