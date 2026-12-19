<?php
/**
 * Plugin Name:          AJS Product Filter for WooCommerce
 * Plugin URI:           https://github.com/Amitoshi/ajs-product-filter
 * Description:          Filter products on shop and category pages by SKU (including variation SKUs), category, attributes, price, stock and sale, without reloading the page.
 * Version:              1.0.0
 * Author:               Amit Jyoti Shaw
 * Author URI:           https://amitjyotishaw.com
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          ajs-product-filter
 * Domain Path:          /languages
 * Requires at least:    6.2
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.4
 *
 * @package AJS_Product_Filter
 */

defined( 'ABSPATH' ) || exit;

define( 'AJS_PF_VERSION', '1.0.0' );
define( 'AJS_PF_FILE', __FILE__ );
define( 'AJS_PF_DIR', plugin_dir_path( __FILE__ ) );
define( 'AJS_PF_URL', plugin_dir_url( __FILE__ ) );

/*
 * The plugin never reads or writes orders, so it is safe with HPOS.
 * It does not change the cart or checkout either, so it is fine with the Cart/Checkout blocks.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

require_once AJS_PF_DIR . 'includes/class-ajs-pf-plugin.php';

add_action( 'plugins_loaded', array( 'AJS_PF_Plugin', 'instance' ) );
